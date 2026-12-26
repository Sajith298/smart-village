<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

require_once "db.php";

$userId = (int)$_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$userEmail = $_SESSION["user_email"] ?? "";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));
$userCode = $_SESSION["user_code"] ?? "Not Available";

$isDeveloper = ($userRole === "developer");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

/* CHANGE PASSWORD */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "change_password"
) {
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrfToken)) {

        $_SESSION["password_message"] = "Invalid request. Please try again.";
        $_SESSION["password_message_type"] = "error";

    } else {

        $newPassword = $_POST["new_password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($newPassword === "" || $confirmPassword === "") {

            $_SESSION["password_message"] = "Please fill in both password fields.";
            $_SESSION["password_message_type"] = "error";

        } elseif (strlen($newPassword) < 8) {

            $_SESSION["password_message"] = "Password must contain at least 8 characters.";
            $_SESSION["password_message_type"] = "error";

        } elseif ($newPassword !== $confirmPassword) {

            $_SESSION["password_message"] = "New password and confirm password do not match.";
            $_SESSION["password_message_type"] = "error";

        } else {

            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ?
                LIMIT 1
            ");

            if (!$updateStmt) {

                $_SESSION["password_message"] = "Database error. Please try again.";
                $_SESSION["password_message_type"] = "error";

            } else {

                $updateStmt->bind_param("si", $hashedPassword, $userId);

                if (
                    $updateStmt->execute() &&
                    $updateStmt->affected_rows === 1
                ) {

                    $_SESSION["password_message"] = "Password changed successfully.";
                    $_SESSION["password_message_type"] = "success";

                } else {

                    $_SESSION["password_message"] = "Unable to update password. Please try again.";
                    $_SESSION["password_message_type"] = "error";

                }

                $updateStmt->close();
            }
        }
    }

    header("Location: settings.php");
    exit();
}

/* PASSWORD MESSAGE */

$passwordMessage = $_SESSION["password_message"] ?? "";
$passwordMessageType = $_SESSION["password_message_type"] ?? "";

unset(
    $_SESSION["password_message"],
    $_SESSION["password_message_type"]
);

/* STREET LIGHT ACCESS */

$showStreetLights = $isDeveloper;

if (!$showStreetLights) {

    $stmt = $conn->prepare("
        SELECT id
        FROM street_light_permissions
        WHERE user_id = ?
        AND permission_status = 'granted'
        LIMIT 1
    ");

    if ($stmt) {

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $showStreetLights = true;
        }

        $stmt->close();
    }
}

/* PAGE DETAILS */

$currentPage = basename($_SERVER["PHP_SELF"]);

$accountType = $isDeveloper ? "Developer" : "Village Resident";

$roleDescription = $isDeveloper
    ? "Full system management access"
    : "Village resident account";

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Settings | Smart Village</title>

<!-- EARLY SETTINGS LOADING -->

<script>
(function () {
    try {

        const theme = localStorage.getItem("smartVillageTheme");

        if (theme === "light") {
            document.documentElement.classList.add("light-theme");
        }

        const fontSize = localStorage.getItem("svFontSize");

        if (["small", "medium", "large"].includes(fontSize)) {
            document.documentElement.classList.add("font-" + fontSize);
        }

        if (localStorage.getItem("svCompactLayout") === "true") {
            document.documentElement.classList.add("compact-layout");
        }

    } catch (error) {}
})();
</script>

<!-- BOOTSTRAP -->

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
      rel="stylesheet">

<!-- BOOTSTRAP ICONS -->

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
      rel="stylesheet">

<!-- GOOGLE FONT -->

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
      rel="stylesheet">

<!-- MAIN CSS -->

<link rel="stylesheet" href="assets/css/dashboard.css">

<style>

/* =====================================
   WEATHER STANDARD SIDEBAR ICON DESIGN
===================================== */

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
    flex-shrink: 0;
    border-radius: 10px;
    font-size: 16px;
    transition: .25s ease;
    background: rgba(255,255,255,.08);
}

/* DASHBOARD */

.sidebar a[href="dashboard.php"] .sidebar-icon {
    color: #60a5fa;
    background: rgba(59,130,246,.18);
}

/* STREET LIGHTS */

.sidebar a[href="street_lights.php"] .sidebar-icon {
    color: #facc15;
    background: rgba(250,204,21,.18);
}

/* WEATHER */

.sidebar a[href="weather.php"] .sidebar-icon {
    color: #38bdf8;
    background: rgba(14,165,233,.18);
}

/* PARKING */

.sidebar a[href="parking.php"] .sidebar-icon {
    color: #c084fc;
    background: rgba(168,85,247,.18);
}

/* COMPLAINTS */

.sidebar a[href="complaints.php"] .sidebar-icon {
    color: #fb923c;
    background: rgba(249,115,22,.18);
}

/* NOTICES */

.sidebar a[href="notices.php"] .sidebar-icon {
    color: #facc15;
    background: rgba(234,179,8,.18);
}

/* EMERGENCY */

.sidebar a[href="emergency.php"] .sidebar-icon {
    color: #f87171;
    background: rgba(239,68,68,.18);
}

/* SETTINGS */

.sidebar a[href="settings.php"] .sidebar-icon {
    color: #c084fc;
    background: rgba(168,85,247,.18);
}

