<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

require_once "db.php";

$userId = (int)$_SESSION["user_id"];
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));
$userName = $_SESSION["user_name"] ?? "User";

$isDeveloper = ($userRole === "developer");

// CSRF PROTECTION

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

// STREET LIGHT PERMISSION

$showStreetLights = $isDeveloper;

if (!$showStreetLights) {

    $stmt = $conn->prepare("
        SELECT id
        FROM street_light_permissions
        WHERE user_id = ?
        AND permission_status = 'granted'
        LIMIT 1
    ");

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $showStreetLights = $stmt->get_result()->num_rows > 0;

    $stmt->close();
}

// MESSAGES

$complaintMessage = "";
$complaintMessageType = "";

$statusMessage = "";
$statusMessageType = "";

// HANDLE POST REQUESTS

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $submittedToken)) {

        $complaintMessage = "Invalid request. Please refresh the page and try again.";
        $complaintMessageType = "error";

    }

    // DELETE COMPLAINT

    elseif (isset($_POST["delete_complaint"])) {

        $complaintId = (int)($_POST["complaint_id"] ?? 0);

        if ($complaintId <= 0) {

            $statusMessage = "Invalid complaint ID.";
            $statusMessageType = "error";

        } else {

            if ($isDeveloper) {

                $deleteStmt = $conn->prepare("
                    DELETE FROM complaints
                    WHERE id = ?
                ");

                $deleteStmt->bind_param("i", $complaintId);

            } else {

                $deleteStmt = $conn->prepare("
                    DELETE FROM complaints
                    WHERE id = ?
                    AND user_id = ?
                ");

                $deleteStmt->bind_param(
                    "ii",
                    $complaintId,
                    $userId
                );
            }

            if ($deleteStmt->execute()) {

                if ($deleteStmt->affected_rows > 0) {

                    $statusMessage = "Complaint deleted successfully!";
                    $statusMessageType = "success";

                } else {

                    $statusMessage = "Complaint not found or you do not have permission to delete it.";
                    $statusMessageType = "error";
                }

            } else {

                $statusMessage = "Unable to delete complaint.";
                $statusMessageType = "error";
            }

            $deleteStmt->close();
        }
    }

    // UPDATE COMPLAINT STATUS

    elseif (isset($_POST["update_status"])) {

        if (!$isDeveloper) {

            $statusMessage = "You are not authorized to update complaint status.";
            $statusMessageType = "error";

        } else {

            $complaintId = (int)($_POST["complaint_id"] ?? 0);
            $newStatus = $_POST["new_status"] ?? "";

            $allowedStatuses = [
                "pending",
                "in_progress",
                "resolved",
                "rejected"
            ];

            if (
                $complaintId > 0 &&
                in_array($newStatus, $allowedStatuses, true)
            ) {

                $updateStmt = $conn->prepare("
                    UPDATE complaints
                    SET status = ?
                    WHERE id = ?
                ");

                $updateStmt->bind_param(
                    "si",
                    $newStatus,
                    $complaintId
                );

                if ($updateStmt->execute()) {

                    if ($updateStmt->affected_rows > 0) {

                        $statusMessage = "Complaint status updated successfully!";
                        $statusMessageType = "success";

                    } else {

                        $checkStmt = $conn->prepare("
                            SELECT id
                            FROM complaints
                            WHERE id = ?
                            LIMIT 1
                        ");

                        $checkStmt->bind_param("i", $complaintId);
                        $checkStmt->execute();

                        $exists = $checkStmt->get_result()->num_rows > 0;

                        $checkStmt->close();

                        if ($exists) {
                            $statusMessage = "Complaint status is already up to date.";
                            $statusMessageType = "success";
                        } else {
                            $statusMessage = "Complaint not found.";
                            $statusMessageType = "error";
                        }
                    }

                } else {

                    $statusMessage = "Unable to update complaint status.";
                    $statusMessageType = "error";
                }

                $updateStmt->close();

            } else {

                $statusMessage = "Invalid complaint details.";
                $statusMessageType = "error";
            }
        }
    }

    // SUBMIT NEW COMPLAINT

    elseif (isset($_POST["title"])) {

        $title = trim($_POST["title"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $location = trim($_POST["location"] ?? "");

        if (
            $title === "" ||
            $category === "" ||
            $description === "" ||
            $location === ""
        ) {

            $complaintMessage = "Please fill in all fields.";
            $complaintMessageType = "error";

        } elseif (
            strlen($title) > 150 ||
            strlen($category) > 100 ||
            strlen($location) > 255
        ) {

            $complaintMessage = "One or more fields exceed the allowed length.";
            $complaintMessageType = "error";

        } else {

            $stmt = $conn->prepare("
                INSERT INTO complaints
                (user_id, title, category, description, location)
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "issss",
                $userId,
                $title,
                $category,
                $description,
                $location
            );

            if ($stmt->execute()) {

                $complaintMessage = "Complaint submitted successfully!";
                $complaintMessageType = "success";

            } else {

                $complaintMessage = "Unable to submit complaint.";
                $complaintMessageType = "error";
            }

            $stmt->close();
        }
    }
}

// FETCH COMPLAINTS

$userComplaints = [];

if ($isDeveloper) {

    $historyStmt = $conn->prepare("
        SELECT
            id,
            user_id,
            title,
            category,
            created_at,
            status
        FROM complaints
        ORDER BY created_at DESC
    ");

} else {

    $historyStmt = $conn->prepare("
        SELECT
            id,
            user_id,
            title,
            category,
            created_at,
            status
        FROM complaints
        WHERE user_id = ?
        ORDER BY created_at DESC
    ");

    $historyStmt->bind_param("i", $userId);
}

$historyStmt->execute();

$historyResult = $historyStmt->get_result();

while ($row = $historyResult->fetch_assoc()) {
    $userComplaints[] = $row;
}

$historyStmt->close();

$currentPage = basename($_SERVER["PHP_SELF"]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complaints | Smart Village</title>

    <!-- EARLY THEME LOADING -->

    <script>
    (function () {
        try {
            if (localStorage.getItem("smartVillageTheme") === "light") {
                document.documentElement.classList.add("light-theme");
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

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <!-- GLOBAL CSS -->

    <link rel="stylesheet" href="assets/css/dashboard.css">

    <style>

        body {
            font-family: 'Inter', sans-serif;
        }

        /* COMPLAINT SECTION */

        .complaint-section {
            margin-top: 30px;
        }

        .complaint-form-card,
        .complaint-history-card {
            background: linear-gradient(135deg, #142d52, #102344);
            border: 1px solid rgba(100, 170, 255, 0.15);
            border-radius: 16px;
            padding: 25px;
            margin-top: 20px;
        }

        .complaint-form {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #c3d6ef;
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 13px 15px;
            background: #0b1d38;
            border: 1px solid rgba(120, 170, 230, 0.25);
            border-radius: 9px;
            color: #ffffff;
            outline: none;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #39a9ff;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .form-group select option {
            background: #0b1d38;
            color: #ffffff;
        }

        .submit-btn {
            grid-column: 1 / -1;
            width: fit-content;
            padding: 12px 25px;
            background: linear-gradient(135deg, #168cff, #0870d8);
            color: white;
            border: none;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .submit-btn:hover {
            opacity: 0.9;
        }

        /* COMPLAINT TABLE */

        .complaint-table-wrapper {
            width: 100%;
            overflow-x: auto;
            margin-top: 20px;
        }

        .complaint-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .complaint-table th,
        .complaint-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid rgba(130, 170, 220, 0.12);
            font-size: 13px;
        }

        .complaint-table th {
            color: #a9c4e8;
            font-weight: 600;
        }

        .complaint-table td {
            color: #d5e3f5;
        }

        .empty-message {
            text-align: center;
            padding: 30px;
            color: #8fa9ca;
        }

        /* MESSAGES */

        .complaint-message {
            padding: 14px 16px;
            border-radius: 9px;
            margin: 15px 0;
            font-size: 14px;
            font-weight: 500;
        }

        .complaint-message.success {
            background: #123f35;
            color: #75e6bd;
            border: 1px solid #087f5b;
        }

        .complaint-message.error {
            background: #492727;
            color: #ffaaaa;
            border: 1px solid #c0392b;
        }

        /* STATUS FORM */

        .status-form {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .status-form select {
            padding: 8px;
            background: #0b1d38;
            color: white;
            border: 1px solid #365477;
            border-radius: 6px;
            font-size: 12px;
        }

        .status-update-btn {
            padding: 8px 12px;
            background: #1678d3;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
        }

        /* DELETE BUTTON */

        .delete-btn {
            padding: 8px 13px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .delete-btn:hover {
            background: #b91c1c;
        }

        /* STANDARD SIDEBAR */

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

        .sidebar-menu .menu-item {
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

        .sidebar-account {
            margin-top: auto;
        }

        /* DARK THEME SIDEBAR ICON COLORS */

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

        /* LIGHT THEME */

        html.light-theme body .complaint-form-card,
        html.light-theme body .complaint-history-card {
            background: #ffffff;
            border-color: #e2e8f0;
            box-shadow: 0 5px 18px rgba(15, 23, 42, 0.06);
        }

        html.light-theme body .complaint-form-card > p {
            color: #64748b;
        }

        html.light-theme body .form-group label {
            color: #334155;
        }

        html.light-theme body .form-group input,
        html.light-theme body .form-group select,
        html.light-theme body .form-group textarea,
        html.light-theme body .status-form select {
            background: #f8fafc;
            color: #0f172a;
            border-color: #cbd5e1;
        }

        html.light-theme body .form-group select option {
            background: #ffffff;
            color: #0f172a;
        }

        html.light-theme body .complaint-table th {
            color: #475569;
        }

        html.light-theme body .complaint-table td {
            color: #334155;
        }

        html.light-theme body .empty-message {
            color: #64748b;
        }

        html.light-theme body .complaint-message.success {
            background: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }

        html.light-theme body .complaint-message.error {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fca5a5;
        }

        /* LIGHT THEME SIDEBAR ICON COLORS */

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

        /* RESPONSIVE */

        @media (max-width: 650px) {

            .complaint-form {
                grid-template-columns: 1fr;
            }

            .form-group.full-width,
            .submit-btn {
                grid-column: 1;
            }

            .complaint-form-card,
            .complaint-history-card {
                padding: 18px;
            }

            .status-form {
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

        <!-- SIDEBAR ACCOUNT -->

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

            <button class="menu-toggle" id="menuToggle" type="button">
                <i class="bi bi-list"></i>
            </button>

            <div>
                <h1>Complaints Management</h1>
                <p>Submit and track village-related complaints</p>
            </div>

            <div class="header-profile">

                <div class="notification">
                    <i class="bi bi-bell"></i>
                </div>

                <div class="profile-avatar">
                    <?= htmlspecialchars(
                        strtoupper(substr($userName, 0, 1)),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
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

        <!-- NEW COMPLAINT FORM -->

        <section class="complaint-section">

            <div class="section-heading">
                <h2>Submit New Complaint</h2>
                <span>Public Service</span>
            </div>

            <div class="complaint-form-card">

                <p>Enter your complaint details below.</p>

                <?php if (!empty($complaintMessage)): ?>

                    <div class="complaint-message <?= htmlspecialchars($complaintMessageType, ENT_QUOTES, 'UTF-8') ?>">

                        <?= htmlspecialchars($complaintMessage, ENT_QUOTES, 'UTF-8') ?>

                    </div>

                <?php endif; ?>

                <form class="complaint-form"
                      action="complaints.php"
                      method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="form-group">

                        <label for="complaint-title">Complaint Title</label>

                        <input
                            type="text"
                            id="complaint-title"
                            name="title"
                            maxlength="150"
                            placeholder="Enter complaint title"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="category">Complaint Category</label>

                        <select id="category" name="category" required>

                            <option value="">Select Category</option>
                            <option value="Street Light Issue">Street Light Issue</option>
                            <option value="Water Supply">Water Supply</option>
                            <option value="Waste Management">Waste Management</option>
                            <option value="Road Maintenance">Road Maintenance</option>
                            <option value="Public Facilities">Public Facilities</option>
                            <option value="Other">Other</option>

                        </select>

                    </div>

                    <div class="form-group full-width">

                        <label for="description">Complaint Description</label>

                        <textarea
                            id="description"
                            name="description"
                            placeholder="Describe your complaint..."
                            required
                        ></textarea>

                    </div>

                    <div class="form-group full-width">

                        <label for="location">Location / Address</label>

                        <input
                            type="text"
                            id="location"
                            name="location"
                            maxlength="255"
                            placeholder="Enter complaint location"
                            required
                        >

                    </div>

                    <button type="submit" class="submit-btn">

                        <i class="bi bi-send-fill"></i>
                        Submit Complaint

                    </button>

                </form>

            </div>

        </section>

        <!-- COMPLAINT HISTORY -->

        <section class="complaint-section">

            <div class="section-heading">
                <h2>Previous Complaints</h2>
                <span>Complaint History</span>
            </div>

            <?php if (!empty($statusMessage)): ?>

                <div class="complaint-message <?= htmlspecialchars($statusMessageType, ENT_QUOTES, 'UTF-8') ?>">

                    <?= htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8') ?>

                </div>

            <?php endif; ?>

            <div class="complaint-history-card">

                <div class="complaint-table-wrapper">

                    <table class="complaint-table">

                        <thead>

                            <tr>
                                <th>Complaint ID</th>
                                <th>Title</th>
                                <th>Category</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (count($userComplaints) > 0): ?>

                                <?php foreach ($userComplaints as $complaint): ?>

                                    <tr>

                                        <td>
                                            SV-C<?= str_pad(
                                                $complaint["id"],
                                                5,
                                                "0",
                                                STR_PAD_LEFT
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $complaint["title"],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $complaint["category"],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= date(
                                                "d-m-Y",
                                                strtotime($complaint["created_at"])
                                            ) ?>
                                        </td>

                                        <!-- STATUS -->

                                        <td>

                                            <?php if ($isDeveloper): ?>

                                                <form method="POST"
                                                      action="complaints.php"
                                                      class="status-form">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                                                    <input
                                                        type="hidden"
                                                        name="complaint_id"
                                                        value="<?= (int)$complaint["id"] ?>"
                                                    >

                                                    <select name="new_status" required>

                                                        <option value="pending"
                                                            <?= $complaint["status"] === "pending" ? "selected" : "" ?>>
                                                            Pending
                                                        </option>

                                                        <option value="in_progress"
                                                            <?= $complaint["status"] === "in_progress" ? "selected" : "" ?>>
                                                            In Progress
                                                        </option>

                                                        <option value="resolved"
                                                            <?= $complaint["status"] === "resolved" ? "selected" : "" ?>>
                                                            Resolved
                                                        </option>

                                                        <option value="rejected"
                                                            <?= $complaint["status"] === "rejected" ? "selected" : "" ?>>
                                                            Rejected
                                                        </option>

                                                    </select>

                                                    <button
                                                        type="submit"
                                                        name="update_status"
                                                        value="1"
                                                        class="status-update-btn"
                                                    >
                                                        Update
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <?= htmlspecialchars(
                                                    ucwords(str_replace("_", " ", $complaint["status"])),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            <?php endif; ?>

                                        </td>

                                        <!-- DELETE ACTION -->

                                        <td>

                                            <form
                                                method="POST"
                                                action="complaints.php"
                                                onsubmit="return confirm('Are you sure you want to delete this complaint? This action cannot be undone.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="complaint_id"
                                                    value="<?= (int)$complaint["id"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="delete_complaint"
                                                    value="1"
                                                    class="delete-btn"
                                                >

                                                    <i class="bi bi-trash-fill"></i>
                                                    Delete

                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="6" class="empty-message">
                                        No complaints submitted yet.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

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

<!-- GLOBAL JAVASCRIPT -->

<script src="assets/js/script.js"></script>

<!-- BOOTSTRAP JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>