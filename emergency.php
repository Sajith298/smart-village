<?php
session_start();
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}
require_once "db.php";

$userId = (int)$_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));
$isDeveloper = ($userRole === "developer");
$currentPage = basename($_SERVER["PHP_SELF"]);

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];
$emergencyMessage = "";
$emergencyMessageType = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function verifyEmergencyCsrfToken() {
    return isset($_POST["csrf_token"], $_SESSION["csrf_token"])
        && hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]);
}

// STREET LIGHT ACCESS
$showStreetLights = $isDeveloper;
if (!$showStreetLights) {
    $stmt = $conn->prepare("SELECT id FROM street_light_permissions WHERE user_id=? AND permission_status='granted' LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $showStreetLights = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    }
}

// POST ACTIONS
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verifyEmergencyCsrfToken()) {
        $emergencyMessage = "Invalid security token. Please refresh and try again.";
        $emergencyMessageType = "error";
    } elseif (isset($_POST["add_contact"])) {
        if (!$isDeveloper) {
            $emergencyMessage = "Access denied.";
            $emergencyMessageType = "error";
        } else {
            $serviceName = trim($_POST["service_name"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $icon = trim($_POST["icon"] ?? "📞");

            if (!$serviceName || !$description || !$phone || !$icon) {
                $emergencyMessage = "Please fill in all fields.";
                $emergencyMessageType = "error";
            } elseif (strlen($serviceName) > 150 || strlen($phone) > 20) {
                $emergencyMessage = "Service name or phone number is too long.";
                $emergencyMessageType = "error";
            } else {
                $stmt = $conn->prepare("INSERT INTO emergency_contacts (service_name,description,phone,icon,created_by) VALUES (?,?,?,?,?)");
                if ($stmt) {
                    $stmt->bind_param("ssssi", $serviceName, $description, $phone, $icon, $userId);
                    if ($stmt->execute()) {
                        $emergencyMessage = "Emergency contact added successfully!";
                        $emergencyMessageType = "success";
                    } else {
                        $emergencyMessage = "Unable to add emergency contact.";
                        $emergencyMessageType = "error";
                    }
                    $stmt->close();
                } else {
                    $emergencyMessage = "Database error. Unable to add contact.";
                    $emergencyMessageType = "error";
                }
            }
        }
    } elseif (isset($_POST["delete_contact"])) {
        if (!$isDeveloper) {
            $emergencyMessage = "Access denied.";
            $emergencyMessageType = "error";
        } else {
            $contactId = (int)($_POST["contact_id"] ?? 0);
            if ($contactId > 0) {
                $stmt = $conn->prepare("DELETE FROM emergency_contacts WHERE id=?");
                if ($stmt) {
                    $stmt->bind_param("i", $contactId);
                    if ($stmt->execute() && $stmt->affected_rows > 0) {
                        $emergencyMessage = "Emergency contact deleted successfully!";
                        $emergencyMessageType = "success";
                    } else {
                        $emergencyMessage = "Unable to delete emergency contact.";
                        $emergencyMessageType = "error";
                    }
                    $stmt->close();
                } else {
                    $emergencyMessage = "Database error. Unable to delete contact.";
                    $emergencyMessageType = "error";
                }
            } else {
                $emergencyMessage = "Invalid emergency contact.";
                $emergencyMessageType = "error";
            }
        }
    }
}

// FETCH CONTACTS
$contacts = [];
$stmt = $conn->prepare("SELECT id,service_name,description,phone,icon FROM emergency_contacts ORDER BY id ASC");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $contacts[] = $row;
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Emergency Information | Smart Village</title>

<script>
try {
    if (localStorage.getItem("smartVillageTheme") === "light")
        document.documentElement.classList.add("light-theme");
} catch(e) {}
</script>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/css/dashboard.css">

<style>
.emergency-section{margin-top:30px}
.emergency-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:22px;margin-top:25px}
.emergency-card{background:#111d35;border:1px solid #243653;border-radius:15px;padding:25px;transition:.3s}
.emergency-card:hover{transform:translateY(-5px);border-color:#22d3ee}
.emergency-icon{width:50px;height:50px;display:flex;align-items:center;justify-content:center;border-radius:12px;background:rgba(34,211,238,.12);font-size:25px;margin-bottom:18px}
.emergency-card h3{color:#fff;font-size:17px;margin-bottom:10px;overflow-wrap:anywhere}
.emergency-card p{color:#94a3b8;font-size:13px;line-height:1.7;overflow-wrap:anywhere}
.emergency-number{color:#22d3ee;font-size:15px;font-weight:600;margin-top:15px}
.emergency-number a{color:#22d3ee;text-decoration:none}
.emergency-number a:hover{text-decoration:underline}
.emergency-info{margin-top:30px;padding:22px;background:rgba(34,211,238,.07);border:1px solid rgba(34,211,238,.2);border-radius:14px}
.emergency-info h3{color:#22d3ee;margin-bottom:10px;font-size:17px}
.emergency-info p{color:#94a3b8;font-size:13px;line-height:1.7;margin-bottom:0}
.emergency-form{margin-top:20px}
.emergency-form .form-group{margin-bottom:15px}
.emergency-form label{display:block;color:#cbd5e1;font-size:13px;margin-bottom:8px}
.emergency-form input,.emergency-form textarea,.emergency-form select{width:100%;padding:12px 14px;background:#0b162b;border:1px solid #243653;border-radius:8px;color:#fff;font-size:14px;outline:none;box-sizing:border-box;font-family:inherit}
.emergency-form textarea{min-height:100px;resize:vertical}
.emergency-form input:focus,.emergency-form textarea:focus,.emergency-form select:focus{border-color:#22d3ee;box-shadow:0 0 0 3px rgba(34,211,238,.1)}
.emergency-form button{padding:11px 20px;background:#0891b2;color:#fff;border:0;border-radius:8px;cursor:pointer;font-weight:600;transition:.3s}
.emergency-form button:hover{background:#0e7490}

/* AMBULANCE BUTTONS */
.ambulance-actions{display:flex;flex-direction:column;gap:10px;margin-top:18px}
.ambulance-call-btn,.ambulance-location-btn,.ambulance-sms-btn{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;padding:12px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer;transition:.3s;box-sizing:border-box}
.ambulance-call-btn{background:#16a34a;color:#fff;border:1px solid #16a34a}
.ambulance-call-btn:hover{background:#15803d;color:#fff}
.ambulance-location-btn{background:#2563eb;color:#fff;border:1px solid #2563eb}
.ambulance-location-btn:hover{background:#1d4ed8}
.ambulance-sms-btn{background:#0891b2;color:#fff;border:1px solid #0891b2}
.ambulance-sms-btn:hover{background:#0e7490}
.ambulance-actions button:disabled{opacity:.65;cursor:wait}
.location-message{font-size:12px;margin:0;color:#22c55e;text-align:center}
.location-message.error{color:#f87171}
.location-message.success{color:#22c55e}

.edit-emergency-btn{display:inline-block;padding:9px 18px;margin-top:15px;background:rgba(34,211,238,.12);color:#22d3ee;border:1px solid #22d3ee;border-radius:7px;font-size:13px;font-weight:600;cursor:pointer;transition:.3s;text-decoration:none}
.edit-emergency-btn:hover{background:#0891b2;color:#fff;border-color:#0891b2;transform:translateY(-2px)}
.delete-emergency-btn{padding:9px 18px;background:#dc2626;color:#fff;border:0;border-radius:7px;cursor:pointer;font-size:13px;font-weight:600;transition:.3s}
.delete-emergency-btn:hover{background:#b91c1c;transform:translateY(-2px)}
.emergency-message{margin:20px 0;padding:13px 16px;border-radius:8px;font-size:14px}
.emergency-message.success{background:rgba(34,197,94,.12);color:#4ade80;border:1px solid #22c55e}
.emergency-message.error{background:rgba(239,68,68,.12);color:#f87171;border:1px solid #ef4444}
.emergency-empty{grid-column:1/-1;text-align:center;padding:35px 20px;border:1px dashed #334155;border-radius:14px;color:#94a3b8}
.emergency-empty i{display:block;font-size:32px;color:#22d3ee;margin-bottom:12px}

/* SIDEBAR */
.sidebar{display:flex;flex-direction:column;min-height:100vh}
.sidebar-menu{display:flex;flex-direction:column;flex:1;overflow-y:auto}
.sidebar-account{margin-top:auto}
.sidebar .menu-item{display:flex;align-items:center;gap:13px}
.sidebar .menu-item .sidebar-icon{width:34px;min-width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:10px;font-size:16px;line-height:1;transition:.25s;background:rgba(255,255,255,.08)}
.sidebar .menu-item .sidebar-icon i{display:block}
.sidebar .menu-item:hover .sidebar-icon{transform:scale(1.08)}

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

html.light-theme body .emergency-card,html.light-theme body .emergency-info{background:#fff;border-color:#e2e8f0;box-shadow:0 4px 15px rgba(15,23,42,.04)}
html.light-theme body .emergency-card h3{color:#1e293b}
html.light-theme body .emergency-card p,html.light-theme body .emergency-info p{color:#64748b}
html.light-theme body .emergency-info h3{color:#0284c7}
html.light-theme body .emergency-form label{color:#475569}
html.light-theme body .emergency-form input,html.light-theme body .emergency-form textarea,html.light-theme body .emergency-form select{background:#f8fafc;color:#1e293b;border-color:#cbd5e1}
html.light-theme body .emergency-form input::placeholder,html.light-theme body .emergency-form textarea::placeholder{color:#94a3b8}
html.light-theme body .emergency-empty{color:#64748b;border-color:#cbd5e1}
html.light-theme body .ambulance-location-btn,html.light-theme body .ambulance-sms-btn{color:#fff}

@media(max-width:600px){
    .emergency-grid{grid-template-columns:1fr}
    .emergency-info{padding:18px}
    .emergency-card{padding:20px}
}
</style>
</head>

<body>
<div class="dashboard-container">

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-logo">SV</div>
        <div><h2>SMART VILLAGE</h2><span>Digital Panchayat</span></div>
    </div>

    <div class="sidebar-menu">
        <p class="menu-title">MAIN MENU</p>
        <a href="dashboard.php" class="menu-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-grid-1x2-fill"></i></span>Dashboard</a>

        <?php if ($showStreetLights): ?>
        <a href="street_lights.php" class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-lightbulb-fill"></i></span>Street Lights</a>
        <?php endif; ?>

        <a href="weather.php" class="menu-item <?= $currentPage === 'weather.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-cloud-sun-fill"></i></span>Weather Monitoring</a>
        <a href="parking.php" class="menu-item <?= $currentPage === 'parking.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-p-square-fill"></i></span>Parking Status</a>

        <p class="menu-title">PANCHAYAT SERVICES</p>
        <a href="complaints.php" class="menu-item <?= $currentPage === 'complaints.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-clipboard-check-fill"></i></span>Complaints</a>
        <a href="notices.php" class="menu-item <?= $currentPage === 'notices.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-megaphone-fill"></i></span>Notices</a>
        <a href="emergency.php" class="menu-item <?= $currentPage === 'emergency.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>Emergency Info</a>

        <p class="menu-title">SYSTEM</p>
        <a href="settings.php" class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-gear-fill"></i></span>Settings</a>
    </div>

    <div class="sidebar-account">
        <a href="profile.php" class="menu-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="bi bi-person-circle"></i></span>My Profile</a>
        <a href="logout.php" class="menu-item logout"><span class="sidebar-icon"><i class="bi bi-box-arrow-right"></i></span>Logout</a>
    </div>
    <div class="sidebar-footer"><span class="online-dot"></span>System Online</div>
</aside>

<!-- MAIN CONTENT -->
<main class="main-content">
<header class="top-header">
    <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle navigation"><i class="bi bi-list"></i></button>
    <div><h1>Emergency Information</h1><p>Important emergency contacts and services</p></div>
    <div class="header-profile">
        <div class="notification"><i class="bi bi-bell"></i></div>
        <div class="profile-avatar"><?= e(strtoupper(substr($userName, 0, 1))) ?></div>
        <div class="profile-info"><strong><?= e($userName) ?></strong><span><?= e(ucfirst($userRole)) ?></span></div>
    </div>
</header>

<section class="emergency-section">
    <div class="page-intro">
        <h1>Emergency Services</h1>
        <p>Quick access to important emergency services in your village.</p>
    </div>

    <?php if ($emergencyMessage !== ""): ?>
    <div class="emergency-message <?= e($emergencyMessageType) ?>"><?= e($emergencyMessage) ?></div>
    <?php endif; ?>

    <!-- ADD CONTACT -->
    <?php if ($isDeveloper): ?>
    <div class="emergency-info">
        <h3><i class="bi bi-plus-circle-fill"></i> Add Emergency Contact</h3>
        <form method="POST" class="emergency-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div class="form-group">
                <label for="serviceName">Service Name</label>
                <input type="text" id="serviceName" name="service_name" maxlength="150" placeholder="e.g. Police Station" required>
            </div>
            <div class="form-group">
                <label for="serviceDescription">Description</label>
                <textarea id="serviceDescription" name="description" placeholder="Enter service details" required></textarea>
            </div>
            <div class="form-group">
                <label for="servicePhone">Phone Number</label>
                <input type="tel" id="servicePhone" name="phone" maxlength="20" placeholder="Enter contact number" required>
            </div>
            <div class="form-group">
                <label for="serviceIcon">Choose Service Icon</label>
                <select id="serviceIcon" name="icon" required>
                    <option value="🚔">🚔 Police Station</option>
                    <option value="🏥">🏥 Hospital</option>
                    <option value="🚒">🚒 Fire & Rescue</option>
                    <option value="🚑">🚑 Ambulance</option>
                    <option value="🏛️">🏛️ Panchayat Office</option>
                    <option value="📞">📞 Emergency Helpline</option>
                    <option value="⚡">⚡ Electricity</option>
                    <option value="💧">💧 Water Supply</option>
                    <option value="🌳">🌳 Disaster Management</option>
                    <option value="🛣️">🛣️ Road Services</option>
                    <option value="🩺">🩺 Medical Services</option>
                    <option value="🛡️">🛡️ Security</option>
                </select>
            </div>
            <button type="submit" name="add_contact" value="1"><i class="bi bi-plus-lg"></i> Add Emergency Contact</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- CONTACT CARDS -->
    <div class="emergency-grid">
        <?php if ($contacts): ?>
            <?php foreach ($contacts as $contact): ?>
            <div class="emergency-card">
                <div class="emergency-icon"><?= e($contact["icon"]) ?></div>
                <h3><?= e($contact["service_name"]) ?></h3>
                <p><?= nl2br(e($contact["description"])) ?></p>
                <div class="emergency-number">Contact: <a href="tel:<?= e($contact["phone"]) ?>"><?= e($contact["phone"]) ?></a></div>

                <?php if (stripos($contact["service_name"], "ambulance") !== false): ?>
                <div class="ambulance-actions">
                    <a href="tel:<?= e($contact["phone"]) ?>" class="ambulance-call-btn"><i class="bi bi-telephone-fill"></i> Call Ambulance</a>

                    <button type="button" class="ambulance-location-btn" onclick="copyCurrentLocation(this)">
                        <i class="bi bi-geo-alt-fill"></i> Copy Current Location
                    </button>

                    <button type="button" class="ambulance-sms-btn" data-phone="<?= e($contact["phone"]) ?>" onclick="shareLocationViaSMS(this)">
                        <i class="bi bi-chat-dots-fill"></i> Share Location via SMS
                    </button>

                    <p class="location-message" aria-live="polite"></p>
                </div>
                <?php endif; ?>

                <?php if ($isDeveloper): ?>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:15px">
                    <a href="edit_emergency.php?id=<?= (int)$contact["id"] ?>" class="edit-emergency-btn"><i class="bi bi-pencil-square"></i> Edit</a>
                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this contact?');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="contact_id" value="<?= (int)$contact["id"] ?>">
                        <button type="submit" name="delete_contact" value="1" class="delete-emergency-btn"><i class="bi bi-trash3"></i> Delete</button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
        <div class="emergency-empty">
            <i class="bi bi-telephone-x"></i>
            <strong>No Emergency Contacts Available</strong>
            <p>Emergency contact details have not been added yet.</p>
        </div>
        <?php endif; ?>
    </div>

    <div class="emergency-info">
        <h3><i class="bi bi-info-circle-fill"></i> Important Information</h3>
        <p>Emergency contact details will be updated by the Panchayat Administration. Please use verified local contact information when this page is officially implemented.</p>
    </div>
</section>

<footer class="dashboard-footer">© 2026 Smart Village – IoT Based Digital Panchayat. All Rights Reserved.</footer>
</main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/script.js"></script>

<script>
// GET CURRENT LOCATION
function getCurrentLocation(button, callback) {
    const message = button.parentElement.querySelector(".location-message");
    const originalText = button.innerHTML;

    function showMessage(text, type = "") {
        message.textContent = text;
        message.className = "location-message " + type;
    }

    if (!navigator.geolocation) {
        showMessage("Location is not supported by this browser.", "error");
        return;
    }

    button.disabled = true;
    button.innerHTML = '<i class="bi bi-hourglass-split"></i> Getting Location...';
    showMessage("Getting your current location...");

    navigator.geolocation.getCurrentPosition(
        async position => {
            const lat = position.coords.latitude;
            const lon = position.coords.longitude;
            const mapLink = `https://www.google.com/maps?q=${lat},${lon}`;

            try {
                await callback(mapLink);
                showMessage("Location processed successfully.", "success");
            } catch (error) {
                showMessage("Unable to complete action. Please try again.", "error");
            }

            button.disabled = false;
            button.innerHTML = originalText;
        },
        error => {
            const errors = {
                1: "Please allow location permission.",
                2: "Location unavailable. Check GPS.",
                3: "Location request timed out. Try again."
            };
            showMessage(errors[error.code] || "Unable to get location.", "error");
            button.disabled = false;
            button.innerHTML = originalText;
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
}

// COPY CURRENT LOCATION
function copyCurrentLocation(button) {
    getCurrentLocation(button, async mapLink => {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(mapLink);
        } else {
            const textarea = document.createElement("textarea");
            textarea.value = mapLink;
            textarea.style.position = "fixed";
            textarea.style.opacity = "0";
            document.body.appendChild(textarea);
            textarea.select();
            const copied = document.execCommand("copy");
            textarea.remove();
            if (!copied) throw new Error("Copy failed");
        }
    });
}

// SHARE LOCATION THROUGH SMS
function shareLocationViaSMS(button) {
    getCurrentLocation(button, async mapLink => {
        const phone = button.dataset.phone;
        const message = `Emergency! My current location: ${mapLink}`;
        const smsURL = `sms:${phone}?body=${encodeURIComponent(message)}`;
        window.location.href = smsURL;
    });
}
</script>
</body>
</html>