/* PROFILE */

.sidebar a[href="profile.php"] .sidebar-icon {
    color: #4ade80;
    background: rgba(34,197,94,.18);
}

/* LOGOUT */

.sidebar a.logout .sidebar-icon {
    color: #f87171;
    background: rgba(239,68,68,.18);
}

/* HOVER */

.sidebar .menu-item:hover .sidebar-icon {
    transform: scale(1.08);
}

/* ACTIVE */

.sidebar .menu-item.active .sidebar-icon {
    background: rgba(59,130,246,.25);
    box-shadow: 0 0 12px rgba(59,130,246,.15);
}

/* LIGHT THEME SIDEBAR */

html.light-theme body .sidebar .menu-item .sidebar-icon {
    background: rgba(15,23,42,.06);
}

html.light-theme body .sidebar a[href="dashboard.php"] .sidebar-icon {
    color: #2563eb;
    background: #dbeafe;
}

html.light-theme body .sidebar a[href="street_lights.php"] .sidebar-icon {
    color: #ca8a04;
    background: #fef3c7;
}

html.light-theme body .sidebar a[href="weather.php"] .sidebar-icon {
    color: #0284c7;
    background: #e0f2fe;
}

html.light-theme body .sidebar a[href="parking.php"] .sidebar-icon {
    color: #9333ea;
    background: #f3e8ff;
}

html.light-theme body .sidebar a[href="complaints.php"] .sidebar-icon {
    color: #ea580c;
    background: #ffedd5;
}

html.light-theme body .sidebar a[href="notices.php"] .sidebar-icon {
    color: #ca8a04;
    background: #fef3c7;
}

html.light-theme body .sidebar a[href="emergency.php"] .sidebar-icon {
    color: #dc2626;
    background: #fee2e2;
}

html.light-theme body .sidebar a[href="settings.php"] .sidebar-icon {
    color: #9333ea;
    background: #f3e8ff;
}

html.light-theme body .sidebar a[href="profile.php"] .sidebar-icon {
    color: #16a34a;
    background: #dcfce7;
}

html.light-theme body .sidebar a.logout .sidebar-icon {
    color: #dc2626;
    background: #fee2e2;
}

/* =====================================
   SETTINGS PAGE
===================================== */

.settings-section {
    margin-top: 25px;
}

.settings-container {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
    margin-top: 25px;
}

.settings-card {
    background: #111d35;
    border: 1px solid #243653;
    border-radius: 16px;
    padding: 24px;
    min-width: 0;
    transition: .2s ease;
}

.settings-card:hover {
    border-color: #365477;
}

.settings-card.full-width {
    grid-column: 1 / -1;
}

.settings-card h3 {
    color: #ffffff;
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 8px;
}

.settings-description {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 18px;
}

/* SETTINGS ROW */

.settings-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 16px 0;
    border-bottom: 1px solid #243653;
}

.settings-row:last-child {
    border-bottom: none;
}

.settings-row h4 {
    color: #e2e8f0;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 5px;
}

.settings-row p {
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.5;
    margin: 0;
}

.settings-row-content {
    flex: 1;
    min-width: 0;
}

/* INPUTS */

.settings-input,
.settings-select {
    width: 100%;
    max-width: 220px;
    padding: 10px 12px;
    background: #0b1529;
    border: 1px solid #2a3b58;
    border-radius: 9px;
    color: #ffffff;
    outline: none;
}

.settings-input:focus,
.settings-select:focus {
    border-color: #22d3ee;
    box-shadow: 0 0 0 3px rgba(34,211,238,.10);
}

/* BUTTONS */

.settings-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 17px;
    border: 1px solid transparent;
    border-radius: 9px;
    background: linear-gradient(135deg,#2563eb,#0891b2);
    color: #ffffff;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;
    text-decoration: none;
    transition: .2s ease;
    white-space: nowrap;
}

.settings-btn:hover {
    opacity: .92;
    transform: translateY(-1px);
    color: #ffffff;
}

.settings-btn:focus-visible {
    outline: 2px solid #22d3ee;
    outline-offset: 3px;
}

.settings-btn.secondary {
    background: #243653;
    border-color: #3b5274;
    color: #e2e8f0;
}

.settings-btn.secondary:hover {
    background: #304766;
}

.settings-note {
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.7;
    margin-top: 15px;
}

.settings-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    border-radius: 20px;
    background: rgba(6,182,212,.12);
    color: #22d3ee;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* TOGGLE */

.settings-toggle,
.theme-switch {
    position: relative;
    width: 46px;
    height: 24px;
    flex-shrink: 0;
}

.settings-toggle input,
.theme-switch input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}

.settings-toggle-slider,
.theme-slider {
    position: absolute;
    inset: 0;
    border-radius: 30px;
    background: #334155;
    border: 1px solid #475569;
    cursor: pointer;
    transition: .3s;
}

.settings-toggle-slider::before {
    content: "";
    position: absolute;
    width: 18px;
    height: 18px;
    left: 2px;
    top: 2px;
    border-radius: 50%;
    background: #ffffff;
    transition: .3s;
}

.settings-toggle input:checked + .settings-toggle-slider {
    background: #0891b2;
    border-color: #06b6d4;
}

