<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$userId = (int)$_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));

require_once "db.php";

$isDeveloper = ($userRole === "developer");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$showStreetLights = $isDeveloper;

if (!$showStreetLights) {
    $stmt = $conn->prepare("
        SELECT id
        FROM street_light_permissions
        WHERE user_id = ? AND permission_status = 'granted'
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $showStreetLights = true;
        }

        $stmt->close();
    }
}

/* POST ACTIONS */

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "add_suggestion") {
        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if ($title !== "" && $description !== "") {
            $stmt = $conn->prepare("
                INSERT INTO village_suggestions (user_id, title, description)
                VALUES (?, ?, ?)
            ");

            if ($stmt) {
                $stmt->bind_param("iss", $userId, $title, $description);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "delete_suggestion") {
        $id = (int)($_POST["id"] ?? 0);
        $stmt = null;

        if ($id > 0) {
            if ($isDeveloper) {
                $stmt = $conn->prepare("
                    DELETE FROM village_suggestions
                    WHERE id = ?
                ");

                if ($stmt) {
                    $stmt->bind_param("i", $id);
                }
            } else {
                $stmt = $conn->prepare("
                    DELETE FROM village_suggestions
                    WHERE id = ? AND user_id = ?
                ");

                if ($stmt) {
                    $stmt->bind_param("ii", $id, $userId);
                }
            }

            if ($stmt) {
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "rate_suggestion") {
        $suggestionId = (int)($_POST["suggestion_id"] ?? 0);
        $rating = (int)($_POST["rating"] ?? 0);

        if ($suggestionId > 0 && $rating >= 1 && $rating <= 5) {
            $stmt = $conn->prepare("
                INSERT INTO suggestion_ratings (suggestion_id, user_id, rating)
                SELECT ?, ?, ?
                FROM village_suggestions
                WHERE id = ?
                ON DUPLICATE KEY UPDATE rating = VALUES(rating)
            ");

            if ($stmt) {
                $stmt->bind_param("iiii", $suggestionId, $userId, $rating, $suggestionId);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "add_comment") {
        $suggestionId = (int)($_POST["suggestion_id"] ?? 0);
        $comment = trim($_POST["comment"] ?? "");

        if ($suggestionId > 0 && $comment !== "") {
            $stmt = $conn->prepare("
                INSERT INTO suggestion_comments (suggestion_id, user_id, comment)
                SELECT ?, ?, ?
                FROM village_suggestions
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("iisi", $suggestionId, $userId, $comment, $suggestionId);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if (!$isDeveloper) {
        http_response_code(403);
        exit("Access denied.");
    }

    if ($action === "add_event") {
        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $eventDate = $_POST["event_date"] ?? "";
        $location = trim($_POST["location"] ?? "");

        if ($title !== "" && $description !== "" && $eventDate !== "") {
            $stmt = $conn->prepare("
                INSERT INTO upcoming_events
                (title, description, event_date, location, created_by)
                VALUES (?, ?, ?, ?, ?)
            ");

            if ($stmt) {
                $stmt->bind_param("ssssi", $title, $description, $eventDate, $location, $userId);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "update_event") {
        $id = (int)($_POST["id"] ?? 0);
        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $eventDate = $_POST["event_date"] ?? "";
        $location = trim($_POST["location"] ?? "");

        if ($id > 0 && $title !== "" && $description !== "" && $eventDate !== "") {
            $stmt = $conn->prepare("
                UPDATE upcoming_events
                SET title = ?, description = ?, event_date = ?, location = ?
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("ssssi", $title, $description, $eventDate, $location, $id);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "delete_event") {
        $id = (int)($_POST["id"] ?? 0);

        if ($id > 0) {
            $stmt = $conn->prepare("
                DELETE FROM upcoming_events
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "add_highlight") {
        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $icon = trim($_POST["icon"] ?? "🌱");

        if ($title !== "" && $description !== "") {
            $stmt = $conn->prepare("
                INSERT INTO village_highlights
                (title, description, icon, created_by)
                VALUES (?, ?, ?, ?)
            ");

            if ($stmt) {
                $stmt->bind_param("sssi", $title, $description, $icon, $userId);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "update_highlight") {
        $id = (int)($_POST["id"] ?? 0);
        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $icon = trim($_POST["icon"] ?? "🌱");

        if ($id > 0 && $title !== "" && $description !== "") {
            $stmt = $conn->prepare("
                UPDATE village_highlights
                SET title = ?, description = ?, icon = ?
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("sssi", $title, $description, $icon, $id);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    if ($action === "delete_highlight") {
        $id = (int)($_POST["id"] ?? 0);

        if ($id > 0) {
            $stmt = $conn->prepare("
                DELETE FROM village_highlights
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }
        }

        header("Location: dashboard.php");
        exit();
    }

    http_response_code(400);
    exit("Invalid action.");
}

/* LATEST NOTICES */

$latestNotices = [];

$latestNoticeStmt = $conn->prepare("
    SELECT id, title, category, created_at
    FROM notices
    ORDER BY created_at DESC
    LIMIT 3
");

if ($latestNoticeStmt) {
    $latestNoticeStmt->execute();
    $result = $latestNoticeStmt->get_result();

    while ($notice = $result->fetch_assoc()) {
        $latestNotices[] = $notice;
    }

    $latestNoticeStmt->close();
}

/* UPCOMING EVENTS */

$upcomingEvents = [];

$eventStmt = $conn->prepare("
    SELECT id, title, description, event_date, location
    FROM upcoming_events
    WHERE event_date >= CURDATE()
    ORDER BY event_date ASC
");

if ($eventStmt) {
    $eventStmt->execute();
    $result = $eventStmt->get_result();

    while ($event = $result->fetch_assoc()) {
        $upcomingEvents[] = $event;
    }

    $eventStmt->close();
}

/* VILLAGE HIGHLIGHTS */

$villageHighlights = [];

$highlightStmt = $conn->prepare("
    SELECT id, title, description, icon
    FROM village_highlights
    ORDER BY created_at DESC
");

if ($highlightStmt) {
    $highlightStmt->execute();
    $result = $highlightStmt->get_result();

    while ($highlight = $result->fetch_assoc()) {
        $villageHighlights[] = $highlight;
    }

    $highlightStmt->close();
}

/* VILLAGE SUGGESTIONS */

$villageSuggestions = [];

$suggestionStmt = $conn->prepare("
    SELECT
        s.id,
        s.user_id,
        s.title,
        s.description,
        s.created_at,
        u.name AS suggested_by,
        u.role AS suggested_role,
        COALESCE(r.average_rating, 0) AS average_rating,
        COALESCE(r.total_ratings, 0) AS total_ratings,
        ur.rating AS user_rating
    FROM village_suggestions s
    INNER JOIN users u ON s.user_id = u.id
    LEFT JOIN (
        SELECT
            suggestion_id,
            AVG(rating) AS average_rating,
            COUNT(*) AS total_ratings
        FROM suggestion_ratings
        GROUP BY suggestion_id
    ) r ON s.id = r.suggestion_id
    LEFT JOIN suggestion_ratings ur
        ON s.id = ur.suggestion_id AND ur.user_id = ?
    ORDER BY s.created_at DESC
");

if ($suggestionStmt) {
    $suggestionStmt->bind_param("i", $userId);
    $suggestionStmt->execute();
    $result = $suggestionStmt->get_result();

    while ($suggestion = $result->fetch_assoc()) {
        $suggestion["comments"] = [];

        $commentStmt = $conn->prepare("
            SELECT
                c.id,
                c.comment,
                c.created_at,
                u.name AS commenter,
                u.role AS commenter_role
            FROM suggestion_comments c
            INNER JOIN users u ON c.user_id = u.id
            WHERE c.suggestion_id = ?
            ORDER BY c.created_at ASC
        ");

        if ($commentStmt) {
            $commentStmt->bind_param("i", $suggestion["id"]);
            $commentStmt->execute();
            $commentResult = $commentStmt->get_result();

            while ($comment = $commentResult->fetch_assoc()) {
                $suggestion["comments"][] = $comment;
            }

            $commentStmt->close();
        }

        $villageSuggestions[] = $suggestion;
    }

    $suggestionStmt->close();
}

$currentPage = basename($_SERVER["PHP_SELF"]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Smart Village</title>

    <script>
    (function () {
        try {
            if (localStorage.getItem("smartVillageTheme") === "light") {
                document.documentElement.classList.add("light-theme");
            }
        } catch (error) {}
    })();
    </script>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="assets/css/dashboard.css">

    <style>
        :root {
            --card-bg: #111c2e;
            --border-color: #26364d;
            --text-color: #e5edf8;
            --text-secondary: #9aaac0;
            --hover-bg: #1c2b40;
            --primary-color: #3b82f6;
        }

        html.light-theme body {
            --card-bg: #ffffff;
            --border-color: #e5e7eb;
            --text-color: #1e293b;
            --text-secondary: #64748b;
            --hover-bg: #f1f5f9;
            --primary-color: #2563eb;
        }

        .dashboard-extra-section {
            margin-top: 28px;
        }

        .dashboard-section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .dashboard-section-heading h2 {
            font-size: 20px;
            margin: 0;
        }

        .dashboard-section-heading span {
            font-size: 13px;
            color: var(--text-secondary);
        }

        .dashboard-feature-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .dashboard-feature-card,
        .dashboard-update-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 20px;
            min-width: 0;
            color: var(--text-color);
        }

        .dashboard-feature-icon {
            font-size: 25px;
            margin-bottom: 12px;
        }

        .dashboard-feature-card h3,
        .dashboard-update-card h3 {
            margin: 0 0 8px;
            font-size: 16px;
            color: var(--text-color);
        }

        .dashboard-feature-card p,
        .dashboard-update-card p {
            margin: 0;
            font-size: 13px;
            line-height: 1.6;
            color: var(--text-secondary);
            overflow-wrap: anywhere;
        }

        .dashboard-empty-state {
            padding: 20px;
            text-align: center;
            border: 1px dashed var(--border-color);
            border-radius: 12px;
            color: var(--text-secondary);
            background: var(--card-bg);
            font-size: 13px;
        }

        .dashboard-update-top {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .dashboard-update-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: var(--hover-bg);
            font-size: 20px;
            flex-shrink: 0;
        }

        .dashboard-tag {
            display: inline-block;
            font-size: 11px;
            padding: 5px 9px;
            border-radius: 20px;
            background: var(--hover-bg);
            color: var(--text-color);
            margin-top: 5px;
        }

        .dashboard-view-all {
            font-size: 13px;
            text-decoration: none;
            color: var(--primary-color);
            font-weight: 600;
        }

        .dashboard-admin-panel {
            background: var(--hover-bg);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 18px;
            border: 1px solid var(--border-color);
        }

        .dashboard-admin-panel h3 {
            font-size: 15px;
            margin: 0 0 14px;
            color: var(--text-color);
        }

        .dashboard-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .dashboard-form input,
        .dashboard-form textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            background: var(--card-bg);
            color: var(--text-color);
            font-family: inherit;
            font-size: 13px;
        }

        .dashboard-form input::placeholder,
        .dashboard-form textarea::placeholder {
            color: var(--text-secondary);
        }

        .dashboard-form textarea {
            min-height: 75px;
            resize: vertical;
        }

        .dashboard-form .full-width {
            grid-column: 1 / -1;
        }

        .dashboard-btn {
            border: none;
            border-radius: 8px;
            padding: 10px 15px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: 0.2s ease;
        }

        .dashboard-btn-primary {
            background: var(--primary-color);
            color: #fff;
        }

        .dashboard-btn-primary:hover {
            opacity: 0.85;
        }

        .dashboard-btn-danger {
            background: #dc2626;
            color: #fff;
        }

        .dashboard-btn-danger:hover {
            background: #b91c1c;
        }

        .dashboard-event-date {
            font-size: 12px;
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 10px;
        }

        .dashboard-event-location {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-top: 12px !important;
            color: var(--text-secondary);
        }

        .dashboard-location-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            flex-shrink: 0;
            border-radius: 9px;
            background: var(--hover-bg);
            font-size: 15px;
        }

        .dashboard-management {
            margin-top: 15px;
            padding-top: 12px;
            border-top: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .dashboard-edit-form {
            margin: 0;
            padding: 0;
            border: none;
            display: inline-block;
        }

        .dashboard-edit-form summary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 10px 16px;
            border-radius: 8px;
            background: var(--primary-color);
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            list-style: none;
        }

        .dashboard-edit-form summary::-webkit-details-marker {
            display: none;
        }

        .dashboard-edit-form summary::before {
            content: "✏️";
        }

        .dashboard-edit-form[open] summary {
            margin-bottom: 12px;
        }

        .dashboard-suggestions-list {
            display: grid;
            grid-template-columns: 1fr;
            gap: 18px;
        }

        .dashboard-suggestion-card {
            width: 100%;
            box-sizing: border-box;
        }

        .suggestion-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .suggestion-header h3 {
            margin-bottom: 7px;
        }

        .suggestion-author,
        .suggestion-date {
            font-size: 12px;
            color: var(--text-secondary);
        }

        .suggestion-developer-label {
            display: inline-block;
            margin-left: 5px;
            padding: 3px 7px;
            border-radius: 20px;
            background: var(--hover-bg);
            color: var(--primary-color);
            font-size: 10px;
            font-weight: 700;
        }

        .suggestion-description {
            margin: 12px 0;
            font-size: 14px;
            line-height: 1.7;
            color: var(--text-secondary);
            overflow-wrap: anywhere;
        }

        .suggestion-rating {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 15px;
            font-size: 14px;
            color: var(--text-color);
        }

        .suggestion-rating span {
            color: var(--text-secondary);
            font-size: 12px;
        }

        .suggestion-rating-form {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 12px;
            margin-top: 15px;
        }

        .star-rating {
            width: 100%;
        }

        .star-rating p {
            margin: 0 0 12px;
            font-size: 15px;
            font-weight: 600;
            color: var(--text-color);
        }

        .star-buttons {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .star-button {
            border: none;
            background: transparent;
            padding: 0;
            font-size: 48px;
            line-height: 1;
            color: #888;
            cursor: pointer;
            transition: color 0.2s ease, transform 0.2s ease;
        }

        .star-button.active,
        .star-button.hovered {
            color: #f5b301;
        }

        .star-button:hover {
            transform: scale(1.12);
        }

        .suggestion-comments {
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid var(--border-color);
        }

        .suggestion-comments h4 {
            margin: 0 0 12px;
            font-size: 15px;
            color: var(--text-color);
        }

        .suggestion-comment {
            padding: 12px;
            margin-bottom: 10px;
            border-radius: 9px;
            background: var(--hover-bg);
            color: var(--text-color);
        }

        .suggestion-comment-header {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 12px;
        }

        .suggestion-comment-header span {
            color: var(--text-secondary);
        }

        .suggestion-comment p {
            margin: 8px 0 0;
            font-size: 13px;
            line-height: 1.6;
            overflow-wrap: anywhere;
            color: var(--text-color);
        }

        .suggestion-no-comments {
            font-size: 13px;
            color: var(--text-secondary);
        }

        .suggestion-comment-form {
            display: grid;
            gap: 10px;
            margin-top: 15px;
        }

        .suggestion-comment-form textarea {
            width: 100%;
            box-sizing: border-box;
            min-height: 70px;
            padding: 11px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            background: var(--card-bg);
            color: var(--text-color);
            font-family: inherit;
            resize: vertical;
        }

        .suggestion-comment-form textarea::placeholder {
            color: var(--text-secondary);
        }

        .suggestion-comment-form button {
            justify-self: start;
        }

        /* SIDEBAR ICONS */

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
            transition: all 0.25s ease;
            background: rgba(255, 255, 255, 0.08);
        }

        .sidebar .menu-item .sidebar-icon i {
            display: block;
        }

        /* DARK THEME ICON COLORS */

        .sidebar-menu .menu-item[href="dashboard.php"] .sidebar-icon {
            color: #60a5fa;
            background: rgba(96, 165, 250, 0.13);
        }

        .sidebar-menu .menu-item[href="street_lights.php"] .sidebar-icon {
            color: #facc15;
            background: rgba(250, 204, 21, 0.13);
        }

        .sidebar-menu .menu-item[href="weather.php"] .sidebar-icon {
            color: #38bdf8;
            background: rgba(56, 189, 248, 0.13);
        }

        .sidebar-menu .menu-item[href="parking.php"] .sidebar-icon {
            color: #c084fc;
            background: rgba(192, 132, 252, 0.13);
        }

        .sidebar-menu .menu-item[href="complaints.php"] .sidebar-icon {
            color: #fb923c;
            background: rgba(251, 146, 60, 0.13);
        }

        .sidebar-menu .menu-item[href="notices.php"] .sidebar-icon {
            color: #fbbf24;
            background: rgba(251, 191, 36, 0.13);
        }

        .sidebar-menu .menu-item[href="emergency.php"] .sidebar-icon {
            color: #f87171;
            background: rgba(248, 113, 113, 0.13);
        }

        .sidebar-menu .menu-item[href="settings.php"] .sidebar-icon {
            color: #94a3b8;
            background: rgba(148, 163, 184, 0.13);
        }

        .sidebar-account .menu-item[href="profile.php"] .sidebar-icon {
            color: #4ade80;
            background: rgba(74, 222, 128, 0.13);
        }

        .sidebar-account .menu-item.logout .sidebar-icon {
            color: #f87171;
            background: rgba(248, 113, 113, 0.13);
        }

        .sidebar .menu-item:hover .sidebar-icon {
            transform: scale(1.08);
        }

        .sidebar .menu-item.active .sidebar-icon {
            box-shadow: 0 3px 12px rgba(59, 130, 246, 0.12);
        }

        /* LIGHT THEME ICON COLORS */

        html.light-theme body .sidebar-menu .menu-item[href="dashboard.php"] .sidebar-icon {
            color: #2563eb;
            background: #dbeafe;
        }

        html.light-theme body .sidebar-menu .menu-item[href="street_lights.php"] .sidebar-icon {
            color: #ca8a04;
            background: #fef9c3;
        }

        html.light-theme body .sidebar-menu .menu-item[href="weather.php"] .sidebar-icon {
            color: #0284c7;
            background: #e0f2fe;
        }

        html.light-theme body .sidebar-menu .menu-item[href="parking.php"] .sidebar-icon {
            color: #9333ea;
            background: #f3e8ff;
        }

        html.light-theme body .sidebar-menu .menu-item[href="complaints.php"] .sidebar-icon {
            color: #ea580c;
            background: #ffedd5;
        }

        html.light-theme body .sidebar-menu .menu-item[href="notices.php"] .sidebar-icon {
            color: #b45309;
            background: #fef3c7;
        }

        html.light-theme body .sidebar-menu .menu-item[href="emergency.php"] .sidebar-icon {
            color: #dc2626;
            background: #fee2e2;
        }

        html.light-theme body .sidebar-menu .menu-item[href="settings.php"] .sidebar-icon {
            color: #475569;
            background: #e2e8f0;
        }

        html.light-theme body .sidebar-account .menu-item[href="profile.php"] .sidebar-icon {
            color: #15803d;
            background: #dcfce7;
        }

        html.light-theme body .sidebar-account .menu-item.logout .sidebar-icon {
            color: #dc2626;
            background: #fee2e2;
        }

        .menu-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
        }

        /* ANIMATED WELCOME HERO */

        .welcome-hero {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
            min-height: 220px;
            padding: 35px 40px;
            margin-bottom: 28px;
            overflow: hidden;
            isolation: isolate;
            border-radius: 20px;
            border: 1px solid rgba(96, 165, 250, 0.25);
            background: linear-gradient(120deg, #10243b, #173b59, #155e63);
            color: #ffffff;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.15);
        }

        .welcome-content {
            position: relative;
            z-index: 2;
            max-width: 650px;
            animation: welcomeFadeIn 1s ease both;
        }

        .welcome-hero .welcome-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 17px;
            color: #a5f3fc;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .welcome-status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #4ade80;
            box-shadow: 0 0 12px #4ade80;
            animation: welcomePulse 1.8s infinite;
        }

        .welcome-hero h2 {
            margin: 0 0 12px;
            color: #ffffff;
            font-size: clamp(25px, 3vw, 36px);
            font-weight: 800;
            line-height: 1.3;
            letter-spacing: -0.8px;
        }

        .welcome-highlight {
            display: inline-block;
            color: #67e8f9;
            animation: welcomeTextGlow 3s ease-in-out infinite;
        }

        .welcome-hero p {
            max-width: 520px;
            margin: 0;
            color: #d2e4f2;
            font-size: 14px;
            line-height: 1.8;
        }

        .welcome-bottom-text {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 22px;
            color: #c1d8e9;
            font-size: 11px;
            font-weight: 600;
        }

        .welcome-divider {
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: #67e8f9;
        }

        .welcome-visual {
            position: relative;
            z-index: 1;
            width: 210px;
            min-width: 170px;
            height: 180px;
            display: flex;
            align-items: center;
            justify-content: center;
            perspective: 600px;
        }

        .welcome-glow {
            position: absolute;
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: rgba(103, 232, 249, 0.17);
            filter: blur(22px);
            animation: welcomeGlow 4s ease-in-out infinite;
        }

        .welcome-circle {
            position: absolute;
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 50%;
        }

        .welcome-circle-one {
            width: 150px;
            height: 150px;
            animation: welcomeRotate 18s linear infinite;
        }

        .welcome-circle-two {
            width: 185px;
            height: 185px;
            border-style: dashed;
            animation: welcomeRotate 25s linear infinite reverse;
        }

        .welcome-house {
            position: relative;
            z-index: 2;
            font-size: 85px;
            filter: drop-shadow(0 10px 12px rgba(0, 0, 0, 0.25));
            animation: welcomeHouseFloat 3s ease-in-out infinite;
        }

        .welcome-floating-icon {
            position: absolute;
            z-index: 3;
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.13);
            backdrop-filter: blur(8px);
            font-size: 19px;
        }

        .welcome-icon-one {
            top: 5px;
            right: 20px;
            animation: welcomeFloat 3.5s ease-in-out infinite;
        }

        .welcome-icon-two {
            bottom: 12px;
            left: 10px;
            animation: welcomeFloat 4s ease-in-out infinite 0.5s;
        }

        .welcome-icon-three {
            right: 0;
            bottom: 25px;
            animation: welcomeFloat 3s ease-in-out infinite 1s;
        }

        .welcome-icon-four {
            top: 28px;
            left: 15px;
            animation: welcomeFloat 3.8s ease-in-out infinite 0.7s;
        }

        .welcome-network-line {
            position: absolute;
            width: 125px;
            height: 125px;
            border: 1px dashed rgba(103, 232, 249, 0.45);
            border-radius: 50%;
            animation: welcomeRotate 12s linear infinite;
        }

        .welcome-network-line::before,
        .welcome-network-line::after {
            content: "";
            position: absolute;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #67e8f9;
            box-shadow: 0 0 12px #67e8f9;
        }

        .welcome-network-line::before {
            top: 15px;
            right: 15px;
        }

        .welcome-network-line::after {
            bottom: 15px;
            left: 15px;
        }

        .welcome-decoration {
            position: absolute;
            z-index: 0;
            border-radius: 50%;
            background: rgba(103, 232, 249, 0.07);
            pointer-events: none;
        }

        .welcome-decoration-one {
            width: 240px;
            height: 240px;
            top: -150px;
            right: 15%;
        }

        .welcome-decoration-two {
            width: 180px;
            height: 180px;
            bottom: -130px;
            left: 35%;
        }

        /* WELCOME ANIMATIONS */

        @keyframes welcomeFadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes welcomeFloat {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-12px);
            }
        }

        @keyframes welcomePulse {
            0%, 100% {
                opacity: 1;
                box-shadow: 0 0 12px #4ade80;
            }
            50% {
                opacity: 0.45;
                box-shadow: 0 0 3px #4ade80;
            }
        }

        @keyframes welcomeTextGlow {
            0%, 100% {
                text-shadow: 0 0 0 transparent;
            }
            50% {
                text-shadow: 0 0 15px rgba(103, 232, 249, 0.45);
            }
        }

        @keyframes welcomeGlow {
            0%, 100% {
                transform: scale(0.9);
                opacity: 0.6;
            }
            50% {
                transform: scale(1.2);
                opacity: 1;
            }
        }

        @keyframes welcomeRotate {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes welcomeHouseFloat {
            0%, 100% {
                transform: translateY(0) scale(1);
            }
            50% {
                transform: translateY(-10px) scale(1.04);
            }
        }

        /* LIGHT THEME */

        html.light-theme body .welcome-hero {
            background: linear-gradient(120deg, #dbeafe, #cffafe, #d1fae5);
            border-color: #bfdbfe;
            box-shadow: 0 12px 30px rgba(37, 99, 235, 0.08);
        }

        html.light-theme body .welcome-hero h2 {
            color: #15304b;
        }

        html.light-theme body .welcome-hero .welcome-label {
            color: #036b83;
        }

        html.light-theme body .welcome-hero p,
        html.light-theme body .welcome-bottom-text {
            color: #425c72;
        }

        html.light-theme body .welcome-highlight {
            color: #087e8b;
        }

        html.light-theme body .welcome-circle {
            border-color: rgba(15, 70, 100, 0.18);
        }

        html.light-theme body .welcome-floating-icon {
            background: rgba(255, 255, 255, 0.55);
            border-color: rgba(15, 70, 100, 0.12);
        }

        /* MOBILE RESPONSIVE */

        @media (max-width: 700px) {
            .dashboard-feature-grid {
                grid-template-columns: 1fr;
            }

            .dashboard-section-heading h2 {
                font-size: 18px;
            }

            .dashboard-form {
                grid-template-columns: 1fr;
            }

            .dashboard-form .full-width {
                grid-column: auto;
            }

            .star-buttons {
                gap: 8px;
            }

            .star-button {
                font-size: 40px;
            }

            .welcome-hero {
                min-height: auto;
                padding: 25px 22px;
                gap: 5px;
            }

            .welcome-hero h2 {
                font-size: 25px;
            }

            .welcome-hero p {
                font-size: 13px;
            }

            .welcome-visual {
                width: 125px;
                min-width: 115px;
                height: 140px;
            }

            .welcome-house {
                font-size: 58px;
            }

            .welcome-circle-one {
                width: 105px;
                height: 105px;
            }

            .welcome-circle-two {
                width: 125px;
                height: 125px;
            }

            .welcome-floating-icon {
                width: 30px;
                height: 30px;
                font-size: 15px;
            }

            .welcome-bottom-text {
                gap: 7px;
                font-size: 10px;
            }

            .welcome-network-line {
                width: 100px;
                height: 100px;
            }
        }

        @media (max-width: 420px) {
            .welcome-hero {
                flex-direction: column;
                align-items: flex-start;
            }

            .welcome-visual {
                align-self: center;
                margin-top: 12px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .welcome-hero *,
            .welcome-hero *::before,
            .welcome-hero *::after {
                animation: none !important;
                transition: none !important;
            }

            .welcome-network-line {
                animation: none;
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
                <span class="sidebar-icon"><i class="bi bi-grid-1x2-fill"></i></span>
                Dashboard
            </a>

            <?php if ($showStreetLights): ?>
                <a href="street_lights.php"
                   class="menu-item <?= $currentPage === 'street_lights.php' ? 'active' : '' ?>">
                    <span class="sidebar-icon"><i class="bi bi-lightbulb-fill"></i></span>
                    Street Lights
                </a>
            <?php endif; ?>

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

        <header class="top-header">

            <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle Sidebar">
                <i class="bi bi-list"></i>
            </button>

            <div>
                <h1>Dashboard</h1>
                <p>Welcome to Smart Village Digital Panchayat</p>
            </div>

            <div class="header-profile">

                <div class="notification">🔔</div>

                <div class="profile-avatar">
                    <?= e(strtoupper(substr($userName, 0, 1))) ?>
                </div>

                <div class="profile-info">
                    <strong><?= e($userName) ?></strong>
                    <span><?= e(ucfirst($userRole)) ?></span>
                </div>

            </div>

        </header>

        <!-- WELCOME HERO -->

        <section class="welcome-section welcome-hero">

            <div class="welcome-content">

                <span class="welcome-label">
                    <span class="welcome-status-dot"></span>
                    SMART VILLAGE MANAGEMENT
                </span>

                <h2>
                    Building a
                    <span class="welcome-highlight">Smart Village</span>
                    Together
                </h2>

                <p>
                    Connecting people, technology and public services
                    for a smarter and better-managed village.
                </p>

                <div class="welcome-bottom-text">
                    <span>🌐 Digital Connectivity</span>
                    <span class="welcome-divider"></span>
                    <span>🏡 Better Community</span>
                </div>

            </div>

            <div class="welcome-visual">

                <div class="welcome-glow"></div>

                <div class="welcome-circle welcome-circle-one"></div>
                <div class="welcome-circle welcome-circle-two"></div>

                <div class="welcome-house">🏡</div>

                <div class="welcome-floating-icon welcome-icon-one">💡</div>
                <div class="welcome-floating-icon welcome-icon-two">🌳</div>
                <div class="welcome-floating-icon welcome-icon-three">📡</div>
                <div class="welcome-floating-icon welcome-icon-four">☀️</div>

                <div class="welcome-network-line"></div>

            </div>

            <div class="welcome-decoration welcome-decoration-one"></div>
            <div class="welcome-decoration welcome-decoration-two"></div>

        </section>

        <!-- LATEST UPDATES -->

        <section class="dashboard-extra-section">

            <div class="dashboard-section-heading">
                <h2>📢 Latest Updates</h2>
                <a href="notices.php" class="dashboard-view-all">View All →</a>
            </div>

            <?php if (!empty($latestNotices)): ?>

                <div class="dashboard-feature-grid">

                    <?php foreach ($latestNotices as $notice): ?>

                        <div class="dashboard-update-card">

                            <div class="dashboard-update-top">

                                <div class="dashboard-update-icon">📢</div>

                                <div>
                                    <h3><?= e($notice["title"]) ?></h3>
                                    <span class="dashboard-tag"><?= e($notice["category"]) ?></span>
                                </div>

                            </div>

                            <p>
                                Published on:
                                <?= e(date("d-m-Y", strtotime($notice["created_at"]))) ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="dashboard-empty-state">
                    No latest updates available.
                </div>

            <?php endif; ?>

        </section>

        <!-- UPCOMING EVENTS -->

        <section class="dashboard-extra-section">

            <div class="dashboard-section-heading">
                <h2>📅 Upcoming Events</h2>
                <span>Village activities and events</span>
            </div>

            <?php if ($isDeveloper): ?>

                <div class="dashboard-admin-panel">

                    <h3>➕ Add New Event</h3>

                    <form method="POST" class="dashboard-form">

                        <input type="hidden" name="action" value="add_event">

                        <input type="text" name="title" placeholder="Event Title" maxlength="150" required>

                        <input type="date" name="event_date" min="<?= date('Y-m-d') ?>" required>

                        <input type="text" name="location" placeholder="Event Location">

                        <textarea name="description" class="full-width" placeholder="Event Description" required></textarea>

                        <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary full-width">
                            Add Event
                        </button>

                    </form>

                </div>

            <?php endif; ?>

            <?php if (!empty($upcomingEvents)): ?>

                <div class="dashboard-feature-grid">

                    <?php foreach ($upcomingEvents as $event): ?>

                        <div class="dashboard-feature-card">

                            <div class="dashboard-feature-icon">📅</div>

                            <div class="dashboard-event-date">
                                <?= e(date("d-m-Y", strtotime($event["event_date"]))) ?>
                            </div>

                            <h3><?= e($event["title"]) ?></h3>

                            <p><?= nl2br(e($event["description"])) ?></p>

                            <?php if (!empty($event["location"])): ?>

                                <div class="dashboard-event-location">
                                    <span class="dashboard-location-icon">📍</span>
                                    <span><?= e($event["location"]) ?></span>
                                </div>

                            <?php endif; ?>

                            <?php if ($isDeveloper): ?>

                                <div class="dashboard-management">

                                    <details class="dashboard-edit-form">

                                        <summary class="btn btn-primary">Edit Event</summary>

                                        <form method="POST" class="dashboard-form">

                                            <input type="hidden" name="action" value="update_event">

                                            <input type="hidden" name="id" value="<?= (int)$event["id"] ?>">

                                            <input type="text" name="title" value="<?= e($event["title"]) ?>" maxlength="150" required>

                                            <input type="date" name="event_date" value="<?= e($event["event_date"]) ?>" required>

                                            <input type="text" name="location" value="<?= e($event["location"]) ?>" placeholder="Event Location">

                                            <textarea name="description" class="full-width" required><?= e($event["description"]) ?></textarea>

                                            <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary full-width">
                                                Update Event
                                            </button>

                                        </form>

                                    </details>

                                    <form method="POST" onsubmit="return confirm('Delete this event?');">

                                        <input type="hidden" name="action" value="delete_event">
                                        <input type="hidden" name="id" value="<?= (int)$event["id"] ?>">

                                        <button type="submit" class="btn btn-danger dashboard-btn dashboard-btn-danger">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="dashboard-empty-state">
                    No upcoming events available.
                </div>

            <?php endif; ?>

        </section>

        <!-- VILLAGE SUGGESTIONS -->

        <section class="dashboard-extra-section">

            <div class="dashboard-section-heading">
                <h2>💡 Village Suggestions</h2>
                <span>Share ideas and improve our village</span>
            </div>

            <div class="dashboard-admin-panel">

                <h3>➕ Submit Your Suggestion</h3>

                <form method="POST" class="dashboard-form">

                    <input type="hidden" name="action" value="add_suggestion">

                    <input type="text" name="title" placeholder="Suggestion Title" maxlength="150" required>

                    <textarea name="description" class="full-width" placeholder="Describe your suggestion..." required></textarea>

                    <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary full-width">
                        Submit Suggestion
                    </button>

                </form>

            </div>

            <?php if (!empty($villageSuggestions)): ?>

                <div class="dashboard-suggestions-list">

                    <?php foreach ($villageSuggestions as $suggestion): ?>

                        <div class="dashboard-feature-card dashboard-suggestion-card">

                            <div class="suggestion-header">

                                <div>

                                    <h3><?= e($suggestion["title"]) ?></h3>

                                    <span class="suggestion-author">
                                        Suggested by: <?= e($suggestion["suggested_by"]) ?>

                                        <?php if ($suggestion["suggested_role"] === "developer"): ?>
                                            <span class="suggestion-developer-label">Developer</span>
                                        <?php endif; ?>

                                    </span>

                                </div>

                                <span class="suggestion-date">
                                    <?= e(date("d-m-Y", strtotime($suggestion["created_at"]))) ?>
                                </span>

                            </div>

                            <p class="suggestion-description">
                                <?= nl2br(e($suggestion["description"])) ?>
                            </p>

                            <div class="suggestion-rating">

                                <strong>
                                    ⭐ <?= number_format((float)$suggestion["average_rating"], 1) ?>/5
                                </strong>

                                <span>
                                    (<?= (int)$suggestion["total_ratings"] ?> ratings)
                                </span>

                            </div>

                            <!-- STAR RATING -->

                            <form method="POST" class="suggestion-rating-form">

                                <input type="hidden" name="action" value="rate_suggestion">

                                <input type="hidden" name="suggestion_id" value="<?= (int)$suggestion["id"] ?>">

                                <input type="hidden" name="rating" class="selected-rating" value="<?= (int)($suggestion["user_rating"] ?? 0) ?>">

                                <div class="star-rating">

                                    <p>Tell Others What You Think</p>

                                    <div class="star-buttons">

                                        <?php for ($star = 1; $star <= 5; $star++): ?>

                                            <button
                                                type="button"
                                                class="star-button <?= (int)($suggestion["user_rating"] ?? 0) >= $star ? 'active' : '' ?>"
                                                data-rating="<?= $star ?>"
                                                aria-label="<?= $star ?> star<?= $star > 1 ? 's' : '' ?>"
                                            >★</button>

                                        <?php endfor; ?>

                                    </div>

                                </div>

                                <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary">
                                    Submit Rating
                                </button>

                            </form>

                            <!-- COMMENTS -->

                            <div class="suggestion-comments">

                                <h4>💬 Comments</h4>

                                <?php if (!empty($suggestion["comments"])): ?>

                                    <?php foreach ($suggestion["comments"] as $comment): ?>

                                        <div class="suggestion-comment">

                                            <div class="suggestion-comment-header">

                                                <strong>
                                                    <?= e($comment["commenter"]) ?>

                                                    <?php if ($comment["commenter_role"] === "developer"): ?>
                                                        <span class="suggestion-developer-label">Developer</span>
                                                    <?php endif; ?>

                                                </strong>

                                                <span>
                                                    <?= e(date("d-m-Y", strtotime($comment["created_at"]))) ?>
                                                </span>

                                            </div>

                                            <p><?= nl2br(e($comment["comment"])) ?></p>

                                        </div>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <p class="suggestion-no-comments">
                                        No comments yet.
                                    </p>

                                <?php endif; ?>

                                <form method="POST" class="suggestion-comment-form">

                                    <input type="hidden" name="action" value="add_comment">

                                    <input type="hidden" name="suggestion_id" value="<?= (int)$suggestion["id"] ?>">

                                    <textarea name="comment" placeholder="Comment on this suggestion..." required></textarea>

                                    <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary">
                                        Post Comment
                                    </button>

                                </form>

                            </div>

                            <!-- DELETE SUGGESTION -->

                            <?php if ($isDeveloper || (int)$suggestion["user_id"] === $userId): ?>

                                <div class="dashboard-management">

                                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this suggestion?');">

                                        <input type="hidden" name="action" value="delete_suggestion">

                                        <input type="hidden" name="id" value="<?= (int)$suggestion["id"] ?>">

                                        <button type="submit" class="btn btn-danger dashboard-btn dashboard-btn-danger">
                                            🗑 Delete Suggestion
                                        </button>

                                    </form>

                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="dashboard-empty-state">
                    No village suggestions available. Be the first to share an idea!
                </div>

            <?php endif; ?>

        </section>

        <!-- VILLAGE HIGHLIGHTS -->

        <section class="dashboard-extra-section">

            <div class="dashboard-section-heading">
                <h2>🌱 Village Highlights</h2>
                <span>Village development and awareness</span>
            </div>

            <?php if ($isDeveloper): ?>

                <div class="dashboard-admin-panel">

                    <h3>➕ Add Village Highlight</h3>

                    <form method="POST" class="dashboard-form">

                        <input type="hidden" name="action" value="add_highlight">

                        <input type="text" name="title" placeholder="Highlight Title" maxlength="150" required>

                        <input type="text" name="icon" placeholder="Icon (Example: 🌱)" value="🌱" maxlength="20">

                        <textarea name="description" class="full-width" placeholder="Highlight Description" required></textarea>

                        <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary full-width">
                            Add Highlight
                        </button>

                    </form>

                </div>

            <?php endif; ?>

            <?php if (!empty($villageHighlights)): ?>

                <div class="dashboard-feature-grid">

                    <?php foreach ($villageHighlights as $highlight): ?>

                        <div class="dashboard-feature-card">

                            <div class="dashboard-feature-icon">
                                <?= e($highlight["icon"]) ?>
                            </div>

                            <h3><?= e($highlight["title"]) ?></h3>

                            <p><?= nl2br(e($highlight["description"])) ?></p>

                            <?php if ($isDeveloper): ?>

                                <div class="dashboard-management">

                                    <details class="dashboard-edit-form">

                                        <summary class="btn btn-primary">Edit Highlight</summary>

                                        <form method="POST" class="dashboard-form">

                                            <input type="hidden" name="action" value="update_highlight">

                                            <input type="hidden" name="id" value="<?= (int)$highlight["id"] ?>">

                                            <input type="text" name="title" value="<?= e($highlight["title"]) ?>" maxlength="150" required>

                                            <input type="text" name="icon" value="<?= e($highlight["icon"]) ?>" maxlength="20">

                                            <textarea name="description" class="full-width" required><?= e($highlight["description"]) ?></textarea>

                                            <button type="submit" class="btn btn-primary dashboard-btn dashboard-btn-primary full-width">
                                                Update Highlight
                                            </button>

                                        </form>

                                    </details>

                                    <form method="POST" onsubmit="return confirm('Delete this highlight?');">

                                        <input type="hidden" name="action" value="delete_highlight">

                                        <input type="hidden" name="id" value="<?= (int)$highlight["id"] ?>">

                                        <button type="submit" class="btn btn-danger dashboard-btn dashboard-btn-danger">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="dashboard-empty-state">
                    No village highlights available.
                </div>

            <?php endif; ?>

        </section>

        <!-- FOOTER -->

        <footer class="dashboard-footer">
            © 2026 Smart Village – IoT Based Digital Panchayat. All Rights Reserved.
        </footer>

    </main>

</div>

<!-- BOOTSTRAP JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<!-- SMART VILLAGE JAVASCRIPT -->

<script src="assets/js/script.js"></script>

<!-- STAR RATING JAVASCRIPT -->

<script>
document.querySelectorAll(".suggestion-rating-form").forEach(function(form) {

    const stars = form.querySelectorAll(".star-button");
    const ratingInput = form.querySelector(".selected-rating");

    let selectedRating = parseInt(ratingInput.value) || 0;

    function updateStars(value) {
        stars.forEach(function(star) {
            const rating = parseInt(star.dataset.rating);
            star.classList.toggle("active", rating <= value);
        });
    }

    stars.forEach(function(star) {

        star.addEventListener("click", function() {
            selectedRating = parseInt(this.dataset.rating);
            ratingInput.value = selectedRating;
            updateStars(selectedRating);
        });

        star.addEventListener("mouseenter", function() {
            updateStars(parseInt(this.dataset.rating));
        });

    });

    const starButtons = form.querySelector(".star-buttons");

    starButtons.addEventListener("mouseleave", function() {
        updateStars(selectedRating);
    });

    form.addEventListener("submit", function(event) {

        if (selectedRating < 1 || selectedRating > 5) {
            event.preventDefault();
            alert("Please select a star rating.");
        }

    });

    updateStars(selectedRating);

});
</script>

</body>
</html>