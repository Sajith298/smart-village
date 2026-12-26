<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

require_once "db.php";

$userId = (int) $_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));

$isDeveloper = ($userRole === "developer");

// Current page
$currentPage = basename($_SERVER["PHP_SELF"]);

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

// Street Light Access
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

        if ($permissionResult->num_rows > 0) {
            $showStreetLights = true;
        }

        $permissionStmt->close();
    }
}

// Messages
$noticeMessage = "";
$noticeMessageType = "";

// Escape output
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

// Verify CSRF Token
function verifyNoticeCsrfToken() {

    if (
        !isset($_POST["csrf_token"]) ||
        !isset($_SESSION["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        )
    ) {
        return false;
    }

    return true;
}


// POST ACTIONS
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verifyNoticeCsrfToken()) {

        $noticeMessage = "Invalid security token. Please refresh the page and try again.";
        $noticeMessageType = "error";

    }

    // DELETE NOTICE
    elseif (isset($_POST["delete_notice"])) {

        if (!$isDeveloper) {

            $noticeMessage = "Access denied.";
            $noticeMessageType = "error";

        } else {

            $noticeId = (int) ($_POST["notice_id"] ?? 0);

            if ($noticeId > 0) {

                $deleteStmt = $conn->prepare("
                    DELETE FROM notices
                    WHERE id = ?
                ");

                if ($deleteStmt) {

                    $deleteStmt->bind_param("i", $noticeId);

                    if (
                        $deleteStmt->execute() &&
                        $deleteStmt->affected_rows > 0
                    ) {

                        $noticeMessage = "Notice deleted successfully!";
                        $noticeMessageType = "success";

                    } else {

                        $noticeMessage = "Unable to delete notice.";
                        $noticeMessageType = "error";
                    }

                    $deleteStmt->close();

                } else {

                    $noticeMessage = "Database error. Unable to delete notice.";
                    $noticeMessageType = "error";
                }

            } else {

                $noticeMessage = "Invalid notice.";
                $noticeMessageType = "error";
            }
        }
    }

    // PUBLISH NOTICE
    elseif (isset($_POST["publish_notice"])) {

        if (!$isDeveloper) {

            $noticeMessage = "Access denied.";
            $noticeMessageType = "error";

        } else {

            $title = trim($_POST["title"] ?? "");
            $category = trim($_POST["category"] ?? "");
            $description = trim($_POST["description"] ?? "");

            if (
                $title === "" ||
                $category === "" ||
                $description === ""
            ) {

                $noticeMessage = "Please fill in all fields.";
                $noticeMessageType = "error";

            } elseif (
                strlen($title) > 200 ||
                strlen($category) > 100
            ) {

                $noticeMessage = "Title or category is too long.";
                $noticeMessageType = "error";

            } else {

                $stmt = $conn->prepare("
                    INSERT INTO notices
                    (
                        title,
                        category,
                        description,
                        published_by
                    )
                    VALUES (?, ?, ?, ?)
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        "sssi",
                        $title,
                        $category,
                        $description,
                        $userId
                    );

                    if ($stmt->execute()) {

                        $noticeMessage = "Notice published successfully!";
                        $noticeMessageType = "success";

                    } else {

                        $noticeMessage = "Unable to publish notice.";
                        $noticeMessageType = "error";
                    }

                    $stmt->close();

                } else {

                    $noticeMessage = "Database error. Unable to publish notice.";
                    $noticeMessageType = "error";
                }
            }
        }
    }
}


