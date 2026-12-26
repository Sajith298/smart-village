<?php
session_start();
date_default_timezone_set("Asia/Kolkata");
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}
require_once "db.php";

$userId = (int)$_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));
$isDeveloper = $userRole === "developer";
$isAdminOrDev = in_array($userRole, ["admin", "developer"], true);

// STREET LIGHT PERMISSION
$showStreetLights = $isDeveloper;
if (!$showStreetLights) {
    $stmt = $conn->prepare("SELECT id FROM street_light_permissions WHERE user_id=? AND permission_status='granted' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $showStreetLights = $stmt->get_result()->num_rows > 0;
    $stmt->close();
}

// EXPIRE OLD BOOKINGS
$conn->query("UPDATE parking_bookings SET status='expired' WHERE status='booked' AND expires_at<=NOW()");

// SYNCHRONIZE SLOT STATUS
$conn->query("
    UPDATE parking_slots ps SET ps.status=CASE
        WHEN EXISTS(SELECT 1 FROM parking_bookings pb WHERE pb.slot_id=ps.id AND pb.status='occupied') THEN 'occupied'
        WHEN EXISTS(SELECT 1 FROM parking_bookings pb WHERE pb.slot_id=ps.id AND pb.status IN ('booked','opened')) THEN 'booked'
        ELSE 'available'
    END
");

// MESSAGE SYSTEM
function parkingRedirect($message, $type="success") {
    $_SESSION["parking_message"] = $message;
    $_SESSION["parking_message_type"] = $type;
    header("Location: parking.php");
    exit();
}

$parkingMessage = $_SESSION["parking_message"] ?? "";
$parkingMessageType = $_SESSION["parking_message_type"] ?? "";
unset($_SESSION["parking_message"], $_SESSION["parking_message_type"]);

// QUEUE GATE COMMAND
function queueParkingCommand($conn, $userId, $bookingId, $command) {
    $allowed = [
        "OPEN_ENTRY" => "booked",
        "CLOSE_ENTRY" => "opened",
        "OPEN_EXIT" => "occupied"
    ];

    if (!$bookingId || !isset($allowed[$command])) {
        throw new Exception("Invalid request.");
    }

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("SELECT status,expires_at FROM parking_bookings WHERE id=? AND user_id=? FOR UPDATE");
        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();

        if (!$booking || $booking["status"] !== $allowed[$command]) {
            throw new Exception("Invalid booking status.");
        }

        if ($command === "OPEN_ENTRY" && strtotime($booking["expires_at"]) <= time()) {
            throw new Exception("Booking expired.");
        }

        $stmt = $conn->prepare("SELECT id FROM gate_commands WHERE booking_id=? AND status IN ('pending','processing') LIMIT 1");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();

        if ($stmt->get_result()->num_rows) {
            throw new Exception("A gate command is already pending.");
        }

        $stmt = $conn->prepare("INSERT INTO gate_commands (command,booking_id) VALUES (?,?)");
        $stmt->bind_param("si", $command, $bookingId);
        $stmt->execute();

        if ($command === "OPEN_ENTRY") {
            $stmt = $conn->prepare("UPDATE parking_bookings SET status='opened',gate_opened_at=NOW() WHERE id=?");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

// BOOK PARKING SLOT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_slot"])) {
    $slotId = (int)($_POST["slot_id"] ?? 0);

    if ($slotId <= 0) parkingRedirect("Invalid parking slot.","error");

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("SELECT id,status FROM parking_slots WHERE id=? FOR UPDATE");
        $stmt->bind_param("i",$slotId);
        $stmt->execute();
        $slot = $stmt->get_result()->fetch_assoc();

        if (!$slot || $slot["status"] !== "available") {
            throw new Exception("This parking slot is not available.");
        }

        $stmt = $conn->prepare("SELECT id FROM parking_bookings WHERE user_id=? AND status IN ('booked','opened','occupied') LIMIT 1");
        $stmt->bind_param("i",$userId);
        $stmt->execute();

        if ($stmt->get_result()->num_rows) {
            throw new Exception("You already have an active parking booking.");
        }

        $stmt = $conn->prepare("SELECT id FROM parking_bookings WHERE slot_id=? AND status IN ('booked','opened','occupied') LIMIT 1");
        $stmt->bind_param("i",$slotId);
        $stmt->execute();

        if ($stmt->get_result()->num_rows) {
            throw new Exception("This slot has already been booked.");
        }

        $stmt = $conn->prepare("INSERT INTO parking_bookings (slot_id,user_id,status,expires_at) VALUES (?,?,'booked',DATE_ADD(NOW(),INTERVAL 30 MINUTE))");
        $stmt->bind_param("ii",$slotId,$userId);
        $stmt->execute();

        $stmt = $conn->prepare("UPDATE parking_slots SET status='booked' WHERE id=?");
        $stmt->bind_param("i",$slotId);
        $stmt->execute();

        $conn->commit();
        parkingRedirect("Parking slot booked successfully! You have 30 minutes to open the gate.");
    } catch (Throwable $e) {
        $conn->rollback();
        parkingRedirect($e->getMessage(),"error");
    }
}

// USER CANCEL BOOKING
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_booking"])) {
    $bookingId = (int)($_POST["booking_id"] ?? 0);

    $stmt = $conn->prepare("UPDATE parking_bookings SET status='cancelled' WHERE id=? AND user_id=? AND status='booked' AND expires_at>NOW()");
    $stmt->bind_param("ii",$bookingId,$userId);
    $stmt->execute();
    $cancelled = $stmt->affected_rows > 0;

    if ($cancelled) {
        $stmt = $conn->prepare("
            UPDATE parking_slots ps
            INNER JOIN parking_bookings pb ON pb.slot_id=ps.id
            SET ps.status='available'
            WHERE pb.id=? AND pb.user_id=?
            AND NOT EXISTS (
                SELECT 1 FROM parking_bookings active_pb
                WHERE active_pb.slot_id=ps.id
                AND active_pb.status IN ('booked','opened','occupied')
            )
        ");
        $stmt->bind_param("ii",$bookingId,$userId);
        $stmt->execute();
        parkingRedirect("Booking cancelled successfully!");
    }

    parkingRedirect("Booking cannot be cancelled. It may have expired or already been opened.","error");
}

// ADMIN / DEVELOPER FORCE CANCEL BOOKING
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["admin_cancel_booking"])) {
    if (!$isAdminOrDev) {
        parkingRedirect("Access denied. Only Admin or Developer can cancel any booking.", "error");
    }

    $bookingId = (int)($_POST["booking_id"] ?? 0);
    if ($bookingId <= 0) {
        parkingRedirect("Invalid booking ID.", "error");
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT slot_id FROM parking_bookings WHERE id=? AND status IN ('booked','opened','occupied') FOR UPDATE");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();

        if (!$booking) {
            throw new Exception("Active booking not found or already cancelled.");
        }

        $slotId = (int)$booking["slot_id"];

        $stmt = $conn->prepare("UPDATE parking_bookings SET status='cancelled' WHERE id=?");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();

        $stmt = $conn->prepare("UPDATE gate_commands SET status='failed' WHERE booking_id=? AND status IN ('pending','processing')");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();

        $stmt = $conn->prepare("UPDATE parking_slots SET status='available' WHERE id=?");
        $stmt->bind_param("i", $slotId);
        $stmt->execute();

        $conn->commit();
        parkingRedirect("Booking cancelled by Admin. Slot is now available!");
    } catch (Throwable $e) {
        $conn->rollback();
        parkingRedirect($e->getMessage(), "error");
    }
}

