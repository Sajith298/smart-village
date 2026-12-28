<?php

session_start();

require_once "db.php";

// ========================================
// AUTHENTICATION
// ========================================

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$userId = (int) $_SESSION["user_id"];

$userRoleSession = strtolower(trim($_SESSION["user_role"] ?? "user"));

$isDeveloper = ($userRoleSession === "developer");

// ========================================
// STREET LIGHT ACCESS
// ========================================

$showStreetLights = $isDeveloper;

if (!$showStreetLights) {

    $permissionStmt = $conn->prepare("
        SELECT id
        FROM street_light_permissions
        WHERE user_id = ?
        AND permission_status = 'granted'
        LIMIT 1
    ");

    if ($permissionStmt) {

        $permissionStmt->bind_param("i", $userId);
        $permissionStmt->execute();

        $permissionResult = $permissionStmt->get_result();

        if ($permissionResult && $permissionResult->num_rows > 0) {
            $showStreetLights = true;
        }

        $permissionStmt->close();
    }
}

// ========================================
// GET USER DETAILS
// ========================================

$stmt = $conn->prepare("
    SELECT
        u.name,
        u.email,
        u.role,
        u.status,
        u.user_code,
        p.phone,
        p.village_name
    FROM users u
    LEFT JOIN user_profiles p
        ON u.id = p.user_id
    WHERE u.id = ?
    LIMIT 1
");

if (!$stmt) {
    die("Unable to load profile information.");
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$stmt->bind_result(
    $userName,
    $userEmail,
    $userRole,
    $userStatus,
    $userCode,
    $userPhone,
    $villageName
);

if (!$stmt->fetch()) {

    $stmt->close();

    session_destroy();

    header("Location: login.php");
    exit();
}

$stmt->close();

// ========================================
// USER INFORMATION
// ========================================

$userRole = strtolower(trim($userRole ?? "user"));

$initial = strtoupper(substr(trim($userName), 0, 1));

if ($initial === "") {
    $initial = "U";
}

$currentPage = basename($_SERVER["PHP_SELF"]);

// HTML escape function
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | Smart Village</title>

    <!-- LOAD SAVED THEME BEFORE CSS -->

    <script>
    (function () {
        try {
            if (localStorage.getItem("smartVillageTheme") === "light") {
                document.documentElement.classList.add("light-theme");
            }
        } catch (error) {}
    })();
    </script>

    <!-- GOOGLE FONT -->

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- BOOTSTRAP -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- MAIN CSS -->

    <link rel="stylesheet" href="assets/css/dashboard.css">

    <style>

        /* ========================================
           PROFILE SECTION
        ======================================== */

        .profile-section {
            margin-top: 30px;
        }

        .profile-card {
            background: #111d35;
            border: 1px solid #243653;
            border-radius: 16px;
            padding: 30px;
            margin-top: 25px;
        }

        /* PROFILE HEADER */

        .profile-top {
            display: flex;
            align-items: center;
            gap: 20px;

            padding-bottom: 25px;
            border-bottom: 1px solid #243653;

            margin-bottom: 25px;
        }

        .profile-large-avatar {
            width: 85px;
            height: 85px;

            border-radius: 50%;

            background: linear-gradient(135deg, #2563eb, #06b6d4);

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 30px;
            font-weight: bold;
            color: white;

            flex-shrink: 0;
        }

        .profile-top h2 {
            color: #ffffff;
            margin-bottom: 7px;
            font-size: 22px;
        }

        .profile-top p {
            color: #94a3b8;
            font-size: 13px;
            margin-bottom: 0;
        }

        /* PROFILE DETAILS */

        .profile-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
        }

        .profile-field {
            display: flex;
            flex-direction: column;
            gap: 9px;
            min-width: 0;
        }

        .profile-field label {
            color: #cbd5e1;
            font-size: 13px;
            font-weight: 500;
        }

        .profile-field input {
            width: 100%;
            box-sizing: border-box;

            padding: 13px 15px;

            background: #0b1529;
            border: 1px solid #2a3b58;
            border-radius: 9px;

            color: #ffffff;
            font-size: 14px;

            outline: none;
        }

        .profile-field input:disabled {
            opacity: 0.85;
            cursor: not-allowed;
            color: #cbd5e1;
        }

        /* PROFILE ACTIONS */

        .profile-actions {
            margin-top: 28px;

            display: flex;
            justify-content: flex-end;
        }

        .profile-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;

            padding: 12px 24px;

            border: none;
            border-radius: 9px;

            background: linear-gradient(135deg, #2563eb, #0891b2);

            color: white;
            font-size: 14px;
            font-weight: 600;

            text-decoration: none;
            cursor: pointer;

            transition: 0.3s;
        }

        .profile-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            color: #ffffff;
        }

        /* PROFILE NOTE */

        .profile-note {
            margin-top: 22px;
            margin-bottom: 0;

            color: #94a3b8;
            font-size: 12px;
            line-height: 1.6;
        }

        /* PAGE INTRO */

        .page-intro {
            margin-bottom: 20px;
        }

        .page-intro h1 {
            font-size: 21px;
            font-weight: 700;
        }

        .page-intro p {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 8px;
        }

        /* ========================================
           SIDEBAR ICONS
        ======================================== */

        .sidebar-icon {
            width: 34px;
            height: 34px;
            min-width: 34px;

            display: inline-flex;
            align-items: center;
            justify-content: center;

            border-radius: 10px;
            font-size: 16px;
        }

        .icon-dashboard {
            background: #168bff20;
            color: #38a5ff;
        }

        .icon-streetlights {
            background: #fbbf2420;
            color: #fbbf24;
        }

        .icon-weather {
            background: #36d9e820;
            color: #36d9e8;
        }

        .icon-parking {
            background: #a78bfa20;
            color: #a78bfa;
        }

        .icon-complaints {
            background: #fb923c20;
            color: #fb923c;
        }

        .icon-notices {
            background: #f472b620;
            color: #f472b6;
        }

        .icon-emergency {
            background: #ef444420;
            color: #f87171;
        }

        .icon-settings {
            background: #94a3b820;
            color: #94a3b8;
        }

        .icon-profile {
            background: #22c55e20;
            color: #4ade80;
        }

        .icon-logout {
            background: #ef444420;
            color: #f87171;
        }

        /* ========================================
           LIGHT THEME PROFILE
        ======================================== */

        html.light-theme body .profile-card {
            background: #ffffff !important;
            border: 1px solid #e2e8f0;
            color: #1e293b;
        }

        html.light-theme body .profile-top {
            border-bottom-color: #e2e8f0;
        }

        html.light-theme body .profile-top h2 {
            color: #0f172a;
        }

        html.light-theme body .profile-top p {
            color: #64748b;
        }

        html.light-theme body .profile-field label {
            color: #334155;
        }

        html.light-theme body .profile-field input {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #1e293b;
        }

        html.light-theme body .profile-field input:disabled {
            background: #f1f5f9;
            color: #475569;
        }

        html.light-theme body .profile-note {
            color: #64748b;
        }

        html.light-theme body .page-intro h1 {
            color: #0f172a;
        }

        html.light-theme body .page-intro p {
            color: #64748b;
        }

        /* ========================================
           RESPONSIVE
        ======================================== */

        @media (max-width: 650px) {

            .profile-form {
                grid-template-columns: 1fr;
            }

            .profile-card {
                padding: 20px;
            }

            .profile-top {
                gap: 15px;
            }

            .profile-large-avatar {
                width: 65px;
                height: 65px;
                font-size: 24px;
            }

            .profile-top h2 {
                font-size: 18px;
            }

            .profile-actions {
                justify-content: stretch;
            }

            .profile-btn {
                width: 100%;
            }

        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <!-- ========================================
         SIDEBAR
    ======================================== -->

    <aside class="sidebar">

        <!-- BRAND -->

        <div class="sidebar-brand">

            <div class="brand-logo">SV</div>

            <div>
                <h2>SMART VILLAGE</h2>
                <span>Digital Panchayat</span>
            </div>

        </div>

        <!-- SIDEBAR MENU -->

        <div class="sidebar-menu">

            <p class="menu-title">MAIN MENU</p>

            <!-- DASHBOARD -->

            <a href="dashboard.php"
               class="menu-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-dashboard">
                    <i class="bi bi-grid-1x2-fill"></i>
                </span>

                Dashboard

            </a>

            <!-- STREET LIGHTS -->

            <?php if ($showStreetLights): ?>

                <a href="street_lights.php"
                   class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>">

                    <span class="sidebar-icon icon-streetlights">
                        <i class="bi bi-lightbulb-fill"></i>
                    </span>

                    Street Lights

                </a>

            <?php endif; ?>

            <!-- WEATHER -->

            <a href="weather.php"
               class="menu-item <?= $currentPage === 'weather.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-weather">
                    <i class="bi bi-cloud-sun-fill"></i>
                </span>

                Weather Monitoring

            </a>

            <!-- PARKING -->

            <a href="parking.php"
               class="menu-item <?= $currentPage === 'parking.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-parking">
                    <i class="bi bi-p-square-fill"></i>
                </span>

                Parking Status

            </a>

            <p class="menu-title">PANCHAYAT SERVICES</p>

            <!-- COMPLAINTS -->

            <a href="complaints.php"
               class="menu-item <?= $currentPage === 'complaints.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-complaints">
                    <i class="bi bi-clipboard-check-fill"></i>
                </span>

                Complaints

            </a>

            <!-- NOTICES -->

            <a href="notices.php"
               class="menu-item <?= $currentPage === 'notices.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-notices">
                    <i class="bi bi-megaphone-fill"></i>
                </span>

                Notices

            </a>

            <!-- EMERGENCY -->

            <a href="emergency.php"
               class="menu-item <?= $currentPage === 'emergency.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-emergency">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                </span>

                Emergency Info

            </a>

            <p class="menu-title">SYSTEM</p>

            <!-- SETTINGS -->

            <a href="settings.php"
               class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>">

                <span class="sidebar-icon icon-settings">
                    <i class="bi bi-gear-fill"></i>
                </span>

                Settings

            </a>

        </div>

        <!-- BOTTOM ACCOUNT MENU -->

        <div class="sidebar-account">

            <!-- PROFILE -->

            <a href="profile.php"
               class="menu-item active">

                <span class="sidebar-icon icon-profile">
                    <i class="bi bi-person-fill"></i>
                </span>

                My Profile

            </a>

            <!-- LOGOUT -->

            <a href="logout.php" class="menu-item logout">

                <span class="sidebar-icon icon-logout">
                    <i class="bi bi-box-arrow-right"></i>
                </span>

                Logout

            </a>

        </div>

        <!-- SIDEBAR FOOTER -->

        <div class="sidebar-footer">

            <span class="online-dot"></span>
            System Online

        </div>

    </aside>


    <!-- ========================================
         MAIN CONTENT
    ======================================== -->

    <main class="main-content">

        <!-- HEADER -->

        <header class="top-header">

            <button
                class="menu-toggle"
                id="menuToggle"
                type="button"
                aria-label="Toggle navigation">

                <i class="bi bi-list"></i>

            </button>

            <div>

                <h1>My Profile</h1>

                <p>View your personal account information</p>

            </div>

            <div class="header-profile">

                <div class="notification">
                    <i class="bi bi-bell"></i>
                </div>

                <div class="profile-avatar">
                    <?= e($initial) ?>
                </div>

                <div class="profile-info">

                    <strong>
                        <?= e($userName) ?>
                    </strong>

                    <span>
                        <?= e(ucfirst($userRole)) ?>
                    </span>

                </div>

            </div>

        </header>


        <!-- ========================================
             PROFILE SECTION
        ======================================== -->

        <section class="profile-section">

            <!-- PAGE INTRO -->

            <div class="page-intro">

                <h1>Personal Information</h1>

                <p>
                    View your Smart Village account details.
                </p>

            </div>


            <!-- PROFILE CARD -->

            <div class="profile-card">

                <!-- PROFILE HEADER -->

                <div class="profile-top">

                    <div class="profile-large-avatar">

                        <?= e($initial) ?>

                    </div>

                    <div>

                        <h2>
                            <?= e($userName) ?>
                        </h2>

                        <p>
                            <?= e(ucfirst($userRole)) ?> Account
                        </p>

                    </div>

                </div>


                <!-- PROFILE DETAILS -->

                <div class="profile-form">

                    <!-- FULL NAME -->

                    <div class="profile-field">

                        <label>Full Name</label>

                        <input
                            type="text"
                            value="<?= e($userName ?? '') ?>"
                            disabled
                        >

                    </div>


                    <!-- EMAIL -->

                    <div class="profile-field">

                        <label>Email Address</label>

                        <input
                            type="email"
                            value="<?= e($userEmail ?? '') ?>"
                            disabled
                        >

                    </div>


                    <!-- PHONE -->

                    <div class="profile-field">

                        <label>Phone Number</label>

                        <input
                            type="text"
                            value="<?= e($userPhone ?? '') ?>"
                            disabled
                        >

                    </div>


                    <!-- ACCOUNT TYPE -->

                    <div class="profile-field">

                        <label>Account Type</label>

                        <input
                            type="text"
                            value="<?= e(ucfirst($userRole)) ?>"
                            disabled
                        >

                    </div>


                    <!-- VILLAGE NAME -->

                    <div class="profile-field">

                        <label>Village Name</label>

                        <input
                            type="text"
                            value="<?= e($villageName ?? '') ?>"
                            disabled
                        >

                    </div>


                    <!-- ACCOUNT STATUS -->

                    <div class="profile-field">

                        <label>Account Status</label>

                        <input
                            type="text"
                            value="<?= e(ucfirst($userStatus ?? '')) ?>"
                            disabled
                        >

                    </div>


                    <!-- PERMANENT USER ID -->

                    <div class="profile-field">

                        <label>Permanent User ID</label>

                        <input
                            type="text"
                            value="<?= e($userCode ?: 'Not Generated') ?>"
                            disabled
                        >

                    </div>

                </div>


                <!-- EDIT PROFILE BUTTON -->

                <div class="profile-actions">

                    <a href="edit_profile.php" class="profile-btn">

                        <i class="bi bi-pencil-square"></i>

                        Edit Profile

                    </a>

                </div>


                <!-- PROFILE NOTE -->

                <p class="profile-note">

                    Your Permanent User ID is generated after completing
                    your profile. This ID will remain unchanged.

                </p>

            </div>

        </section>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            © 2026 Smart Village – IoT Based Digital Panchayat.
            All Rights Reserved.

        </footer>

    </main>

</div>

<!-- MAIN JAVASCRIPT -->

<script src="assets/js/script.js"></script>

<!-- BOOTSTRAP JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