.settings-toggle input:checked + .settings-toggle-slider::before {
    transform: translateX(22px);
}

.settings-toggle input:focus-visible + .settings-toggle-slider,
.theme-switch input:focus-visible + .theme-slider {
    outline: 2px solid #22d3ee;
    outline-offset: 3px;
}

/* THEME SWITCH */

.theme-switch {
    width: 48px;
    height: 25px;
}

.theme-slider {
    background: linear-gradient(135deg,#101d36,#263d63);
    border-color: #42618b;
}

.theme-slider::before {
    content: "🌙";
    position: absolute;
    width: 19px;
    height: 19px;
    left: 2px;
    top: 2px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    border-radius: 50%;
    background: #dcecff;
    transition: .3s;
}

.theme-switch input:checked + .theme-slider {
    background: linear-gradient(135deg,#f5a623,#ffda72);
    border-color: #f8c65a;
}

.theme-switch input:checked + .theme-slider::before {
    content: "☀️";
    transform: translateX(23px);
    background: #fff6b0;
}

/* ACCOUNT DETAILS */

.account-info-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 15px;
    margin-top: 15px;
}

.account-info-item {
    padding: 15px;
    background: #0b1529;
    border: 1px solid #243653;
    border-radius: 11px;
    min-width: 0;
}

.account-info-item span {
    display: block;
    color: #94a3b8;
    font-size: 11px;
    margin-bottom: 7px;
}

.account-info-item strong {
    display: block;
    color: #e2e8f0;
    font-size: 13px;
    overflow-wrap: anywhere;
}

/* HELP LINKS */

.help-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 0;
    border-bottom: 1px solid #243653;
    color: #e2e8f0;
    text-decoration: none;
    font-size: 13px;
    transition: color .2s;
}

.help-link:last-child {
    border-bottom: none;
}

.help-link:hover {
    color: #22d3ee;
}

.help-link span:last-child {
    color: #94a3b8;
}

/* =====================================
   PASSWORD MODAL
===================================== */

.password-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(2,6,23,.78);
    backdrop-filter: blur(7px);
    -webkit-backdrop-filter: blur(7px);
    align-items: center;
    justify-content: center;
    padding: 18px;
}

.password-modal.active {
    display: flex;
    animation: modalFadeIn .22s ease;
}