// OPEN ENTRY GATE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["open_gate"])) {
    try {
        queueParkingCommand($conn,$userId,(int)($_POST["booking_id"] ?? 0),"OPEN_ENTRY");
        parkingRedirect("Gate opening command sent successfully!");
    } catch (Throwable $e) {
        parkingRedirect($e->getMessage(),"error");
    }
}

// CLOSE ENTRY GATE - I'VE PARKED
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["mark_occupied"])) {
    try {
        queueParkingCommand($conn,$userId,(int)($_POST["booking_id"] ?? 0),"CLOSE_ENTRY");
        parkingRedirect("Gate closing command sent. Parking will be confirmed after the gate closes.");
    } catch (Throwable $e) {
        parkingRedirect($e->getMessage(),"error");
    }
}

// OPEN EXIT GATE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["leave_parking"])) {
    try {
        queueParkingCommand($conn,$userId,(int)($_POST["booking_id"] ?? 0),"OPEN_EXIT");
        parkingRedirect("Exit gate command sent. Your slot will be released after the gate closes.");
    } catch (Throwable $e) {
        parkingRedirect($e->getMessage(),"error");
    }
}

// FETCH PARKING SLOTS
$parkingSlots = [];

$slotStmt = $conn->prepare("
    SELECT ps.id,ps.slot_number,ps.status,
        pb.id AS booking_id,
        pb.user_id AS booking_user_id,
        pb.status AS booking_status,
        pb.expires_at,
        UNIX_TIMESTAMP(pb.expires_at) AS expires_timestamp
    FROM parking_slots ps
    LEFT JOIN parking_bookings pb
        ON pb.slot_id=ps.id
        AND pb.status IN ('booked','opened','occupied')
    ORDER BY ps.slot_number ASC
");
$slotStmt->execute();
$slotResult = $slotStmt->get_result();

while ($row = $slotResult->fetch_assoc()) {
    $parkingSlots[] = $row;
}
$slotStmt->close();

// SUMMARY COUNTS
$totalSlots = count($parkingSlots);
$availableSlots = 0;
$bookedSlots = 0;
$occupiedSlots = 0;

foreach ($parkingSlots as $slot) {
    if ($slot["status"] === "available") $availableSlots++;
    elseif ($slot["status"] === "occupied") $occupiedSlots++;
    else $bookedSlots++;
}

$currentPage = basename($_SERVER["PHP_SELF"]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Smart Parking | Smart Village</title>

<script>
(function(){
    try {
        if(localStorage.getItem("smartVillageTheme")==="light")
            document.documentElement.classList.add("light-theme");
    } catch(e){}
})();
</script>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/dashboard.css">

<style>
body{font-family:Inter,sans-serif}
.parking-overview,.parking-details{margin-top:30px}
.parking-summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px;margin-top:20px}
.parking-summary-card,.parking-slot-card{background:linear-gradient(135deg,#142d52,#102344);border:1px solid rgba(100,170,255,.15);border-radius:16px;padding:24px;transition:.3s}
.parking-summary-card:hover,.parking-slot-card:hover{transform:translateY(-3px)}
.parking-summary-card h3{font-size:15px;color:#a9bfdc;margin-bottom:15px}
.parking-summary-card h2{font-size:30px;color:white;margin-bottom:8px}
.parking-summary-card p{font-size:13px;color:#8fa9ca;margin:0}
.parking-summary-card.total{border-left:4px solid #398cff}
.parking-summary-card.available{border-left:4px solid #20c997}
.parking-summary-card.occupied{border-left:4px solid #f5a623}
.parking-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:20px}
.parking-slot-card:hover{border-color:#398cff}
.parking-slot-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px}
.parking-slot-header h3{font-size:17px;color:white;margin:0}
.parking-icon{width:40px;height:40px;display:flex;align-items:center;justify-content:center;background:rgba(57,140,255,.18);color:#60a5fa;border-radius:10px;font-size:21px}
.parking-slot-card p{color:#9bb3d1;font-size:13px;margin-bottom:18px}
.parking-status{display:inline-block;padding:7px 14px;border-radius:20px;font-size:12px;font-weight:600;margin-bottom:15px}
.status-available{background:rgba(32,201,151,.13);color:#20c997}
.status-booked{background:rgba(57,140,255,.15);color:#55aaff}
.status-occupied{background:rgba(245,166,35,.15);color:#f5b84b}
.parking-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:15px}
.parking-actions form{margin:0}
.parking-btn{border:0;border-radius:8px;padding:10px 16px;font-size:13px;font-weight:600;cursor:pointer;transition:.2s}
.parking-btn:hover{transform:translateY(-2px);opacity:.9}
.book-btn{background:#0891b2;color:white}
.open-btn{background:#16a34a;color:white}
.cancel-btn{background:#dc2626;color:white}
.parked-btn{background:#2563eb;color:white}
.leave-btn{background:#ea580c;color:white}
.booking-timer{margin-top:12px;padding:12px;border-radius:9px;background:rgba(245,166,35,.1);border:1px solid rgba(245,166,35,.3);color:#fbbf24;font-size:14px;font-weight:600}
.booking-timer strong{font-size:18px;margin-left:5px}
.parking-message{margin-top:20px;padding:13px 16px;border-radius:8px;font-size:14px}
.parking-message.success{background:rgba(34,197,94,.12);color:#4ade80;border:1px solid #22c55e}
.parking-message.error{background:rgba(239,68,68,.12);color:#f87171;border:1px solid #ef4444}
.parking-information{margin-top:30px;padding:22px;background:rgba(20,45,82,.75);border:1px solid rgba(100,170,255,.15);border-radius:15px}
.parking-information h3{margin-bottom:10px;font-size:16px;color:white}
.parking-information p{color:#9bb3d1;font-size:13px;line-height:1.7;margin:0}
.sidebar{display:flex;flex-direction:column;min-height:100vh}
.sidebar-menu{display:flex;flex-direction:column;flex:1;overflow-y:auto}
.sidebar-menu .menu-item{display:flex;align-items:center;gap:13px}
.sidebar .menu-item .sidebar-icon{width:34px;min-width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:10px;font-size:16px;line-height:1;transition:.25s;background:rgba(255,255,255,.08)}
.sidebar .menu-item .sidebar-icon i{display:block}
.sidebar .menu-item:hover .sidebar-icon{transform:scale(1.08)}
.sidebar-account{margin-top:auto}
.sidebar .menu-item[href="dashboard.php"] .sidebar-icon{color:#60a5fa;background:rgba(96,165,250,.13)}
.sidebar .menu-item[href="street_lights.php"] .sidebar-icon{color:#facc15;background:rgba(250,204,21,.13)}
.sidebar .menu-item[href="weather.php"] .sidebar-icon{color:#38bdf8;background:rgba(56,189,248,.13)}
.sidebar .menu-item[href="parking.php"] .sidebar-icon{color:#c084fc;background:rgba(192,132,252,.13)}
.sidebar .menu-item[href="complaints.php"] .sidebar-icon{color:#fb923c;background:rgba(251,146,60,.13)}
.sidebar .menu-item[href="notices.php"] .sidebar-icon{color:#fbbf24;background:rgba(251,191,36,.13)}
.sidebar .menu-item[href="emergency.php"] .sidebar-icon{color:#f87171;background:rgba(248,113,113,.13)}
.sidebar .menu-item[href="settings.php"] .sidebar-icon{color:#cbd5e1;background:rgba(203,213,225,.1)}
.sidebar .menu-item[href="profile.php"] .sidebar-icon{color:#4ade80;background:rgba(74,222,128,.13)}
.sidebar .menu-item.logout .sidebar-icon{color:#f87171;background:rgba(248,113,113,.13)}
html.light-theme body .parking-summary-card,html.light-theme body .parking-slot-card{background:#fff;border-color:#e2e8f0;box-shadow:0 5px 18px rgba(15,23,42,.06)}
html.light-theme body .parking-summary-card h3,html.light-theme body .parking-slot-card p,html.light-theme body .parking-information p{color:#64748b}
html.light-theme body .parking-summary-card h2,html.light-theme body .parking-slot-header h3,html.light-theme body .parking-information h3{color:#0f172a}
html.light-theme body .parking-information{background:#fff;border-color:#e2e8f0}
html.light-theme body .parking-message.success{color:#15803d}
html.light-theme body .parking-message.error{color:#b91c1c}
html.light-theme body .booking-timer{color:#92400e;background:#fffbeb}
html.light-theme body .parking-icon{background:#eff6ff;color:#2563eb}
html.light-theme body .sidebar .menu-item[href="dashboard.php"] .sidebar-icon{color:#2563eb;background:#dbeafe}
html.light-theme body .sidebar .menu-item[href="street_lights.php"] .sidebar-icon{color:#ca8a04;background:#fef9c3}
html.light-theme body .sidebar .menu-item[href="weather.php"] .sidebar-icon{color:#0284c7;background:#e0f2fe}
html.light-theme body .sidebar .menu-item[href="parking.php"] .sidebar-icon{color:#9333ea;background:#f3e8ff}
html.light-theme body .sidebar .menu-item[href="complaints.php"] .sidebar-icon{color:#ea580c;background:#ffedd5}
html.light-theme body .sidebar .menu-item[href="notices.php"] .sidebar-icon{color:#d97706;background:#fef3c7}
html.light-theme body .sidebar .menu-item[href="emergency.php"] .sidebar-icon{color:#dc2626;background:#fee2e2}
html.light-theme body .sidebar .menu-item[href="settings.php"] .sidebar-icon{color:#475569;background:#e2e8f0}
html.light-theme body .sidebar .menu-item[href="profile.php"] .sidebar-icon{color:#16a34a;background:#dcfce7}
html.light-theme body .sidebar .menu-item.logout .sidebar-icon{color:#dc2626;background:#fee2e2}
@media(max-width:900px){.parking-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.parking-summary-grid,.parking-grid{grid-template-columns:1fr}.parking-summary-card,.parking-slot-card{padding:20px}.parking-actions{flex-direction:column}.parking-actions form,.parking-actions button{width:100%}}
</style>
</head>

<body>
<div class="dashboard-container">

<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-logo">SV</div>
        <div><h2>SMART VILLAGE</h2><span>Digital Panchayat</span></div>
    </div>

    <div class="sidebar-menu">
        <p class="menu-title">MAIN MENU</p>
        <a href="dashboard.php" class="menu-item <?= $currentPage==='dashboard.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-grid-1x2-fill"></i></span>Dashboard</a>

        <?php if($showStreetLights): ?>
        <a href="street_lights.php" class="menu-item <?= $currentPage==='street_lights.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-lightbulb-fill"></i></span>Street Lights</a>
        <?php endif; ?>

        <a href="weather.php" class="menu-item <?= $currentPage==='weather.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-cloud-sun-fill"></i></span>Weather Monitoring</a>
        <a href="parking.php" class="menu-item <?= $currentPage==='parking.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-p-square-fill"></i></span>Parking Status</a>

        <p class="menu-title">PANCHAYAT SERVICES</p>
        <a href="complaints.php" class="menu-item <?= $currentPage==='complaints.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-clipboard-check-fill"></i></span>Complaints</a>
        <a href="notices.php" class="menu-item <?= $currentPage==='notices.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-megaphone-fill"></i></span>Notices</a>
        <a href="emergency.php" class="menu-item <?= $currentPage==='emergency.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>Emergency Info</a>

        <p class="menu-title">SYSTEM</p>
        <a href="settings.php" class="menu-item <?= $currentPage==='settings.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-gear-fill"></i></span>Settings</a>
    </div>

    <div class="sidebar-account">
        <a href="profile.php" class="menu-item <?= $currentPage==='profile.php'?'active':'' ?>"><span class="sidebar-icon"><i class="bi bi-person-circle"></i></span>My Profile</a>
        <a href="logout.php" class="menu-item logout"><span class="sidebar-icon"><i class="bi bi-box-arrow-right"></i></span>Logout</a>
    </div>

    <div class="sidebar-footer"><span class="online-dot"></span>System Online</div>
</aside>

<main class="main-content">
<header class="top-header">
    <button class="menu-toggle" id="menuToggle" type="button"><i class="bi bi-list"></i></button>
    <div><h1>Smart Parking Status</h1><p>Book and manage village parking slots</p></div>
    <div class="header-profile">
        <div class="notification"><i class="bi bi-bell"></i></div>
        <div class="profile-avatar"><?= htmlspecialchars(strtoupper(substr($userName,0,1))) ?></div>
        <div class="profile-info"><strong><?= htmlspecialchars($userName) ?></strong><span><?= htmlspecialchars(ucfirst($userRole)) ?></span></div>
    </div>
</header>

<section class="parking-overview">
    <div class="section-heading"><h2>Parking Management</h2><span>Parking Overview</span></div>

    <?php if($parkingMessage!==""): ?>
    <div class="parking-message <?= htmlspecialchars($parkingMessageType) ?>"><?= htmlspecialchars($parkingMessage) ?></div>
    <?php endif; ?>

    <div class="parking-summary-grid">
        <div class="parking-summary-card total"><h3>Total Parking Slots</h3><h2><?= str_pad($totalSlots,2,"0",STR_PAD_LEFT) ?></h2><p>Total Parking Capacity</p></div>
        <div class="parking-summary-card available"><h3>Available Slots</h3><h2><?= str_pad($availableSlots,2,"0",STR_PAD_LEFT) ?></h2><p>Currently Available</p></div>
        <div class="parking-summary-card occupied"><h3>Booked / Occupied</h3><h2><?= str_pad($bookedSlots+$occupiedSlots,2,"0",STR_PAD_LEFT) ?></h2><p>Currently Unavailable</p></div>
    </div>
</section>

<section class="parking-details">
    <div class="section-heading"><h2>Parking Slot Details</h2><span>Booking Management</span></div>

    <div class="parking-grid">
    <?php foreach($parkingSlots as $slot): ?>
        <?php
        $isOwner = !empty($slot["booking_user_id"]) && (int)$slot["booking_user_id"]===$userId;
        $bookingStatus = $slot["booking_status"] ?? "";
        ?>
        <div class="parking-slot-card">
            <div class="parking-slot-header">
                <h3>Parking Slot <?= htmlspecialchars($slot["slot_number"]) ?></h3>
                <span class="parking-icon"><i class="bi bi-p-square-fill"></i></span>
            </div>

            <?php if($slot["status"]==="available"): ?>
                <span class="parking-status status-available"><i class="bi bi-check-circle"></i> Status: Available</span>
                <p>This parking slot is ready for booking.</p>
                <div class="parking-actions">
                    <form method="POST">
                        <input type="hidden" name="slot_id" value="<?= (int)$slot["id"] ?>">
                        <button type="submit" name="book_slot" value="1" class="parking-btn book-btn"><i class="bi bi-calendar-check"></i> Book Slot</button>
                    </form>
                </div>

            <?php elseif($bookingStatus==="booked"): ?>
                <span class="parking-status status-booked"><i class="bi bi-clock-history"></i> Status: Booked</span>
                <?php if($isOwner): ?>
                    <p>Your booking is active.</p>
                    <div class="booking-timer" data-expiry="<?= (int)$slot["expires_timestamp"] ?>">
                        <i class="bi bi-hourglass-split"></i> Time remaining:
                        <strong class="timer-value">--:--</strong>
                    </div>
                    <div class="parking-actions">
                        <form method="POST">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="open_gate" value="1" class="parking-btn open-btn"><i class="bi bi-door-open"></i> Open Gate</button>
                        </form>
                        <form method="POST">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="cancel_booking" value="1" class="parking-btn cancel-btn"><i class="bi bi-x-circle"></i> Cancel Booking</button>
                        </form>
                    </div>
                <?php else: ?>
                    <p>This slot is booked by another user.</p>
                    <?php if($isAdminOrDev): ?>
                        <div class="parking-actions">
                            <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this parking booking??');">
                                <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                                <button type="submit" name="admin_cancel_booking" value="1" class="parking-btn cancel-btn"><i class="bi bi-x-circle"></i> Cancel Booking</button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif($bookingStatus==="opened"): ?>
                <span class="parking-status status-booked"><i class="bi bi-unlock"></i> Status: Gate Opened</span>
                <?php if($isOwner): ?>
                    <p>Gate is open. After parking your vehicle, press I've Parked to close the gate.</p>
                <?php else: ?>
                    <p>This slot is currently reserved.</p>
                <?php endif; ?>
                <div class="parking-actions">
                    <?php if($isOwner): ?>
                        <form method="POST">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="mark_occupied" value="1" class="parking-btn parked-btn"><i class="bi bi-car-front"></i> I've Parked</button>
                        </form>
                    <?php endif; ?>
                    <?php if($isAdminOrDev): ?>
                        <form method="POST" onsubmit="return confirm('ഈ പാർക്കിംഗ് ബുക്കിംഗ് ക്യാൻസൽ ചെയ്യണമെന്ന് ഉറപ്പാണോ?');">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="admin_cancel_booking" value="1" class="parking-btn cancel-btn"><i class="bi bi-x-circle"></i> Cancel Booking</button>
                        </form>
                    <?php endif; ?>
                </div>

            <?php elseif($bookingStatus==="occupied"): ?>
                <span class="parking-status status-occupied"><i class="bi bi-car-front-fill"></i> Status: Occupied</span>
                <?php if($isOwner): ?>
                    <p>Your vehicle is currently parked here.</p>
                <?php else: ?>
                    <p>This parking slot is occupied.</p>
                <?php endif; ?>
                <div class="parking-actions">
                    <?php if($isOwner): ?>
                        <form method="POST">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="leave_parking" value="1" class="parking-btn leave-btn"><i class="bi bi-box-arrow-right"></i> Leave Parking</button>
                        </form>
                    <?php endif; ?>
                    <?php if($isAdminOrDev): ?>
                        <form method="POST" onsubmit="return confirm('ഈ പാർക്കിംഗ് ബുക്കിംഗ് ക്യാൻസൽ ചെയ്യണമെന്ന് ഉറപ്പാണോ?');">
                            <input type="hidden" name="booking_id" value="<?= (int)$slot["booking_id"] ?>">
                            <button type="submit" name="admin_cancel_booking" value="1" class="parking-btn cancel-btn"><i class="bi bi-x-circle"></i> Cancel Booking</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if($totalSlots===0): ?>
        <div class="parking-slot-card"><h3>No Parking Slots Available</h3><p>Parking slots have not been added yet.</p></div>
    <?php endif; ?>
    </div>
</section>

<section class="parking-information">
    <h3><i class="bi bi-info-circle"></i> IoT Parking and Gate Information</h3>
    <p>Users can book an available parking slot for 30 minutes. After opening the entry gate, the system waits up to 3 minutes for a vehicle. If no vehicle is detected, the booking is cancelled automatically. After parking, press I've Parked to close the gate. To leave, press Leave Parking. The slot becomes available only after the ESP32 detects the vehicle exit and confirms that the gate has closed.</p>
</section>

<footer class="dashboard-footer">© 2026 Smart Village – IoT Based Digital Panchayat. All Rights Reserved.</footer>
</main>
</div>

<script src="assets/js/script.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.querySelectorAll(".booking-timer").forEach(function(timer){
    const expiry = Number(timer.dataset.expiry)*1000;
    const value = timer.querySelector(".timer-value");
    let reloading = false;

    function update(){
        const remaining = Math.max(0,Math.floor((expiry-Date.now())/1000));
        value.textContent = String(Math.floor(remaining/60)).padStart(2,"0")+":"+String(remaining%60).padStart(2,"0");

        if(remaining<=0 && !reloading){
            reloading = true;
            setTimeout(()=>window.location.replace("parking.php"),1500);
            return false;
        }
        return true;
    }

    update();
    const interval = setInterval(()=>{if(!update()) clearInterval(interval);},1000);
});
</script>
</body>
</html>