// FETCH NOTICES
$noticeStmt = $conn->prepare("
    SELECT
        notices.id,
        notices.title,
        notices.category,
        notices.description,
        notices.created_at,
        users.name AS publisher
    FROM notices
    INNER JOIN users
        ON notices.published_by = users.id
    ORDER BY notices.created_at DESC
");

$noticeResult = false;

if ($noticeStmt) {

    $noticeStmt->execute();
    $noticeResult = $noticeStmt->get_result();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Notices | Smart Village</title>

    <!-- Early Theme Loading -->
    <script>
    (function () {
        try {
            if (
                localStorage.getItem("smartVillageTheme") === "light"
            ) {
                document.documentElement.classList.add("light-theme");
            }
        } catch (error) {}
    })();
    </script>

    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- Global CSS -->
    <link rel="stylesheet"
          href="assets/css/dashboard.css">


    <style>

        /* NOTICES */

        .notices-section {
            margin-top: 30px;
        }

        .notice-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .notice-card {
            background: linear-gradient(135deg, #142d52, #102344);
            border: 1px solid rgba(100, 170, 255, 0.15);
            border-radius: 16px;
            padding: 24px;
            transition: 0.3s;
        }

        .notice-card:hover {
            transform: translateY(-3px);
            border-color: #398cff;
        }

        .notice-card h3 {
            color: #ffffff;
            font-size: 17px;
            margin-bottom: 12px;
            overflow-wrap: anywhere;
        }

        .notice-card p {
            color: #9bb3d1;
            font-size: 13px;
            line-height: 1.7;
            margin-bottom: 18px;
            overflow-wrap: anywhere;
        }

        .notice-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .notice-icon {
            width: 42px;
            height: 42px;
            min-width: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(57, 140, 255, 0.15);
            border-radius: 11px;
            font-size: 20px;
            color: #55baff;
        }

        .notice-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: rgba(0, 190, 255, 0.12);
            color: #39c8ff;
            overflow-wrap: anywhere;
        }

        .notice-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid rgba(130, 170, 220, 0.12);
            color: #8fa9ca;
            font-size: 12px;
            flex-wrap: wrap;
        }

        .notice-category {
            color: #55baff;
        }

        .notice-info {
            margin-top: 30px;
            padding: 22px;
            background: rgba(20, 45, 82, 0.75);
            border: 1px solid rgba(100, 170, 255, 0.15);
            border-radius: 15px;
        }

        .notice-info h3 {
            color: #ffffff;
            font-size: 16px;
            margin-bottom: 10px;
        }

        .notice-info p {
            color: #9bb3d1;
            font-size: 13px;
            line-height: 1.7;
            margin-bottom: 0;
        }


        /* NOTICE FORM */

        .notice-form-section {
            margin-top: 25px;
            padding: 24px;
            background: linear-gradient(135deg, #142d52, #102344);
            border: 1px solid rgba(100, 170, 255, 0.15);
            border-radius: 16px;
        }

        .notice-form-section h3 {
            color: #ffffff;
            margin-bottom: 20px;
            font-size: 17px;
        }

        .notice-form .form-group {
            margin-bottom: 18px;
        }

        .notice-form label {
            display: block;
            color: #9bb3d1;
            margin-bottom: 8px;
            font-size: 13px;
        }

        .notice-form input,
        .notice-form select,
        .notice-form textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(130, 170, 220, 0.2);
            border-radius: 8px;
            background: #0d1d35;
            color: #ffffff;
            outline: none;
            font-family: inherit;
        }

        .notice-form input:focus,
        .notice-form select:focus,
        .notice-form textarea:focus {
            border-color: #398cff;
            box-shadow: 0 0 0 3px rgba(57, 140, 255, 0.12);
        }

        .notice-form textarea {
            min-height: 120px;
            resize: vertical;
        }

        .notice-form button {
            padding: 12px 22px;
            background: #398cff;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.2s;
        }

        .notice-form button:hover {
            background: #2676e8;
        }


        /* MESSAGES */

        .notice-message {
            margin-bottom: 18px;
            padding: 12px 15px;
            border-radius: 8px;
            font-size: 13px;
        }

        .notice-message.success {
            background: rgba(0, 200, 120, 0.12);
            color: #4ade80;
            border: 1px solid rgba(74, 222, 128, 0.2);
        }

        .notice-message.error {
            background: rgba(255, 70, 70, 0.12);
            color: #ff7777;
            border: 1px solid rgba(255, 70, 70, 0.2);
        }


        /* DELETE BUTTON */

        .delete-notice-btn {
            margin-top: 15px;
            padding: 9px 16px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: 0.2s;
        }

        .delete-notice-btn:hover {
            background: #b52a37;
        }


        /* EMPTY STATE */

        .notice-empty {
            grid-column: 1 / -1;
            padding: 35px 20px;
            text-align: center;
            color: #9bb3d1;
            background: rgba(20, 45, 82, 0.45);
            border: 1px dashed rgba(130, 170, 220, 0.2);
            border-radius: 14px;
        }

        .notice-empty i {
            display: block;
            font-size: 32px;
            margin-bottom: 12px;
            color: #55baff;
        }


        /* SIDEBAR LAYOUT */

        .sidebar {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            flex: 1;
            overflow-y: auto;
        }

        .sidebar-account {
            margin-top: auto;
        }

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
            transition: 0.25s ease;
            background: rgba(255, 255, 255, 0.08);
        }

        .sidebar .menu-item .sidebar-icon i {
            display: block;
        }

        .sidebar .menu-item:hover .sidebar-icon {
            transform: scale(1.08);
        }


        /* DARK THEME ICON COLOURS */

        .sidebar .menu-item[href="dashboard.php"] .sidebar-icon {
            color: #60a5fa;
            background: rgba(96, 165, 250, 0.13);
        }

        .sidebar .menu-item[href="street_lights.php"] .sidebar-icon {
            color: #facc15;
            background: rgba(250, 204, 21, 0.13);
        }

        .sidebar .menu-item[href="weather.php"] .sidebar-icon {
            color: #38bdf8;
            background: rgba(56, 189, 248, 0.13);
        }

        .sidebar .menu-item[href="parking.php"] .sidebar-icon {
            color: #c084fc;
            background: rgba(192, 132, 252, 0.13);
        }

        .sidebar .menu-item[href="complaints.php"] .sidebar-icon {
            color: #fb923c;
            background: rgba(251, 146, 60, 0.13);
        }

        .sidebar .menu-item[href="notices.php"] .sidebar-icon {
            color: #fbbf24;
            background: rgba(251, 191, 36, 0.13);
        }

        .sidebar .menu-item[href="emergency.php"] .sidebar-icon {
            color: #f87171;
            background: rgba(248, 113, 113, 0.13);
        }

        .sidebar .menu-item[href="settings.php"] .sidebar-icon {
            color: #cbd5e1;
            background: rgba(203, 213, 225, 0.10);
        }

        .sidebar .menu-item[href="profile.php"] .sidebar-icon {
            color: #4ade80;
            background: rgba(74, 222, 128, 0.13);
        }

        .sidebar .menu-item.logout .sidebar-icon {
            color: #f87171;
            background: rgba(248, 113, 113, 0.13);
        }


        /* LIGHT THEME ICON COLOURS */

        html.light-theme body .sidebar .menu-item[href="dashboard.php"] .sidebar-icon {
            color: #2563eb;
            background: #dbeafe;
        }

        html.light-theme body .sidebar .menu-item[href="street_lights.php"] .sidebar-icon {
            color: #ca8a04;
            background: #fef9c3;
        }

        html.light-theme body .sidebar .menu-item[href="weather.php"] .sidebar-icon {
            color: #0284c7;
            background: #e0f2fe;
        }

        html.light-theme body .sidebar .menu-item[href="parking.php"] .sidebar-icon {
            color: #9333ea;
            background: #f3e8ff;
        }

        html.light-theme body .sidebar .menu-item[href="complaints.php"] .sidebar-icon {
            color: #ea580c;
            background: #ffedd5;
        }

        html.light-theme body .sidebar .menu-item[href="notices.php"] .sidebar-icon {
            color: #d97706;
            background: #fef3c7;
        }

        html.light-theme body .sidebar .menu-item[href="emergency.php"] .sidebar-icon {
            color: #dc2626;
            background: #fee2e2;
        }

        html.light-theme body .sidebar .menu-item[href="settings.php"] .sidebar-icon {
            color: #475569;
            background: #e2e8f0;
        }

        html.light-theme body .sidebar .menu-item[href="profile.php"] .sidebar-icon {
            color: #16a34a;
            background: #dcfce7;
        }

        html.light-theme body .sidebar .menu-item.logout .sidebar-icon {
            color: #dc2626;
            background: #fee2e2;
        }


        /* LIGHT THEME NOTICE CONTENT */

        html.light-theme body .notice-card,
        html.light-theme body .notice-form-section {
            background: #ffffff;
            border-color: #e2e8f0;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }

        html.light-theme body .notice-card h3,
        html.light-theme body .notice-form-section h3,
        html.light-theme body .notice-info h3 {
            color: #1e293b;
        }

        html.light-theme body .notice-card p,
        html.light-theme body .notice-info p,
        html.light-theme body .notice-form label {
            color: #64748b;
        }

        html.light-theme body .notice-meta {
            color: #64748b;
            border-color: #e2e8f0;
        }

        html.light-theme body .notice-form input,
        html.light-theme body .notice-form select,
        html.light-theme body .notice-form textarea {
            background: #f8fafc;
            color: #1e293b;
            border-color: #cbd5e1;
        }

        html.light-theme body .notice-form input::placeholder,
        html.light-theme body .notice-form textarea::placeholder {
            color: #94a3b8;
        }

        html.light-theme body .notice-info {
            background: #ffffff;
            border-color: #e2e8f0;
        }

        html.light-theme body .notice-empty {
            color: #64748b;
            background: #ffffff;
            border-color: #cbd5e1;
        }


        /* RESPONSIVE */

        @media (max-width: 700px) {

            .notice-grid {
                grid-template-columns: 1fr;
            }

            .notice-form-section {
                padding: 18px;
            }

            .notice-card {
                padding: 20px;
            }

            .notice-meta {
                align-items: flex-start;
                flex-direction: column;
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


        <!-- ACCOUNT LINKS -->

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


    <!-- MAIN CONTENT -->

    <main class="main-content">


        <!-- HEADER -->

        <header class="top-header">

            <button class="menu-toggle"
                    id="menuToggle"
                    type="button"
                    aria-label="Toggle navigation">

                <i class="bi bi-list"></i>

            </button>


            <div>

                <h1>Village Notices</h1>

                <p>Latest announcements and panchayat information</p>

            </div>


            <div class="header-profile">

                <div class="notification">
                    <i class="bi bi-bell"></i>
                </div>


                <div class="profile-avatar">
                    <?= e(strtoupper(substr($userName, 0, 1))) ?>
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



        <!-- SUCCESS / ERROR MESSAGE -->

        <?php if ($noticeMessage !== ""): ?>

            <div class="notice-message <?= e($noticeMessageType) ?>">

                <?= e($noticeMessage) ?>

            </div>

        <?php endif; ?>



        <!-- NOTICE PUBLISHING FORM -->

        <?php if ($isDeveloper): ?>

            <section class="notice-form-section">

                <h3>
                    <i class="bi bi-megaphone-fill"></i>
                    Publish New Notice
                </h3>


                <form method="POST" class="notice-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >


                    <div class="form-group">

                        <label for="noticeTitle">
                            Notice Title
                        </label>

                        <input
                            type="text"
                            id="noticeTitle"
                            name="title"
                            placeholder="Enter notice title"
                            maxlength="200"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label for="noticeCategory">
                            Notice Category
                        </label>

                        <select
                            id="noticeCategory"
                            name="category"
                            required
                        >

                            <option value="">Select Category</option>

                            <option value="General Notice">General Notice</option>

                            <option value="Water Supply">Water Supply</option>

                            <option value="Road Maintenance">Road Maintenance</option>

                            <option value="Panchayat">Panchayat</option>

                            <option value="Emergency">Emergency</option>

                            <option value="Other">Other</option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="noticeDescription">
                            Notice Description
                        </label>

                        <textarea
                            id="noticeDescription"
                            name="description"
                            placeholder="Enter notice details"
                            required
                        ></textarea>

                    </div>


                    <button type="submit" name="publish_notice">

                        <i class="bi bi-send-fill"></i>

                        Publish Notice

                    </button>

                </form>

            </section>

        <?php endif; ?>



        <!-- LATEST NOTICES -->

        <section class="notices-section">


            <div class="section-heading">

                <h2>Latest Notices</h2>

                <span>Panchayat Announcements</span>

            </div>



            <!-- NOTICE CARDS -->

            <div class="notice-grid">

                <?php if ($noticeResult && $noticeResult->num_rows > 0): ?>

                    <?php while ($notice = $noticeResult->fetch_assoc()): ?>

                        <div class="notice-card">


                            <div class="notice-top">

                                <div class="notice-icon">

                                    <i class="bi bi-megaphone-fill"></i>

                                </div>


                                <span class="notice-badge">

                                    <?= e($notice["category"]) ?>

                                </span>

                            </div>



                            <h3>

                                <?= e($notice["title"]) ?>

                            </h3>



                            <p>

                                <?= nl2br(e($notice["description"])) ?>

                            </p>



                            <div class="notice-meta">

                                <span class="notice-category">

                                    By:

                                    <?= e($notice["publisher"]) ?>

                                </span>


                                <span>

                                    <i class="bi bi-calendar3"></i>

                                    <?= e(date(
                                        "d-m-Y",
                                        strtotime($notice["created_at"])
                                    )) ?>

                                </span>

                            </div>



                            <!-- DEVELOPER DELETE BUTTON -->

                            <?php if ($isDeveloper): ?>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Are you sure you want to delete this notice?');"
                                    style="margin-top: 15px;"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrfToken) ?>"
                                    >


                                    <input
                                        type="hidden"
                                        name="notice_id"
                                        value="<?= (int) $notice["id"] ?>"
                                    >


                                    <button
                                        type="submit"
                                        name="delete_notice"
                                        class="delete-notice-btn"
                                    >

                                        <i class="bi bi-trash3"></i>

                                        Delete Notice

                                    </button>

                                </form>

                            <?php endif; ?>


                        </div>

                    <?php endwhile; ?>


                <?php else: ?>


                    <div class="notice-empty">

                        <i class="bi bi-megaphone"></i>

                        <strong>No Notices Available</strong>

                        <p>
                            There are no panchayat announcements at the moment.
                        </p>

                    </div>


                <?php endif; ?>

            </div>

        </section>



        <!-- NOTICE INFORMATION -->

        <section class="notice-info">

            <h3>
                <i class="bi bi-info-circle-fill"></i>
                Notice Information
            </h3>

            <p>

                All notices published by the Panchayat Administration
                are displayed here. Residents can view the latest
                announcements, public information, service updates
                and important village notifications.

            </p>

        </section>



        <!-- FOOTER -->

        <footer class="dashboard-footer">

            © 2026 Smart Village – IoT Based Digital Panchayat.
            All Rights Reserved.

        </footer>


    </main>

</div>


<!-- Bootstrap JS -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<!-- Main JavaScript -->

<script src="assets/js/script.js"></script>


</body>
</html>

<?php

if ($noticeStmt) {
    $noticeStmt->close();
}

?>