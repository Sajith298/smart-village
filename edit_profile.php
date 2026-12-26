<?php

session_start();
require_once "db.php";

// Protect page
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$userId = (int) $_SESSION["user_id"];

$userRole = $_SESSION["user_role"] ?? "user";

$error = "";

// Street Light Access
$showStreetLights = in_array(
    $userRole,
    ["developer", "admin"],
    true
);

if (!$showStreetLights) {

    $permissionStmt = $conn->prepare("
        SELECT id
        FROM street_light_permissions
        WHERE user_id = ?
        AND permission_status = 'granted'
    ");

    $permissionStmt->bind_param("i", $userId);
    $permissionStmt->execute();

    $permissionResult = $permissionStmt->get_result();

    if ($permissionResult->num_rows > 0) {
        $showStreetLights = true;
    }

    $permissionStmt->close();
}

// Get current profile details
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
    LEFT JOIN user_profiles p ON u.id = p.user_id
    WHERE u.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Existing values
$userName = $user["name"] ?? "";
$userEmail = $user["email"] ?? "";
$userRole = $user["role"] ?? "user";
$userStatus = $user["status"] ?? "Unknown";
$userCode = $user["user_code"] ?? "";
$userPhone = $user["phone"] ?? "";
$villageName = $user["village_name"] ?? "";

// Handle profile update
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullname = trim($_POST["fullname"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $village = trim($_POST["village"] ?? "");

    if ($fullname === "" || $phone === "" || $village === "") {

        $error = "Please fill in all profile fields.";

    } elseif (strlen($fullname) > 100) {

        $error = "Full name is too long.";

    } elseif (!preg_match("/^[0-9]{10}$/", $phone)) {

        $error = "Enter a valid 10-digit phone number.";

    } elseif (strlen($village) > 150) {

        $error = "Village name is too long.";

    } else {

        try {

            $conn->begin_transaction();

            // Generate permanent user code only if not assigned
            $generatedCode = "SV-" . date("Y") . "-" .
                str_pad($userId, 6, "0", STR_PAD_LEFT);

            // Update name without changing existing user code
            $updateUser = $conn->prepare("
                UPDATE users
                SET name = ?,
                    user_code = COALESCE(user_code, ?)
                WHERE id = ?
            ");

            $updateUser->bind_param(
                "ssi",
                $fullname,
                $generatedCode,
                $userId
            );

            $updateUser->execute();
            $updateUser->close();

            // Update profile information
            $updateProfile = $conn->prepare("
                INSERT INTO user_profiles
                (user_id, phone, village_name)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    phone = VALUES(phone),
                    village_name = VALUES(village_name)
            ");

            $updateProfile->bind_param(
                "iss",
                $userId,
                $phone,
                $village
            );

            $updateProfile->execute();
            $updateProfile->close();

            $conn->commit();

            // Update session name
            $_SESSION["user_name"] = $fullname;

            // Success message
            $_SESSION["profile_success"] =
                "Profile updated successfully!";

            header("Location: profile.php");
            exit();

        } catch (Throwable $e) {

            $conn->rollback();

            $error = "Unable to update profile. Please try again.";

        }

    }

    // Keep entered values if validation fails
    $userName = $fullname;
    $userPhone = $phone;
    $villageName = $village;
}

$initial = strtoupper(substr($userName, 0, 1));

$currentPage = basename($_SERVER["PHP_SELF"]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Profile | Smart Village</title>

    <link rel="stylesheet" href="assets/css/dashboard.css">

    <style>

        .edit-profile-section {
            margin-top: 30px;
        }

        .edit-profile-card {
            background: #111d35;
            border: 1px solid #243653;
            border-radius: 16px;
            padding: 30px;
            margin-top: 25px;
        }

        .edit-profile-top {
            display: flex;
            align-items: center;
            gap: 20px;
            padding-bottom: 25px;
            border-bottom: 1px solid #243653;
            margin-bottom: 25px;
        }

        .edit-profile-avatar {
            width: 75px;
            height: 75px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #06b6d4);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: bold;
            color: white;
        }

        .edit-profile-top h2 {
            color: white;
            margin-bottom: 7px;
        }

        .edit-profile-top p {
            color: #94a3b8;
            font-size: 13px;
        }

        .edit-profile-form {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 22px;
        }

        .edit-profile-field {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .edit-profile-field label {
            color: #cbd5e1;
            font-size: 13px;
            font-weight: 500;
        }

        .edit-profile-field input {
            width: 100%;
            padding: 13px 15px;
            background: #0b1529;
            border: 1px solid #2a3b58;
            border-radius: 9px;
            color: white;
            font-size: 14px;
            outline: none;
        }

        .edit-profile-field input:focus {
            border-color: #22d3ee;
        }

        .edit-profile-field input:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        .edit-error {
            background: #451c27;
            color: #fca5a5;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .edit-profile-actions {
            display: flex;
            gap: 12px;
            margin-top: 28px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }

        .edit-btn {
            padding: 12px 23px;
            border: none;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            display: inline-block;
        }

        .update-btn {
            background: linear-gradient(135deg, #2563eb, #0891b2);
            color: white;
        }

        .cancel-btn {
            background: #334155;
            color: white;
        }

        .edit-btn:hover {
            opacity: 0.9;
        }

        .edit-profile-note {
            margin-top: 22px;
            color: #94a3b8;
            font-size: 12px;
        }

        @media (max-width: 650px) {

            .edit-profile-form {
                grid-template-columns: 1fr;
            }

            .edit-profile-card {
                padding: 20px;
            }

            .edit-profile-top {
                flex-wrap: wrap;
            }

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
                <span>▦</span> Dashboard
            </a>

            <?php if ($showStreetLights): ?>
            <a href="street_lights.php"
               class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>">
                <span>💡</span> Street Lights
            </a>
            <?php endif; ?>

            <a href="weather.php"
               class="menu-item <?= $currentPage === 'weather.php' ? 'active' : '' ?>">
                <span>🌤️</span> Weather Monitoring
            </a>

            <a href="parking.php"
               class="menu-item <?= $currentPage === 'parking.php' ? 'active' : '' ?>">
                <span>🅿️</span> Parking Status
            </a>

            <p class="menu-title">PANCHAYAT SERVICES</p>

            <a href="complaints.php"
               class="menu-item <?= $currentPage === 'complaints.php' ? 'active' : '' ?>">
                <span>📝</span> Complaints
            </a>

            <a href="notices.php"
               class="menu-item <?= $currentPage === 'notices.php' ? 'active' : '' ?>">
                <span>📢</span> Notices
            </a>

            <a href="emergency.php"
               class="menu-item <?= $currentPage === 'emergency.php' ? 'active' : '' ?>">
                <span>🚨</span> Emergency Info
            </a>

            <p class="menu-title">SYSTEM</p>

            <a href="settings.php"
               class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>">
                <span>⚙️</span> Settings
            </a>

            <a href="profile.php"
               class="menu-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                <span>👤</span> My Profile
            </a>

            <a href="logout.php" class="menu-item logout">
                <span>↪</span> Logout
            </a>

        </div>

        <div class="sidebar-footer">
            <span class="online-dot"></span>
            System Online
        </div>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <header class="top-header">

            <button class="menu-toggle" id="menuToggle" type="button">
                ☰
            </button>

            <div>
                <h1>Edit Profile</h1>
                <p>Update your personal account information</p>
            </div>

            <div class="header-profile">

                <div class="notification">🔔</div>

                <div class="profile-avatar">
                    <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
                </div>

                <div class="profile-info">

                    <strong>
                        <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                    </strong>

                    <span>
                        <?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?>
                    </span>

                </div>

            </div>

        </header>

        <section class="edit-profile-section">

            <div class="page-intro">
                <h1>Edit Personal Information</h1>
                <p>Change your personal details and update your profile.</p>
            </div>

            <div class="edit-profile-card">

                <div class="edit-profile-top">

                    <div class="edit-profile-avatar">
                        <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <div>
                        <h2>
                            <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                        </h2>

                        <p>
                            <?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?>
                            Account
                        </p>
                    </div>

                </div>

                <?php if ($error !== ""): ?>

                    <div class="edit-error">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                <?php endif; ?>

                <form method="POST" action="edit_profile.php">

                    <div class="edit-profile-form">

                        <div class="edit-profile-field">

                            <label>Full Name</label>

                            <input
                                type="text"
                                name="fullname"
                                maxlength="100"
                                value="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Email Address</label>

                            <input
                                type="email"
                                value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>"
                                disabled
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Phone Number</label>

                            <input
                                type="tel"
                                name="phone"
                                placeholder="Enter 10-digit phone number"
                                pattern="[0-9]{10}"
                                maxlength="10"
                                value="<?= htmlspecialchars($userPhone, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Account Type</label>

                            <input
                                type="text"
                                value="<?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?>"
                                disabled
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Village Name</label>

                            <input
                                type="text"
                                name="village"
                                maxlength="150"
                                placeholder="Enter your village name"
                                value="<?= htmlspecialchars($villageName, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Account Status</label>

                            <input
                                type="text"
                                value="<?= htmlspecialchars(ucfirst($userStatus), ENT_QUOTES, 'UTF-8') ?>"
                                disabled
                            >

                        </div>

                        <div class="edit-profile-field">

                            <label>Permanent User ID</label>

                            <input
                                type="text"
                                value="<?= htmlspecialchars($userCode ?: 'Not generated yet', ENT_QUOTES, 'UTF-8') ?>"
                                disabled
                            >

                        </div>

                    </div>

                    <div class="edit-profile-actions">

                        <a href="profile.php" class="edit-btn cancel-btn">
                            Cancel
                        </a>

                        <button type="submit" class="edit-btn update-btn">
                            Update Profile
                        </button>

                    </div>

                </form>

                <p class="edit-profile-note">
                    Email address, account type, account status and
                    Permanent User ID cannot be changed here.
                </p>

            </div>

        </section>

        <footer class="dashboard-footer">
            © 2026 Smart Village – IoT Based Digital Panchayat.
            All Rights Reserved.
        </footer>

    </main>

</div>

<script src="assets/js/script.js"></script>

</body>
</html>