@keyframes modalFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.password-modal-content {
    width: 100%;
    max-width: 540px;
    max-height: calc(100vh - 36px);
    overflow-y: auto;
    background: #111d35;
    border: 1px solid #2b4265;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 24px 70px rgba(0,0,0,.48);
    animation: modalSlideIn .25s ease;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(12px) scale(.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.password-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 17px;
}

.password-modal-title {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.password-modal-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 12px;
    background: rgba(37,99,235,.16);
    border: 1px solid rgba(59,130,246,.25);
    font-size: 21px;
}

.password-modal-header h3 {
    color: #ffffff;
    font-size: 21px;
    font-weight: 750;
    margin: 0;
}

.password-modal-close {
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: transparent;
    border: 1px solid transparent;
    border-radius: 10px;
    color: #94a3b8;
    font-size: 27px;
    line-height: 1;
    cursor: pointer;
    transition: .2s;
}

.password-modal-close:hover {
    color: #ffffff;
    background: rgba(148,163,184,.12);
    border-color: #334155;
}

.password-modal-description {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 25px;
}

.password-field {
    margin-bottom: 22px;
}

.password-field label {
    display: block;
    color: #dbeafe;
    font-size: 13px;
    font-weight: 650;
    margin-bottom: 9px;
}

.password-input-wrapper {
    display: flex;
    align-items: center;
    width: 100%;
    min-height: 56px;
    background: #0b1529;
    border: 1px solid #304565;
    border-radius: 12px;
    overflow: hidden;
    transition: .2s;
}

.password-input-wrapper:focus-within {
    border-color: #2196f3;
    box-shadow: 0 0 0 4px rgba(33,150,243,.12);
}

.password-input-wrapper input {
    flex: 1;
    width: 100%;
    min-width: 0;
    min-height: 54px;
    padding: 14px 16px;
    background: transparent;
    border: none;
    outline: none;
    color: #f8fafc;
    font-size: 14px;
    box-shadow: none;
}

.password-input-wrapper input::placeholder {
    color: #71839e;
    opacity: 1;
}

.password-input-wrapper .password-toggle {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-right: 5px;
    padding: 0;
    background: transparent;
    border: none;
    border-radius: 9px;
    color: #8da4c2;
    cursor: pointer;
    transition: .2s;
}

.password-input-wrapper .password-toggle:hover {
    color: #38bdf8;
    background: rgba(56,189,248,.12);
}

.password-input-wrapper .password-toggle svg {
    width: 21px;
    height: 21px;
    display: block;
}

/* PASSWORD STRENGTH */

.password-strength {
    height: 7px;
    width: 100%;
    background: #263750;
    border-radius: 20px;
    margin-top: 12px;
    overflow: hidden;
}

.password-strength-bar {
    height: 100%;
    width: 0;
    background: #ef4444;
    border-radius: inherit;
    transition: width .3s ease, background .3s ease;
}

.password-strength-text {
    color: #94a3b8;
    font-size: 11px;
    margin-top: 7px;
}

.password-modal-actions {
    display: flex;
    gap: 12px;
    margin-top: 28px;
}

.password-modal-actions button {
    flex: 1;
    min-height: 49px;
    font-size: 14px;
}

.password-modal-actions .settings-btn.secondary {
    background: #263a59;
    border-color: #3c5579;
    color: #e2e8f0;
}

.password-modal-actions .settings-btn:not(.secondary) {
    background: linear-gradient(110deg,#2563eb,#0891b2);
}

/* PASSWORD MESSAGE */

.password-message {
    padding: 13px 15px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
    line-height: 1.5;
}

.password-message.success {
    background: rgba(34,197,94,.12);
    color: #4ade80;
    border: 1px solid rgba(34,197,94,.3);
}

.password-message.error {
    background: rgba(239,68,68,.12);
    color: #fca5a5;
    border: 1px solid rgba(239,68,68,.3);
}

/* =====================================
   LIGHT THEME
===================================== */

html.light-theme body .settings-card {
    background: #ffffff;
    border-color: #dbe3ef;
}

html.light-theme body .settings-card:hover {
    border-color: #b7c8dc;
}

html.light-theme body .settings-card h3 {
    color: #172033;
}

html.light-theme body .settings-row {
    border-color: #e2e8f0;
}

html.light-theme body .settings-row h4 {
    color: #1e293b;
}

html.light-theme body .settings-description,
html.light-theme body .settings-row p,
html.light-theme body .settings-note {
    color: #64748b;
}

html.light-theme body .account-info-item {
    background: #f8fafc;
    border-color: #e2e8f0;
}

html.light-theme body .account-info-item strong {
    color: #1e293b;
}

html.light-theme body .settings-input,
html.light-theme body .settings-select {
    background: #ffffff;
    border-color: #cbd5e1;
    color: #1e293b;
}

html.light-theme body .help-link {
    color: #1e293b;
    border-color: #e2e8f0;
}

html.light-theme body .help-link:hover {
    color: #0891b2;
}

html.light-theme body .settings-btn.secondary {
    background: #e2e8f0;
    color: #1e293b;
    border-color: #cbd5e1;
}

html.light-theme body .password-modal-content {
    background: #ffffff;
    border-color: #dbe3ef;
}

html.light-theme body .password-modal-header h3 {
    color: #172033;
}

html.light-theme body .password-modal-description {
    color: #64748b;
}

html.light-theme body .password-field label {
    color: #334155;
}

html.light-theme body .password-input-wrapper {
    background: #f8fafc;
    border-color: #cbd5e1;
}

html.light-theme body .password-input-wrapper input {
    color: #1e293b;
}

html.light-theme body .password-input-wrapper input::placeholder {
    color: #94a3b8;
}

html.light-theme body .password-input-wrapper .password-toggle {
    color: #64748b;
}

html.light-theme body .password-input-wrapper .password-toggle:hover {
    color: #2563eb;
    background: rgba(37,99,235,.08);
}

html.light-theme body .password-modal-close:hover {
    color: #1e293b;
    background: #f1f5f9;
    border-color: #e2e8f0;
}

html.light-theme body .password-strength {
    background: #e2e8f0;
}

html.light-theme body .password-modal-actions .settings-btn.secondary {
    background: #e2e8f0;
    color: #1e293b;
    border-color: #cbd5e1;
}

/* FONT SIZE */

html.font-small body {
    font-size: 13px;
}

html.font-medium body {
    font-size: 15px;
}

html.font-large body {
    font-size: 17px;
}

/* COMPACT LAYOUT */

html.compact-layout body .settings-card {
    padding: 17px;
}

html.compact-layout body .settings-row {
    padding: 10px 0;
}

/* RESPONSIVE */

@media (max-width: 900px) {

    .settings-container {
        grid-template-columns: 1fr;
    }

    .settings-card.full-width {
        grid-column: auto;
    }
}

@media (max-width: 600px) {

    .settings-card {
        padding: 17px;
    }

    .settings-row {
        gap: 10px;
    }

    .settings-input,
    .settings-select {
        max-width: 150px;
    }

    .account-info-grid {
        grid-template-columns: 1fr;
    }

    .settings-btn {
        padding: 9px 12px;
        font-size: 12px;
    }

    .password-modal-content {
        padding: 23px 19px;
        border-radius: 16px;
    }

    .password-modal-header h3 {
        font-size: 18px;
    }

    .password-modal-description {
        font-size: 12px;
    }

    .password-input-wrapper,
    .password-input-wrapper input {
        min-height: 51px;
    }

    .password-modal-actions {
        gap: 9px;
    }

    .password-modal-actions button {
        padding: 10px 8px;
        font-size: 12px;
    }
}

@media (max-width: 380px) {

    .password-modal {
        padding: 10px;
    }

    .password-modal-content {
        padding: 19px 15px;
    }

    .password-modal-actions {
        flex-direction: column;
    }

    .password-modal-actions button {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="dashboard-container">

<!-- =====================================
     SIDEBAR
===================================== -->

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

            <span class="sidebar-icon">
                <i class="bi bi-grid-1x2-fill"></i>
            </span>

            Dashboard

        </a>

        <?php if ($showStreetLights): ?>

        <a href="street_lights.php"
           class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-lightbulb-fill"></i>
            </span>

            Street Lights

        </a>

        <?php endif; ?>

        <a href="weather.php"
           class="menu-item <?= $currentPage === 'weather.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-cloud-sun-fill"></i>
            </span>

            Weather Monitoring

        </a>

        <a href="parking.php"
           class="menu-item <?= $currentPage === 'parking.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-p-square-fill"></i>
            </span>

            Parking Status

        </a>

        <p class="menu-title">PANCHAYAT SERVICES</p>

        <a href="complaints.php"
           class="menu-item <?= $currentPage === 'complaints.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-clipboard-check-fill"></i>
            </span>

            Complaints

        </a>

        <a href="notices.php"
           class="menu-item <?= $currentPage === 'notices.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-megaphone-fill"></i>
            </span>

            Notices

        </a>

        <a href="emergency.php"
           class="menu-item <?= $currentPage === 'emergency.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-exclamation-triangle-fill"></i>
            </span>

            Emergency Info

        </a>

        <p class="menu-title">SYSTEM</p>

        <a href="settings.php"
           class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-gear-fill"></i>
            </span>

            Settings

        </a>

    </div>

    <!-- BOTTOM ACCOUNT MENU -->

    <div class="sidebar-account">

        <a href="profile.php"
           class="menu-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">

            <span class="sidebar-icon">
                <i class="bi bi-person-circle"></i>
            </span>

            My Profile

        </a>

        <a href="logout.php" class="menu-item logout">

            <span class="sidebar-icon">
                <i class="bi bi-box-arrow-right"></i>
            </span>

            Logout

        </a>

    </div>

    <div class="sidebar-footer">
        <span class="online-dot"></span>
        System Online
    </div>

</aside>

<!-- =====================================
     MAIN CONTENT
===================================== -->

<main class="main-content">

    <!-- HEADER -->

    <header class="top-header">

        <button class="menu-toggle"
                id="menuToggle"
                type="button"
                aria-label="Toggle sidebar">

            <i class="bi bi-list"></i>

        </button>

        <div>
            <h1>Settings</h1>
            <p>Manage your account preferences and security</p>
        </div>

        <div class="header-profile">

            <div class="notification">
                <i class="bi bi-bell-fill"></i>
            </div>

            <div class="profile-avatar">
                <?= e(strtoupper(substr($userName, 0, 1))) ?>
            </div>

            <div class="profile-info">
                <strong><?= e($userName) ?></strong>
                <span><?= e($accountType) ?></span>
            </div>

        </div>

    </header>

    <!-- SETTINGS SECTION -->

    <section class="settings-section">

        <div class="page-intro">

            <h1>Account Settings</h1>

            <p>
                Customize your Smart Village account and application preferences.
            </p>

        </div>

        <?php if ($passwordMessage !== ""): ?>

        <div class="password-message <?= e($passwordMessageType) ?>"
             role="alert">

            <?= e($passwordMessage) ?>

        </div>

        <?php endif; ?>

        <div class="settings-container">

            <!-- ACCOUNT SETTINGS -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-person-circle"></i>
                    Account Settings
                </h3>

                <p class="settings-description">
                    View your account details and manage your profile.
                </p>

                <div class="account-info-grid">

                    <div class="account-info-item">
                        <span>Account Name</span>
                        <strong><?= e($userName) ?></strong>
                    </div>

                    <div class="account-info-item">
                        <span>Account Type</span>
                        <strong><?= e($accountType) ?></strong>
                    </div>

                    <div class="account-info-item">
                        <span>User ID</span>
                        <strong><?= e($userCode) ?></strong>
                    </div>

                    <div class="account-info-item">
                        <span>Email Address</span>
                        <strong><?= e($userEmail ?: "Not Available") ?></strong>
                    </div>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Profile Information</h4>

                        <p><?= e($roleDescription) ?>.</p>

                    </div>

                    <a href="profile.php" class="settings-btn">

                        <i class="bi bi-person-lines-fill"></i>
                        View Profile

                    </a>

                </div>

            </div>

            <!-- APPEARANCE SETTINGS -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-palette-fill"></i>
                    Appearance Settings
                </h3>

                <p class="settings-description">
                    Customize the appearance of your Smart Village dashboard.
                </p>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Day / Night Mode</h4>

                        <p>Switch between Light and Dark themes.</p>

                    </div>

                    <label class="theme-switch">

                        <input type="checkbox" id="themeToggle">

                        <span class="theme-slider"></span>

                    </label>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Font Size</h4>

                        <p>Adjust the application text size.</p>

                    </div>

                    <select class="settings-select" id="fontSizeSelect">

                        <option value="small">Small</option>
                        <option value="medium" selected>Medium</option>
                        <option value="large">Large</option>

                    </select>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Compact Layout</h4>

                        <p>Reduce spacing between settings sections.</p>

                    </div>

                    <label class="settings-toggle">

                        <input type="checkbox" id="compactLayoutToggle">

                        <span class="settings-toggle-slider"></span>

                    </label>

                </div>

            </div>

            <!-- NOTIFICATION SETTINGS -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-bell-fill"></i>
                    Notification Preferences
                </h3>

                <p class="settings-description">
                    Choose which application updates you want to receive.
                </p>

                <?php

                $notificationOptions = [

                    "notices" => [
                        "Village Notices",
                        "Updates about new Panchayat announcements."
                    ],

                    "complaints" => [
                        "Complaint Updates",
                        "Updates about your submitted complaints."
                    ],

                    "emergency" => [
                        "Emergency Alerts",
                        "Important emergency and safety information."
                    ],

                    "events" => [
                        "Upcoming Events",
                        "Updates about upcoming village events."
                    ],

                    "highlights" => [
                        "Village Highlights",
                        "Updates about important village activities."
                    ]

                ];

                ?>

                <?php foreach ($notificationOptions as $key => $option): ?>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4><?= e($option[0]) ?></h4>

                        <p><?= e($option[1]) ?></p>

                    </div>

                    <label class="settings-toggle">

                        <input type="checkbox"
                               class="notification-setting"
                               data-setting="<?= e($key) ?>"
                               checked>

                        <span class="settings-toggle-slider"></span>

                    </label>

                </div>

                <?php endforeach; ?>

                <p class="settings-note">
                    Preferences are saved in this browser. Actual push or email
                    notifications require notification system integration.
                </p>

            </div>

            <!-- SECURITY SETTINGS -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-shield-lock-fill"></i>
                    Security Settings
                </h3>

                <p class="settings-description">
                    Keep your Smart Village account secure.
                </p>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Change Password</h4>

                        <p>Set a new password for your account.</p>

                    </div>

                    <button type="button"
                            class="settings-btn"
                            id="changePasswordBtn">

                        <i class="bi bi-key-fill"></i>
                        Change Password

                    </button>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Account Protection</h4>

                        <p>Use a strong and unique password.</p>

                    </div>

                    <span class="settings-status">

                        <i class="bi bi-check-circle-fill"></i>
                        Account Active

                    </span>

                </div>

                <p class="settings-note">
                    Password changes are processed through the authenticated
                    account session and protected form request.
                </p>

            </div>

            <!-- PRIVACY SETTINGS -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-shield-check"></i>
                    Privacy Settings
                </h3>

                <p class="settings-description">
                    Manage basic privacy preferences for this browser.
                </p>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Remember Display Preferences</h4>

                        <p>Save your theme and display settings in this browser.</p>

                    </div>

                    <label class="settings-toggle">

                        <input type="checkbox"
                               id="rememberPreferences"
                               checked>

                        <span class="settings-toggle-slider"></span>

                    </label>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Clear Saved Preferences</h4>

                        <p>Reset locally saved appearance and notification settings.</p>

                    </div>

                    <button type="button"
                            class="settings-btn secondary"
                            id="resetPreferencesBtn">

                        <i class="bi bi-arrow-counterclockwise"></i>
                        Reset

                    </button>

                </div>

                <p class="settings-note">
                    These options manage browser preferences only. They do not
                    change your account information stored in the database.
                </p>

            </div>

            <!-- HELP & SUPPORT -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-question-circle-fill"></i>
                    Help & Support
                </h3>

                <p class="settings-description">
                    Find help and information about using the application.
                </p>

                <a href="profile.php" class="help-link">

                    <span>
                        <i class="bi bi-person-fill"></i>
                        Profile Help
                    </span>

                    <span>View Profile →</span>

                </a>

                <a href="dashboard.php" class="help-link">

                    <span>
                        <i class="bi bi-house-fill"></i>
                        Dashboard
                    </span>

                    <span>Open Dashboard →</span>

                </a>

                <a href="notices.php" class="help-link">

                    <span>
                        <i class="bi bi-megaphone-fill"></i>
                        Panchayat Notices
                    </span>

                    <span>View Notices →</span>

                </a>

                <a href="complaints.php" class="help-link">

                    <span>
                        <i class="bi bi-chat-square-text-fill"></i>
                        Complaint Support
                    </span>

                    <span>Open Complaints →</span>

                </a>

                <p class="settings-note">
                    For technical support, contact the Smart Village system developer.
                </p>

            </div>

            <!-- ABOUT SMART VILLAGE -->

            <div class="settings-card">

                <h3>
                    <i class="bi bi-info-circle-fill"></i>
                    About Smart Village
                </h3>

                <p class="settings-description">
                    Learn about the Smart Village – IoT Based Digital Panchayat project.
                </p>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Project Overview</h4>

                        <p>
                            An IoT and web-based digital platform designed to improve
                            village monitoring and Panchayat services.
                        </p>

                    </div>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Core Features</h4>

                        <p>
                            Smart Street Lights, Weather Monitoring, Parking Status,
                            Complaints, Notices and Emergency Information.
                        </p>

                    </div>

                </div>

                <div class="settings-row">

                    <div class="settings-row-content">

                        <h4>Project Category</h4>

                        <p>Internet of Things (IoT) and Web Application</p>

                    </div>

                </div>

            </div>

            <!-- SYSTEM INFORMATION -->

            <div class="settings-card full-width">

                <h3>
                    <i class="bi bi-cpu-fill"></i>
                    System Information
                </h3>

                <p class="settings-description">
                    Application and system details.
                </p>

                <div class="account-info-grid">

                    <div class="account-info-item">

                        <span>Project Name</span>

                        <strong>
                            Smart Village – IoT Based Digital Panchayat
                        </strong>

                    </div>

                    <div class="account-info-item">

                        <span>Application Version</span>

                        <strong>Version 1.0</strong>

                    </div>

                    <div class="account-info-item">

                        <span>Application Type</span>

                        <strong>Web-Based IoT Application</strong>

                    </div>

                    <div class="account-info-item">

                        <span>System Status</span>

                        <strong style="color:#22c55e;">

                            <i class="bi bi-circle-fill"></i>
                            Online

                        </strong>

                    </div>

                </div>

                <p class="settings-note">
                    © 2026 Smart Village – IoT Based Digital Panchayat.
                    All Rights Reserved.
                </p>

            </div>

        </div>

    </section>

    <!-- FOOTER -->

    <footer class="dashboard-footer">

        © 2026 Smart Village – IoT Based Digital Panchayat.
        All Rights Reserved.

    </footer>

</main>

</div>

<!-- =====================================
     CHANGE PASSWORD MODAL
===================================== -->

<div class="password-modal"
     id="passwordModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="passwordModalTitle">

    <div class="password-modal-content">

        <div class="password-modal-header">

            <div class="password-modal-title">

                <div class="password-modal-icon">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>

                <h3 id="passwordModalTitle">Change Password</h3>

            </div>

            <button type="button"
                    class="password-modal-close"
                    id="closePasswordModal"
                    aria-label="Close password dialog">

                ×

            </button>

        </div>

        <p class="password-modal-description">
            Enter your new password and confirm it to update your account password.
        </p>

        <form method="POST"
              action="settings.php"
              id="changePasswordForm">

            <input type="hidden"
                   name="action"
                   value="change_password">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["csrf_token"]) ?>">

            <div class="password-field">

                <label for="newPassword">New Password</label>

                <div class="password-input-wrapper">

                    <input type="password"
                           name="new_password"
                           id="newPassword"
                           placeholder="Enter new password"
                           autocomplete="new-password"
                           minlength="8"
                           required>

                </div>

                <div class="password-strength">

                    <div class="password-strength-bar"
                         id="passwordStrengthBar"></div>

                </div>

                <p class="password-strength-text"
                   id="passwordStrengthText">

                    Password strength

                </p>

            </div>

            <div class="password-field">

                <label for="confirmPassword">Confirm Password</label>

                <div class="password-input-wrapper">

                    <input type="password"
                           name="confirm_password"
                           id="confirmPassword"
                           placeholder="Confirm your new password"
                           autocomplete="new-password"
                           minlength="8"
                           required>

                </div>

            </div>

            <div class="password-modal-actions">

                <button type="button"
                        class="settings-btn secondary"
                        id="cancelPasswordModal">

                    Cancel

                </button>

                <button type="submit" class="settings-btn">

                    <i class="bi bi-check-circle-fill"></i>
                    Update Password

                </button>

            </div>

        </form>

    </div>

</div>

<!-- BOOTSTRAP JS -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<!-- GLOBAL JAVASCRIPT -->

<script src="assets/js/script.js"></script>

<!-- SETTINGS JAVASCRIPT -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    const root = document.documentElement;

    /* FONT SIZE */

    const fontSizeSelect = document.getElementById("fontSizeSelect");

    if (fontSizeSelect) {

        function loadFontSize() {

            let savedSize = "medium";

            try {
                savedSize = localStorage.getItem("svFontSize") || "medium";
            } catch (error) {}

            if (!["small", "medium", "large"].includes(savedSize)) {
                savedSize = "medium";
            }

            root.classList.remove(
                "font-small",
                "font-medium",
                "font-large"
            );

            root.classList.add("font-" + savedSize);

            fontSizeSelect.value = savedSize;
        }

        loadFontSize();

        fontSizeSelect.addEventListener("change", function () {

            const selectedSize = this.value;

            if (!["small", "medium", "large"].includes(selectedSize)) {
                return;
            }

            root.classList.remove(
                "font-small",
                "font-medium",
                "font-large"
            );

            root.classList.add("font-" + selectedSize);

            try {
                localStorage.setItem("svFontSize", selectedSize);
            } catch (error) {}

        });

    }

    /* COMPACT LAYOUT */

    const compactToggle =
        document.getElementById("compactLayoutToggle");

    if (compactToggle) {

        let compactEnabled = false;

        try {
            compactEnabled =
                localStorage.getItem("svCompactLayout") === "true";
        } catch (error) {}

        compactToggle.checked = compactEnabled;

        root.classList.toggle("compact-layout", compactEnabled);

        compactToggle.addEventListener("change", function () {

            root.classList.toggle("compact-layout", this.checked);

            try {
                localStorage.setItem(
                    "svCompactLayout",
                    this.checked ? "true" : "false"
                );
            } catch (error) {}

        });

    }

    /* NOTIFICATIONS */

    const notificationToggles =
        document.querySelectorAll(".notification-setting");

    notificationToggles.forEach(function (toggle) {

        const key = "svNotification_" + toggle.dataset.setting;

        try {

            const savedValue = localStorage.getItem(key);

            if (savedValue !== null) {
                toggle.checked = savedValue === "true";
            }

        } catch (error) {}

        toggle.addEventListener("change", function () {

            try {

                localStorage.setItem(
                    key,
                    this.checked ? "true" : "false"
                );

            } catch (error) {}

        });

    });

    /* REMEMBER PREFERENCES */

    const rememberPreferences =
        document.getElementById("rememberPreferences");

    if (rememberPreferences) {

        try {

            rememberPreferences.checked =
                localStorage.getItem("svRememberPreferences") !== "false";

        } catch (error) {}

        rememberPreferences.addEventListener("change", function () {

            try {

                localStorage.setItem(
                    "svRememberPreferences",
                    this.checked ? "true" : "false"
                );

            } catch (error) {}

        });

    }

    /* RESET PREFERENCES */

    const resetButton =
        document.getElementById("resetPreferencesBtn");

    if (resetButton) {

        resetButton.addEventListener("click", function () {

            const confirmReset = confirm(
                "Are you sure you want to reset your saved settings?"
            );

            if (!confirmReset) {
                return;
            }

            const keysToRemove = [

                "smartVillageTheme",
                "svFontSize",
                "svCompactLayout",
                "svRememberPreferences",

                "svNotification_notices",
                "svNotification_complaints",
                "svNotification_emergency",
                "svNotification_events",
                "svNotification_highlights"

            ];

            try {

                keysToRemove.forEach(function (key) {
                    localStorage.removeItem(key);
                });

            } catch (error) {}

            location.reload();

        });

    }

    /* PASSWORD MODAL */

    const changePasswordBtn =
        document.getElementById("changePasswordBtn");

    const passwordModal =
        document.getElementById("passwordModal");

    const closePasswordModal =
        document.getElementById("closePasswordModal");

    const cancelPasswordModal =
        document.getElementById("cancelPasswordModal");

    const newPasswordInput =
        document.getElementById("newPassword");

    const confirmPasswordInput =
        document.getElementById("confirmPassword");

    const changePasswordForm =
        document.getElementById("changePasswordForm");

    function openPasswordModal() {

        if (!passwordModal) {
            return;
        }

        passwordModal.classList.add("active");

        document.body.style.overflow = "hidden";

        window.setTimeout(function () {

            if (newPasswordInput) {
                newPasswordInput.focus();
            }

        }, 100);

    }

    function closePasswordPopup() {

        if (!passwordModal) {
            return;
        }

        passwordModal.classList.remove("active");

        document.body.style.overflow = "";

    }

    if (changePasswordBtn) {
        changePasswordBtn.addEventListener(
            "click",
            openPasswordModal
        );
    }

    if (closePasswordModal) {
        closePasswordModal.addEventListener(
            "click",
            closePasswordPopup
        );
    }

    if (cancelPasswordModal) {
        cancelPasswordModal.addEventListener(
            "click",
            closePasswordPopup
        );
    }

    if (passwordModal) {

        passwordModal.addEventListener("click", function (event) {

            if (event.target === passwordModal) {
                closePasswordPopup();
            }

        });

    }

    document.addEventListener("keydown", function (event) {

        if (
            event.key === "Escape" &&
            passwordModal &&
            passwordModal.classList.contains("active")
        ) {
            closePasswordPopup();
        }

    });

    /* PASSWORD STRENGTH */

    const strengthBar =
        document.getElementById("passwordStrengthBar");

    const strengthText =
        document.getElementById("passwordStrengthText");

    if (newPasswordInput && strengthBar && strengthText) {

        newPasswordInput.addEventListener("input", function () {

            const password = this.value;

            let score = 0;

            if (password.length >= 8) score++;
            if (/[a-z]/.test(password)) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[^a-zA-Z0-9]/.test(password)) score++;

            const levels = [

                {
                    width: "0%",
                    color: "#334155",
                    text: "Password strength"
                },

                {
                    width: "20%",
                    color: "#ef4444",
                    text: "Very Weak"
                },

                {
                    width: "40%",
                    color: "#f97316",
                    text: "Weak"
                },

                {
                    width: "60%",
                    color: "#eab308",
                    text: "Medium"
                },

                {
                    width: "80%",
                    color: "#22c55e",
                    text: "Strong"
                },

                {
                    width: "100%",
                    color: "#16a34a",
                    text: "Very Strong"
                }

            ];

            strengthBar.style.width = levels[score].width;

            strengthBar.style.background = levels[score].color;

            strengthText.textContent = levels[score].text;

        });

    }

    /* PASSWORD VALIDATION */

    if (
        changePasswordForm &&
        newPasswordInput &&
        confirmPasswordInput
    ) {

        changePasswordForm.addEventListener("submit", function (event) {

            const newPassword = newPasswordInput.value;

            const confirmPassword = confirmPasswordInput.value;

            if (newPassword.length < 8) {

                event.preventDefault();

                alert("Password must contain at least 8 characters.");

                newPasswordInput.focus();

                return;
            }

            if (newPassword !== confirmPassword) {

                event.preventDefault();

                alert("New password and confirm password do not match.");

                confirmPasswordInput.focus();

            }

        });

    }

});

</script>

</body>
</html>