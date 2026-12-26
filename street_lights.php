<?php
session_start();
require_once "db.php";

// CHECK LOGIN
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$userId = (int)$_SESSION["user_id"];
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));
$userName = $_SESSION["user_name"] ?? "User";
$currentPage = basename($_SERVER["PHP_SELF"]);

// DEVELOPER DEFAULT ACCESS
$hasAccess = ($userRole === "developer");

// CHECK NORMAL USER PERMISSION
if (!$hasAccess && $userRole === "user") {
    $stmt = $conn->prepare("
        SELECT id FROM street_light_permissions
        WHERE user_id = ? AND permission_status = 'granted'
        LIMIT 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $hasAccess = ($stmt->get_result()->num_rows > 0);
    $stmt->close();
}

if (!$hasAccess) {
    header("Location: dashboard.php");
    exit();
}

// MESSAGES
$message = "";
$messageType = "";

// STREET LIGHT CONTROL
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    (isset($_POST["light_action"]) || isset($_POST["master_action"]))
) {
    if (isset($_POST["light_action"])) {
        $light = (int)($_POST["light_number"] ?? 0);
        $state = (int)($_POST["is_on"] ?? -1);

        if ($light >= 1 && $light <= 4 && in_array($state, [0, 1], true)) {
            $stmt = $conn->prepare("
                UPDATE street_light_states
                SET is_on = ? WHERE light_number = ?
            ");
            $stmt->bind_param("ii", $state, $light);
            $stmt->execute();
            $stmt->close();
        }
    }

    if (isset($_POST["master_action"])) {
        $state = (int)$_POST["master_action"];

        if (in_array($state, [0, 1], true)) {
            $stmt = $conn->prepare("
                UPDATE street_light_states SET is_on = ?
            ");
            $stmt->bind_param("i", $state);
            $stmt->execute();
            $stmt->close();
        }
    }

    header("Location: street_lights.php");
    exit();
}

// GET LIGHT STATUS
$lightStates = [];

$result = $conn->query("
    SELECT light_number, is_on
    FROM street_light_states
    ORDER BY light_number
");

while ($row = $result->fetch_assoc()) {
    $lightStates[(int)$row["light_number"]] = (int)$row["is_on"];
}

$lightsOn = count(array_filter($lightStates));
$lightsOff = 4 - $lightsOn;
$allLightsOn = ($lightsOn === 4);

// DEVELOPER PERMISSION MANAGEMENT
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $userRole === "developer"
) {
    $userCode = trim($_POST["user_code"] ?? "");
    $action = $_POST["permission_action"] ?? "";

    if (!preg_match('/^SV-\d{4}-\d{6}$/', $userCode)) {
        $message = "Please enter a valid User ID.";
        $messageType = "error";

    } elseif (!in_array($action, ["grant", "revoke"], true)) {
        $message = "Invalid permission action.";
        $messageType = "error";

    } else {
        $stmt = $conn->prepare("
            SELECT id FROM users
            WHERE user_code = ?
            AND role = 'user'
            AND status = 'active'
            LIMIT 1
        ");
        $stmt->bind_param("s", $userCode);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $message = "Normal user not found.";
            $messageType = "error";
        } else {
            $targetUserId = (int)$result->fetch_assoc()["id"];
            $permissionStatus = ($action === "grant") ? "granted" : "revoked";

            $permissionStmt = $conn->prepare("
                INSERT INTO street_light_permissions
                (user_id, granted_by, permission_status)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE
                granted_by = VALUES(granted_by),
                permission_status = VALUES(permission_status)
            ");
            $permissionStmt->bind_param(
                "iis",
                $targetUserId,
                $userId,
                $permissionStatus
            );

            if ($permissionStmt->execute()) {
                $message = ($action === "grant")
                    ? "Street Light access granted successfully."
                    : "Street Light access revoked successfully.";
                $messageType = "success";
            } else {
                $message = "Unable to update permission.";
                $messageType = "error";
            }

            $permissionStmt->close();
        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Street Lights | Smart Village</title>

<script>
(function () {
    try {
        if (localStorage.getItem("smartVillageTheme") === "light") {
            document.documentElement.classList.add("light-theme");
        }
    } catch (error) {}
})();
</script>

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<link rel="stylesheet" href="assets/css/dashboard.css">

<style>
/* PAGE INTRO */
.page-intro {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    padding: 24px;
    border-radius: 14px;
    margin-bottom: 25px;
}
.page-intro h2 {
    font-size: 23px;
    margin: 10px 0;
    color: var(--text-color, #172033);
}
.page-intro p {
    color: var(--muted-text, #64748b);
    line-height: 1.6;
}
.welcome-label {
    color: #0785b5;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

/* PERMISSION MANAGEMENT */
.permission-section {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}
.permission-section .section-heading {
    margin-bottom: 15px;
}
.permission-section .section-heading h2 {
    color: var(--text-color, #172033);
}
.permission-section .section-heading span {
    color: #0785b5;
}
.permission-form {
    margin-top: 15px;
}
.permission-form label {
    display: block;
    color: var(--muted-text, #64748b);
    margin-bottom: 9px;
    font-size: 13px;
}
.permission-form input {
    width: 100%;
    padding: 12px 14px;
    border-radius: 9px;
    border: 1px solid var(--border-color, #dbe2ea);
    background: var(--input-bg, #fff);
    color: var(--text-color, #172033);
    font-size: 14px;
    outline: none;
}
.permission-form input:focus {
    border-color: #0785b5;
}
.permission-buttons {
    display: flex;
    gap: 10px;
    margin-top: 14px;
}
.permission-buttons button {
    padding: 11px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    color: white;
}
.grant-btn { background: #07865d; }
.revoke-btn { background: #d64545; }
.permission-message {
    padding: 12px;
    border-radius: 8px;
    margin: 12px 0;
    font-size: 13px;
}
.permission-message.success {
    background: #e5f8ef;
    color: #087447;
}
.permission-message.error {
    background: #fff0f0;
    color: #bd2929;
}

/* SUMMARY */
.light-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 25px;
}
.light-summary-card {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    padding: 20px;
    border-radius: 13px;
}
.light-summary-card span {
    color: var(--muted-text, #64748b);
    font-size: 13px;
}
.light-summary-card h2 {
    color: var(--text-color, #172033);
    margin-top: 9px;
    font-size: 27px;
}

/* MASTER CONTROL */
.master-control-card {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}
.master-control-info h3 {
    color: var(--text-color, #172033);
    font-size: 17px;
    margin-bottom: 7px;
}
.master-control-info p {
    color: var(--muted-text, #64748b);
    font-size: 13px;
    line-height: 1.5;
}
.master-status {
    display: inline-block;
    margin-top: 10px;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}
.master-status.on {
    background: #dcfce7;
    color: #15803d;
}
.master-status.off {
    background: #fee2e2;
    color: #b91c1c;
}
.master-toggle {
    min-width: 135px;
    padding: 13px 22px;
    border: none;
    border-radius: 9px;
    color: white;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}
.master-toggle.turn-on { background: #07865d; }
.master-toggle.turn-off { background: #d64545; }
.master-toggle:hover {
    opacity: .88;
    transform: translateY(-1px);
}

/* STREET LIGHT CARDS */
.light-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}
.light-card {
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 14px;
    padding: 20px;
    transition: .2s ease;
}
.light-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 16px rgba(0,0,0,.06);
}
.light-card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
}
.light-icon { font-size: 28px; }
.light-status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}
.light-status.on {
    background: #dcfce7;
    color: #15803d;
}
.light-status.off {
    background: #fee2e2;
    color: #b91c1c;
}
.light-card h3 {
    color: var(--text-color, #172033);
    font-size: 17px;
    margin-bottom: 7px;
}
.light-card p {
    color: var(--muted-text, #64748b);
    font-size: 13px;
    line-height: 1.5;
}
.light-control-btn {
    width: 100%;
    margin-top: 16px;
    padding: 11px 15px;
    border: 0;
    border-radius: 8px;
    color: #fff;
    font-weight: 700;
    cursor: pointer;
}
.light-control-btn.turn-on { background: #07865d; }
.light-control-btn.turn-off { background: #d64545; }
.light-control-btn:hover { opacity: .88; }

/* INFORMATION NOTE */
.info-note {
    margin-top: 22px;
    padding: 15px 17px;
    border-radius: 10px;
    background: var(--card-bg, #fff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-left: 4px solid #0785b5;
    color: var(--muted-text, #64748b);
    font-size: 13px;
    line-height: 1.6;
}
.info-note strong {
    color: var(--text-color, #172033);
}

/* DARK THEME */
html:not(.light-theme) body .permission-section,
html:not(.light-theme) body .page-intro,
html:not(.light-theme) body .light-summary-card,
html:not(.light-theme) body .light-card,
html:not(.light-theme) body .master-control-card,
html:not(.light-theme) body .info-note {
    background: #172f59;
    border-color: #28518b;
}
html:not(.light-theme) body .page-intro h2,
html:not(.light-theme) body .light-card h3,
html:not(.light-theme) body .light-summary-card h2,
html:not(.light-theme) body .master-control-info h3,
html:not(.light-theme) body .info-note strong {
    color: #fff;
}
html:not(.light-theme) body .page-intro p,
html:not(.light-theme) body .light-card p,
html:not(.light-theme) body .light-summary-card span,
html:not(.light-theme) body .master-control-info p,
html:not(.light-theme) body .info-note,
html:not(.light-theme) body .permission-form label {
    color: #c6dcf8;
}
html:not(.light-theme) body .permission-form input {
    background: #102443;
    border-color: #31517c;
    color: #fff;
}

/* SIDEBAR */
.sidebar {
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}
.sidebar-menu {
    display: flex;
    flex-direction: column;
    flex: 1;
}
.sidebar-account { margin-top: auto; }
.sidebar .menu-item {
    display: flex;
    align-items: center;
    gap: 13px;
}
.sidebar .menu-item .sidebar-icon {
    width: 34px;
    min-width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 16px;
    line-height: 1;
    transition: .25s ease;
    background: rgba(255,255,255,.08);
}
.sidebar .menu-item .sidebar-icon i { display: block; }
.sidebar .menu-item:hover .sidebar-icon { transform: scale(1.08); }

/* DARK ICON COLORS */
.sidebar .menu-item[href="dashboard.php"] .sidebar-icon {
    color: #60a5fa; background: rgba(96,165,250,.13);
}
.sidebar .menu-item[href="street_lights.php"] .sidebar-icon {
    color: #facc15; background: rgba(250,204,21,.13);
}
.sidebar .menu-item[href="weather.php"] .sidebar-icon {
    color: #38bdf8; background: rgba(56,189,248,.13);
}
.sidebar .menu-item[href="parking.php"] .sidebar-icon {
    color: #c084fc; background: rgba(192,132,252,.13);
}
.sidebar .menu-item[href="complaints.php"] .sidebar-icon {
    color: #fb923c; background: rgba(251,146,60,.13);
}
.sidebar .menu-item[href="notices.php"] .sidebar-icon {
    color: #fbbf24; background: rgba(251,191,36,.13);
}
.sidebar .menu-item[href="emergency.php"] .sidebar-icon {
    color: #f87171; background: rgba(248,113,113,.13);
}
.sidebar .menu-item[href="settings.php"] .sidebar-icon {
    color: #cbd5e1; background: rgba(203,213,225,.10);
}
.sidebar .menu-item[href="profile.php"] .sidebar-icon {
    color: #4ade80; background: rgba(74,222,128,.13);
}
.sidebar .menu-item.logout .sidebar-icon {
    color: #f87171; background: rgba(248,113,113,.13);
}

/* LIGHT THEME ICON COLORS */
html.light-theme body .sidebar .menu-item[href="dashboard.php"] .sidebar-icon {
    color: #2563eb; background: #dbeafe;
}
html.light-theme body .sidebar .menu-item[href="street_lights.php"] .sidebar-icon {
    color: #ca8a04; background: #fef9c3;
}
html.light-theme body .sidebar .menu-item[href="weather.php"] .sidebar-icon {
    color: #0284c7; background: #e0f2fe;
}
html.light-theme body .sidebar .menu-item[href="parking.php"] .sidebar-icon {
    color: #9333ea; background: #f3e8ff;
}
html.light-theme body .sidebar .menu-item[href="complaints.php"] .sidebar-icon {
    color: #ea580c; background: #ffedd5;
}
html.light-theme body .sidebar .menu-item[href="notices.php"] .sidebar-icon {
    color: #d97706; background: #fef3c7;
}
html.light-theme body .sidebar .menu-item[href="emergency.php"] .sidebar-icon {
    color: #dc2626; background: #fee2e2;
}
html.light-theme body .sidebar .menu-item[href="settings.php"] .sidebar-icon {
    color: #475569; background: #e2e8f0;
}
html.light-theme body .sidebar .menu-item[href="profile.php"] .sidebar-icon {
    color: #16a34a; background: #dcfce7;
}
html.light-theme body .sidebar .menu-item.logout .sidebar-icon {
    color: #dc2626; background: #fee2e2;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    .light-summary { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 600px) {
    .light-summary, .light-list { grid-template-columns: 1fr; }
    .permission-buttons { flex-direction: column; }
    .permission-buttons button { width: 100%; }
    .master-control-card {
        flex-direction: column;
        align-items: stretch;
    }
    .master-toggle { width: 100%; }
}
</style>
</head>

<body>
<div class="dashboard-container">

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="brand-logo">SV</div>
            <div>
                <h2>SMART VILLAGE</h2>
                <span>Digital Panchayat</span>
            </div>
        </div>

        <div class="sidebar-menu">
            <p class="menu-title">MAIN MENU</p>

            <a href="dashboard.php"
               class="menu-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-grid-1x2-fill"></i></span>
                Dashboard
            </a>

            <a href="street_lights.php"
               class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-lightbulb-fill"></i></span>
                Street Lights
            </a>

            <a href="weather.php"
               class="menu-item <?= $currentPage === 'weather.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-cloud-sun-fill"></i></span>
                Weather Monitoring
            </a>

            <a href="parking.php"
               class="menu-item <?= $currentPage === 'parking.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-p-square-fill"></i></span>
                Parking Status
            </a>

            <p class="menu-title">PANCHAYAT SERVICES</p>

            <a href="complaints.php"
               class="menu-item <?= $currentPage === 'complaints.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-clipboard-check-fill"></i></span>
                Complaints
            </a>

            <a href="notices.php"
               class="menu-item <?= $currentPage === 'notices.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-megaphone-fill"></i></span>
                Notices
            </a>

            <a href="emergency.php"
               class="menu-item <?= $currentPage === 'emergency.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
                Emergency Info
            </a>

            <p class="menu-title">SYSTEM</p>

            <a href="settings.php"
               class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-gear-fill"></i></span>
                Settings
            </a>
        </div>

        <div class="sidebar-account">
            <a href="profile.php"
               class="menu-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                <span class="sidebar-icon"><i class="bi bi-person-circle"></i></span>
                My Profile
            </a>

            <a href="logout.php" class="menu-item logout">
                <span class="sidebar-icon"><i class="bi bi-box-arrow-right"></i></span>
                Logout
            </a>
        </div>

        <div class="sidebar-footer">
            <span class="online-dot"></span>
            System Online
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- HEADER -->
        <header class="top-header">
            <button class="menu-toggle" id="menuToggle" type="button">
                <i class="bi bi-list"></i>
            </button>

            <div>
                <h1>Street Lights</h1>
                <p>Smart Street Light Monitoring System</p>
            </div>

            <div class="header-profile">
                <div class="notification"><i class="bi bi-bell"></i></div>
                <div class="profile-avatar">
                    <?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?>
                </div>
                <div class="profile-info">
                    <strong><?= htmlspecialchars($userName) ?></strong>
                    <span>
                        <?= $userRole === "developer" ? "Developer" : "Village Resident" ?>
                    </span>
                </div>
            </div>
        </header>

        <!-- ACCESS MANAGEMENT -->
        <?php if ($userRole === "developer"): ?>
        <section class="permission-section">
            <div class="section-heading">
                <h2>Street Light Access Management</h2>
                <span>Developer Control</span>
            </div>

            <?php if ($message !== ""): ?>
                <div class="permission-message <?= htmlspecialchars($messageType) ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="permission-form">
                <label for="user_code">Enter Permanent User ID</label>
                <input type="text" id="user_code" name="user_code"
                       placeholder="Example: SV-2026-000002" required>

                <div class="permission-buttons">
                    <button type="submit" name="permission_action"
                            value="grant" class="grant-btn">
                        Grant Access
                    </button>

                    <button type="submit" name="permission_action"
                            value="revoke" class="revoke-btn">
                        Revoke Access
                    </button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <!-- INTRO -->
        <section class="page-intro">
            <span class="welcome-label">SMART VILLAGE IOT SYSTEM</span>
            <h2>Street Light Monitoring</h2>
            <p>
                Monitor and control four street lights independently
                or operate all lights together using the master control.
            </p>
        </section>

        <!-- SUMMARY -->
        <section>
            <div class="section-heading">
                <h2>Street Light Overview</h2>
                <span>Live monitoring</span>
            </div>

            <div class="light-summary">
                <div class="light-summary-card">
                    <span>Total Street Lights</span>
                    <h2>4</h2>
                </div>

                <div class="light-summary-card">
                    <span>Lights ON</span>
                    <h2><?= $lightsOn ?></h2>
                </div>

                <div class="light-summary-card">
                    <span>Lights OFF</span>
                    <h2><?= $lightsOff ?></h2>
                </div>
            </div>
        </section>

        <!-- MASTER CONTROL -->
        <section>
            <div class="section-heading">
                <h2>Street Light Control</h2>
                <span>Master Control</span>
            </div>

            <div class="master-control-card">
                <div class="master-control-info">
                    <h3>
                        <i class="bi bi-lightbulb-fill"></i>
                        All Street Lights
                    </h3>

                    <p>Control all four street lights together.</p>

                    <span class="master-status <?= $allLightsOn ? 'on' : 'off' ?>">
                        <?= $allLightsOn ? 'ALL LIGHTS ON' : 'ALL LIGHTS OFF' ?>
                    </span>
                </div>

                <form method="POST">
                    <button type="submit"
                            name="master_action"
                            value="<?= $allLightsOn ? 0 : 1 ?>"
                            class="master-toggle <?= $allLightsOn ? 'turn-off' : 'turn-on' ?>">
                        <?= $allLightsOn ? 'Turn OFF All' : 'Turn ON All' ?>
                    </button>
                </form>
            </div>
        </section>

        <!-- STREET LIGHT DETAILS -->
        <section>
            <div class="section-heading">
                <h2>Street Light Details</h2>
                <span>4 Independent Controls</span>
            </div>

            <div class="light-list">
                <?php for ($i = 1; $i <= 4; $i++):
                    $isOn = $lightStates[$i] ?? 0;
                ?>
                <div class="light-card">
                    <div class="light-card-top">
                        <span class="light-icon">
                            <i class="bi bi-lightbulb-fill"></i>
                        </span>

                        <span class="light-status <?= $isOn ? 'on' : 'off' ?>">
                            <?= $isOn ? 'ON' : 'OFF' ?>
                        </span>
                    </div>

                    <h3>Street Light <?= sprintf("%02d", $i) ?></h3>
                    <p>Individually controlled street light.</p>

                    <form method="POST">
                        <input type="hidden" name="light_action" value="1">
                        <input type="hidden" name="light_number" value="<?= $i ?>">
                        <input type="hidden" name="is_on" value="<?= $isOn ? 0 : 1 ?>">

                        <button type="submit"
                                class="light-control-btn <?= $isOn ? 'turn-off' : 'turn-on' ?>">
                            <?= $isOn ? 'Turn OFF' : 'Turn ON' ?>
                        </button>
                    </form>
                </div>
                <?php endfor; ?>
            </div>
        </section>

        <!-- NOTE -->
        <div class="info-note">
            <strong>Note:</strong>
            Website commands are saved in the database.
            ESP32 integration will apply each light's ON/OFF state
            to its corresponding GPIO pin.
        </div>

        <!-- FOOTER -->
        <footer class="dashboard-footer">
            © 2026 Smart Village – IoT Based Digital Panchayat.
            All Rights Reserved.
        </footer>

    </main>
</div>

<script src="assets/js/script.js"></script>
</body>
</html>