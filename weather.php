<?php
date_default_timezone_set("Asia/Kolkata");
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
$showStreetLights = $isDeveloper;

if (!$showStreetLights) {
    $stmt = $conn->prepare("
        SELECT id FROM street_light_permissions
        WHERE user_id = ? AND permission_status = 'granted'
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $showStreetLights = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    }
}

$currentPage = basename($_SERVER["PHP_SELF"]);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// LATEST WEATHER DATA
$weather = null;

$stmt = $conn->prepare("
    SELECT temperature, humidity, rain_status, recorded_at
    FROM weather_history
    ORDER BY id DESC
    LIMIT 1
");

if ($stmt) {
    $stmt->execute();
    $weather = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$hasWeatherData = !empty($weather);

$isLive = $hasWeatherData &&
    (time() - strtotime($weather["recorded_at"]) >= 0) &&
    (time() - strtotime($weather["recorded_at"]) <= 30);

$temperature = $hasWeatherData
    ? number_format((float)$weather["temperature"], 1)
    : "--";

$humidity = $hasWeatherData
    ? number_format((float)$weather["humidity"], 1)
    : "--";

$rainStatus = $hasWeatherData
    ? strtolower(trim($weather["rain_status"]))
    : "unknown";

$isRaining = ($rainStatus === "detected");

$rainDisplay = !$hasWeatherData
    ? "--"
    : ($isRaining ? "Detected" : "Dry");

$weatherTime = $hasWeatherData
    ? date("d M Y, h:i:s A", strtotime($weather["recorded_at"]))
    : "No records available";

$mainStatus = $isLive ? "Live" : ($hasWeatherData ? "Offline" : "Pending");
$statusIcon = $isLive ? "bi-broadcast" : "bi-clock";
$statusColor = $isLive ? "#4ade80" : "#fbbf24";

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Weather Monitoring | Smart Village</title>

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
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="assets/css/dashboard.css">

<style>

:root {
    --weather-card: #111c2e;
    --weather-border: #26364d;
    --weather-text: #e5edf8;
    --weather-muted: #9aaac0;
    --weather-hover: #1c2b40;
    --weather-primary: #3b82f6;
    --weather-cyan: #22d3ee;
}

html.light-theme body {
    --weather-card: #ffffff;
    --weather-border: #e2e8f0;
    --weather-text: #1e293b;
    --weather-muted: #64748b;
    --weather-hover: #f1f5f9;
    --weather-primary: #2563eb;
    --weather-cyan: #0891b2;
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
    transition: .25s ease;
    background: rgba(255,255,255,.08);
}

.sidebar a[href="dashboard.php"] .sidebar-icon {
    color: #60a5fa;
    background: rgba(59,130,246,.18);
}

.sidebar a[href="street_lights.php"] .sidebar-icon {
    color: #facc15;
    background: rgba(250,204,21,.18);
}

.sidebar a[href="weather.php"] .sidebar-icon {
    color: #38bdf8;
    background: rgba(14,165,233,.18);
}

.sidebar a[href="parking.php"] .sidebar-icon {
    color: #c084fc;
    background: rgba(168,85,247,.18);
}

.sidebar a[href="complaints.php"] .sidebar-icon {
    color: #fb923c;
    background: rgba(249,115,22,.18);
}

.sidebar a[href="notices.php"] .sidebar-icon {
    color: #facc15;
    background: rgba(234,179,8,.18);
}

.sidebar a[href="emergency.php"] .sidebar-icon {
    color: #f87171;
    background: rgba(239,68,68,.18);
}

.sidebar a[href="settings.php"] .sidebar-icon {
    color: #94a3b8;
    background: rgba(148,163,184,.18);
}

.sidebar a[href="profile.php"] .sidebar-icon {
    color: #4ade80;
    background: rgba(34,197,94,.18);
}

.sidebar a.logout .sidebar-icon {
    color: #f87171;
    background: rgba(239,68,68,.18);
}

.sidebar .menu-item:hover .sidebar-icon {
    transform: scale(1.08);
}

.sidebar .menu-item.active .sidebar-icon {
    background: rgba(59,130,246,.25);
    box-shadow: 0 0 12px rgba(59,130,246,.15);
}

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
    color: #64748b;
    background: #e2e8f0;
}

html.light-theme body .sidebar a[href="profile.php"] .sidebar-icon {
    color: #16a34a;
    background: #dcfce7;
}

html.light-theme body .sidebar a.logout .sidebar-icon {
    color: #dc2626;
    background: #fee2e2;
}

/* HERO */

.weather-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    min-height: 190px;
    padding: 30px 35px;
    margin-bottom: 28px;
    overflow: hidden;
    border-radius: 18px;
    border: 1px solid rgba(96,165,250,.25);
    background: linear-gradient(120deg,#10243b,#17466a,#087e8b);
    color: #ffffff;
}

.weather-hero-content {
    position: relative;
    z-index: 2;
    max-width: 650px;
}

.weather-hero-label {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: #a5f3fc;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.7px;
    margin-bottom: 13px;
}

.weather-hero-label i {
    font-size: 16px;
}

.weather-hero h2 {
    color: #ffffff;
    font-size: clamp(24px,3vw,34px);
    font-weight: 800;
    margin: 0 0 10px;
}

.weather-hero p {
    color: #d2e4f2;
    font-size: 13px;
    line-height: 1.8;
    margin: 0;
    max-width: 600px;
}

.weather-hero-visual {
    position: relative;
    z-index: 1;
    width: 150px;
    min-width: 130px;
    height: 140px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.weather-hero-visual i {
    font-size: 85px;
    color: #dffaff;
    filter: drop-shadow(0 8px 15px rgba(0,0,0,.2));
    animation: weatherFloat 3s ease-in-out infinite;
}

.weather-hero-decoration {
    position: absolute;
    width: 200px;
    height: 200px;
    right: 15%;
    top: -130px;
    border-radius: 50%;
    background: rgba(103,232,249,.10);
}

@keyframes weatherFloat {
    0%,100% { transform: translateY(0); }
    50% { transform: translateY(-10px); }
}

/* SECTIONS */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.section-heading h2 {
    font-size: 19px;
    font-weight: 700;
    color: var(--weather-text);
    margin: 0;
}

.section-heading span {
    color: var(--weather-muted);
    font-size: 12px;
}

.weather-section {
    margin-top: 28px;
    margin-bottom: 28px;
}

/* WEATHER CARDS */

.weather-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 18px;
}

.weather-card {
    position: relative;
    overflow: hidden;
    padding: 23px;
    min-width: 0;
    border-radius: 15px;
    border: 1px solid var(--weather-border);
    background: var(--weather-card);
    color: var(--weather-text);
    transition: transform .25s ease,box-shadow .25s ease;
}

.weather-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(0,0,0,.10);
}

.weather-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 22px;
}

.weather-icon-box {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: var(--weather-hover);
    color: var(--weather-cyan);
    font-size: 24px;
}

.weather-label {
    display: block;
    color: var(--weather-muted);
    font-size: 13px;
    font-weight: 600;
}

.weather-value {
    color: var(--weather-text);
    font-size: 34px;
    font-weight: 800;
    margin: 10px 0;
}

.weather-unit {
    color: var(--weather-cyan);
    font-size: 18px;
    font-weight: 600;
}

.weather-card p {
    color: var(--weather-muted);
    font-size: 12px;
    line-height: 1.6;
    margin: 0;
}

/* STATUS */

.weather-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 11px;
    border-radius: 30px;
    background: rgba(245,158,11,.14);
    color: #fbbf24;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.weather-status.live {
    background: rgba(34,197,94,.14);
    color: #4ade80;
}

.weather-status.offline {
    background: rgba(245,158,11,.14);
    color: #fbbf24;
}

/* INFO */

.weather-data-info {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 20px;
    border: 1px solid var(--weather-border);
    border-radius: 14px;
    background: var(--weather-card);
    margin-top: 22px;
}

.weather-info-icon {
    width: 42px;
    height: 42px;
    min-width: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: rgba(34,211,238,.12);
    color: var(--weather-cyan);
    font-size: 20px;
}

.weather-data-info h3 {
    color: var(--weather-text);
    font-size: 14px;
    font-weight: 700;
    margin: 0 0 8px;
}

.weather-data-info p {
    color: var(--weather-muted);
    font-size: 12px;
    line-height: 1.8;
    margin: 0;
}

/* ALERTS */

.weather-alert-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 16px;
}

.weather-alert-card {
    padding: 20px;
    border-radius: 14px;
    border: 1px solid var(--weather-border);
    background: var(--weather-card);
    color: var(--weather-text);
}

.weather-alert-heading {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 12px;
}

.weather-alert-icon {
    width: 40px;
    height: 40px;
    min-width: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--weather-hover);
    color: var(--weather-cyan);
    font-size: 19px;
}

.weather-alert-card h3 {
    color: var(--weather-text);
    font-size: 14px;
    font-weight: 700;
    margin: 0;
}

.weather-alert-card p {
    color: var(--weather-muted);
    font-size: 12px;
    line-height: 1.7;
    margin: 0 0 14px;
}

/* SAFETY TIPS */

.weather-tips-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 17px;
}

.weather-tip-card {
    padding: 21px;
    border-radius: 14px;
    border: 1px solid var(--weather-border);
    background: var(--weather-card);
    color: var(--weather-text);
    transition: transform .25s ease;
}

.weather-tip-card:hover {
    transform: translateY(-4px);
}

.weather-tip-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--weather-hover);
    color: var(--weather-cyan);
    font-size: 23px;
    margin-bottom: 15px;
}

.weather-tip-card h3 {
    color: var(--weather-text);
    font-size: 14px;
    font-weight: 700;
    margin-bottom: 10px;
}

.weather-tip-card p {
    color: var(--weather-muted);
    font-size: 12px;
    line-height: 1.8;
    min-height: 65px;
    margin-bottom: 15px;
}

.tip-language-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.tip-language-buttons button {
    padding: 7px 12px;
    border: 1px solid var(--weather-border);
    border-radius: 7px;
    background: transparent;
    color: var(--weather-muted);
    font-size: 11px;
    cursor: pointer;
    transition: .2s;
}

.tip-language-buttons button:hover {
    background: var(--weather-hover);
}

.tip-language-buttons button.active {
    background: var(--weather-primary);
    border-color: var(--weather-primary);
    color: #ffffff;
}

/* HISTORY */

.weather-history-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    padding: 20px;
    border: 1px solid var(--weather-border);
    border-radius: 14px;
    background: var(--weather-card);
}

.weather-history-info {
    display: flex;
    align-items: center;
    gap: 13px;
}

.weather-history-icon {
    width: 45px;
    height: 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--weather-hover);
    color: var(--weather-cyan);
    font-size: 21px;
}

.weather-history-info h3 {
    color: var(--weather-text);
    font-size: 14px;
    margin: 0 0 5px;
}

.weather-history-info p {
    color: var(--weather-muted);
    font-size: 12px;
    margin: 0;
}

.history-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 17px;
    background: var(--weather-primary);
    color: #ffffff;
    border-radius: 8px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    transition: .2s;
}

.history-link:hover {
    opacity: .85;
    color: #ffffff;
    transform: translateY(-2px);
}

/* NOTE */

.weather-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 17px;
    margin: 25px 0;
    border: 1px solid rgba(34,211,238,.2);
    border-left: 4px solid var(--weather-cyan);
    border-radius: 12px;
    background: var(--weather-card);
    color: var(--weather-muted);
    font-size: 12px;
    line-height: 1.8;
}

.weather-note i {
    color: var(--weather-cyan);
    font-size: 19px;
    min-width: 19px;
}

.weather-note strong {
    color: var(--weather-text);
}

/* LIGHT THEME */

html.light-theme body .weather-hero {
    background: linear-gradient(120deg,#dbeafe,#cffafe,#d1fae5);
    border-color: #bfdbfe;
}

html.light-theme body .weather-hero h2 {
    color: #15304b;
}

html.light-theme body .weather-hero-label {
    color: #036b83;
}

html.light-theme body .weather-hero p {
    color: #425c72;
}

html.light-theme body .weather-hero-visual i {
    color: #087e8b;
}

/* RESPONSIVE */

@media (max-width: 1000px) {
    .weather-grid,
    .weather-tips-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media (max-width: 700px) {
    .weather-grid,
    .weather-tips-grid,
    .weather-alert-grid {
        grid-template-columns: 1fr;
    }

    .weather-hero {
        padding: 23px;
        min-height: auto;
    }

    .weather-hero h2 {
        font-size: 24px;
    }

    .weather-hero-visual {
        width: 90px;
        min-width: 80px;
    }

    .weather-hero-visual i {
        font-size: 55px;
    }

    .weather-card,
    .weather-tip-card,
    .weather-alert-card {
        padding: 18px;
    }

    .section-heading h2 {
        font-size: 17px;
    }

    .weather-value {
        font-size: 30px;
    }
}

@media (max-width: 420px) {
    .weather-hero {
        flex-direction: column;
        align-items: flex-start;
    }

    .weather-hero-visual {
        align-self: center;
        height: 80px;
    }

    .weather-history-card {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (prefers-reduced-motion: reduce) {
    .weather-hero-visual i,
    .weather-card,
    .weather-tip-card {
        animation: none !important;
        transition: none !important;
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

        <button class="menu-toggle" id="menuToggle" type="button">
            <i class="bi bi-list"></i>
        </button>

        <div>
            <h1>Weather Monitoring</h1>
            <p>Smart Village Weather Monitoring System</p>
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
                <span><?= e(ucfirst($userRole)) ?></span>
            </div>

        </div>

    </header>

    <!-- HERO -->

    <section class="weather-hero">

        <div class="weather-hero-content">

            <span class="weather-hero-label">
                <i class="bi bi-activity"></i>
                SMART VILLAGE IOT SYSTEM
            </span>

            <h2>Weather Monitoring</h2>

            <p>
                Monitor village temperature and humidity and detect
                rain using the Smart Village weather monitoring system.
                Get weather alerts and useful safety information.
            </p>

        </div>

        <div class="weather-hero-visual">
            <i class="bi bi-cloud-sun-fill"></i>
        </div>

        <div class="weather-hero-decoration"></div>

    </section>

    <!-- WEATHER OVERVIEW -->

    <section class="weather-section">

        <div class="section-heading">
            <h2>
                <i class="bi bi-cloud-sun me-2"></i>
                Weather Overview
            </h2>
            <span>Live Monitoring</span>
        </div>

        <div class="weather-grid">

            <!-- TEMPERATURE -->

            <div class="weather-card">

                <div class="weather-card-header">

                    <div class="weather-icon-box">
                        <i class="bi bi-thermometer-half"></i>
                    </div>

                    <span class="weather-status <?= $isLive ? 'live' : 'offline' ?>">
                        <i class="bi <?= $hasWeatherData ? $statusIcon : 'bi-clock' ?>"></i>
                        <?= e($mainStatus) ?>
                    </span>

                </div>

                <span class="weather-label">Temperature</span>

                <h2 class="weather-value">
                    <?= e($temperature) ?>
                    <span class="weather-unit">°C</span>
                </h2>

                <p>Current village temperature</p>

            </div>

            <!-- HUMIDITY -->

            <div class="weather-card">

                <div class="weather-card-header">

                    <div class="weather-icon-box">
                        <i class="bi bi-droplet-half"></i>
                    </div>

                    <span class="weather-status <?= $isLive ? 'live' : 'offline' ?>">
                        <i class="bi <?= $hasWeatherData ? $statusIcon : 'bi-clock' ?>"></i>
                        <?= e($mainStatus) ?>
                    </span>

                </div>

                <span class="weather-label">Humidity</span>

                <h2 class="weather-value">
                    <?= e($humidity) ?>
                    <span class="weather-unit">%</span>
                </h2>

                <p>Current air humidity level</p>

            </div>

            <!-- RAIN -->

            <div class="weather-card">

                <div class="weather-card-header">

                    <div class="weather-icon-box">
                        <i class="bi bi-cloud-rain-fill"></i>
                    </div>

                    <span class="weather-status <?= $isLive ? 'live' : 'offline' ?>">
                        <i class="bi <?= $hasWeatherData ? $statusIcon : 'bi-clock' ?>"></i>
                        <?= e($mainStatus) ?>
                    </span>

                </div>

                <span class="weather-label">Rain Detection</span>

                <h2 class="weather-value" style="font-size:25px;">
                    <?= e($rainDisplay) ?>
                </h2>

                <p>Current rain detection status</p>

            </div>

        </div>

    </section>

    <!-- DATA AVAILABILITY -->

    <div class="weather-data-info">

        <div class="weather-info-icon">
            <i class="bi bi-wifi"></i>
        </div>

        <div>

            <h3>Weather Data Availability</h3>

            <p>
                <?php if ($hasWeatherData): ?>

                    <?php if ($isLive): ?>
                        <strong style="color:#4ade80;">ESP32 Connected</strong>.
                    <?php else: ?>
                        <strong style="color:#fbbf24;">Last recorded data</strong>.
                    <?php endif; ?>

                    Temperature, humidity and rain sensor readings
                    are available from the ESP32 device.

                    <br>
                    Last Updated:
                    <strong><?= e($weatherTime) ?></strong>

                <?php else: ?>

                    No weather records found. Waiting for ESP32 sensor data.

                <?php endif; ?>
            </p>

        </div>

    </div>

    <!-- WEATHER ALERTS -->

    <section class="weather-section">

        <div class="section-heading">
            <h2>
                <i class="bi bi-exclamation-triangle me-2"></i>
                Weather Alerts
            </h2>

            <span>Weather Safety Notifications</span>
        </div>

        <div class="weather-alert-grid">

            <!-- TEMPERATURE -->

            <div class="weather-alert-card">

                <div class="weather-alert-heading">
                    <div class="weather-alert-icon">
                        <i class="bi bi-thermometer-high"></i>
                    </div>
                    <h3>Temperature Alert</h3>
                </div>

                <p>
                    <?php if ($hasWeatherData): ?>
                        Current temperature is <?= e($temperature) ?> °C.
                        This is the latest reading received from the DHT22 sensor.
                    <?php else: ?>
                        Waiting for temperature readings from the weather sensor.
                    <?php endif; ?>
                </p>

                <span class="weather-status <?= $hasWeatherData ? ($isLive ? 'live' : 'offline') : '' ?>">
                    <?= $hasWeatherData ? ($isLive ? 'Data Available' : 'Last Data') : 'Waiting for Data' ?>
                </span>

            </div>

            <!-- HUMIDITY -->

            <div class="weather-alert-card">

                <div class="weather-alert-heading">
                    <div class="weather-alert-icon">
                        <i class="bi bi-droplet"></i>
                    </div>
                    <h3>Humidity Alert</h3>
                </div>

                <p>
                    <?php if ($hasWeatherData): ?>
                        Current humidity is <?= e($humidity) ?>%.
                        This reading is received from the DHT22 sensor.
                    <?php else: ?>
                        Waiting for humidity readings from the weather sensor.
                    <?php endif; ?>
                </p>

                <span class="weather-status <?= $hasWeatherData ? ($isLive ? 'live' : 'offline') : '' ?>">
                    <?= $hasWeatherData ? ($isLive ? 'Data Available' : 'Last Data') : 'Waiting for Data' ?>
                </span>

            </div>

            <!-- RAIN -->

            <div class="weather-alert-card">

                <div class="weather-alert-heading">
                    <div class="weather-alert-icon">
                        <i class="bi bi-cloud-rain"></i>
                    </div>
                    <h3>Rain Alert</h3>
                </div>

                <p>
                    <?php if ($hasWeatherData): ?>

                        <?= $isRaining
                            ? 'Rain detected by the rain sensor. Take necessary precautions.'
                            : 'No rain detected by the rain sensor.' ?>

                    <?php else: ?>

                        Waiting for rain sensor data.

                    <?php endif; ?>
                </p>

                <span class="weather-status <?= $hasWeatherData ? ($isRaining ? '' : 'live') : '' ?>">
                    <?= $hasWeatherData ? ($isRaining ? 'Rain Detected' : 'No Rain') : 'Waiting for Data' ?>
                </span>

            </div>

            <!-- SAFETY -->

            <div class="weather-alert-card">

                <div class="weather-alert-heading">
                    <div class="weather-alert-icon">
                        <i class="bi bi-shield-exclamation"></i>
                    </div>
                    <h3>Weather Safety Alert</h3>
                </div>

                <p>
                    <?= $hasWeatherData
                        ? 'Latest sensor data received successfully. Follow official weather warnings and safety instructions.'
                        : 'Weather safety information will be updated after sensor data is received.' ?>
                </p>

                <span class="weather-status <?= $hasWeatherData ? ($isLive ? 'live' : 'offline') : '' ?>">
                    <?= $hasWeatherData ? ($isLive ? 'System Updated' : 'Last Data') : 'Waiting for Data' ?>
                </span>

            </div>

        </div>

    </section>

    <!-- WEATHER SAFETY TIPS -->

    <section class="weather-section">

        <div class="section-heading">
            <h2>
                <i class="bi bi-shield-check me-2"></i>
                Weather Safety Tips
            </h2>

            <span>Useful Information</span>
        </div>

        <div class="weather-tips-grid">

            <div class="weather-tip-card">

                <div class="weather-tip-icon">
                    <i class="bi bi-sun-fill"></i>
                </div>

                <h3 class="tip-title">Hot Weather Safety</h3>

                <p class="tip-description">
                    Drink plenty of water.
                    Avoid direct sunlight during afternoon.
                    Use an umbrella when going outside.
                </p>

                <div class="tip-language-buttons">

                    <button type="button" class="active"
                        onclick="changeTipLanguage(this,'en')">
                        English
                    </button>

                    <button type="button"
                        onclick="changeTipLanguage(this,'ml')">
                        Malayalam
                    </button>

                </div>

            </div>

            <div class="weather-tip-card">

                <div class="weather-tip-icon">
                    <i class="bi bi-cloud-rain-fill"></i>
                </div>

                <h3 class="tip-title">Rainy Weather Safety</h3>

                <p class="tip-description">
                    Stay in a safe place during heavy rain.
                    Avoid flooded roads.
                    Stay away from electrical lines.
                </p>

                <div class="tip-language-buttons">

                    <button type="button" class="active"
                        onclick="changeTipLanguage(this,'en')">
                        English
                    </button>

                    <button type="button"
                        onclick="changeTipLanguage(this,'ml')">
                        Malayalam
                    </button>

                </div>

            </div>

            <div class="weather-tip-card">

                <div class="weather-tip-icon">
                    <i class="bi bi-lightning-charge-fill"></i>
                </div>

                <h3 class="tip-title">Lightning Safety</h3>

                <p class="tip-description">
                    Stay indoors during thunderstorms.
                    Do not take shelter under trees.
                    Avoid open areas during lightning.
                </p>

                <div class="tip-language-buttons">

                    <button type="button" class="active"
                        onclick="changeTipLanguage(this,'en')">
                        English
                    </button>

                    <button type="button"
                        onclick="changeTipLanguage(this,'ml')">
                        Malayalam
                    </button>

                </div>

            </div>

            <div class="weather-tip-card">

                <div class="weather-tip-icon">
                    <i class="bi bi-water"></i>
                </div>

                <h3 class="tip-title">Flood Safety</h3>

                <p class="tip-description">
                    Avoid walking or driving through floodwater.
                    Stay away from flooded areas.
                    Follow official safety instructions.
                </p>

                <div class="tip-language-buttons">

                    <button type="button" class="active"
                        onclick="changeTipLanguage(this,'en')">
                        English
                    </button>

                    <button type="button"
                        onclick="changeTipLanguage(this,'ml')">
                        Malayalam
                    </button>

                </div>

            </div>

            <div class="weather-tip-card">

                <div class="weather-tip-icon">
                    <i class="bi bi-moisture"></i>
                </div>

                <h3 class="tip-title">High Humidity Safety</h3>

                <p class="tip-description">
                    Drink sufficient water.
                    Wear light and comfortable clothing.
                    Maintain proper ventilation at home.
                </p>

                <div class="tip-language-buttons">

                    <button type="button" class="active"
                        onclick="changeTipLanguage(this,'en')">
                        English
                    </button>

                    <button type="button"
                        onclick="changeTipLanguage(this,'ml')">
                        Malayalam
                    </button>

                </div>

            </div>

        </div>

    </section>

    <!-- WEATHER HISTORY -->

    <section class="weather-section">

        <div class="section-heading">
            <h2>
                <i class="bi bi-clock-history me-2"></i>
                Weather History
            </h2>

            <span>Previous Weather Records</span>
        </div>

        <div class="weather-history-card">

            <div class="weather-history-info">

                <div class="weather-history-icon">
                    <i class="bi bi-bar-chart-line-fill"></i>
                </div>

                <div>
                    <h3>Weather History Records</h3>
                    <p>View previously recorded weather information.</p>
                </div>

            </div>

            <a href="weather_history.php" class="history-link">
                View History
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>

    </section>

    <!-- INFORMATION NOTE -->

    <div class="weather-note">

        <i class="bi bi-info-circle-fill"></i>

        <div>
            <strong>Important:</strong>

            Live weather values are received from the ESP32 weather
            monitoring system using the DHT22 and rain sensor.
            Rain detection indicates the sensor's current detection status.
            Weather alerts are informational and do not represent
            official weather forecasts.
        </div>

    </div>

    <footer class="dashboard-footer">
        © 2026 Smart Village – IoT Based Digital Panchayat.
        All Rights Reserved.
    </footer>

</main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/script.js"></script>

<!-- WEATHER SAFETY LANGUAGE SCRIPT -->

<script>

const weatherTips = {

    en: [
        {
            title: "Hot Weather Safety",
            description: "Drink plenty of water. Avoid direct sunlight during afternoon. Use an umbrella when going outside."
        },
        {
            title: "Rainy Weather Safety",
            description: "Stay in a safe place during heavy rain. Avoid flooded roads. Stay away from electrical lines."
        },
        {
            title: "Lightning Safety",
            description: "Stay indoors during thunderstorms. Do not take shelter under trees. Avoid open areas during lightning."
        },
        {
            title: "Flood Safety",
            description: "Avoid walking or driving through floodwater. Stay away from flooded areas. Follow official safety instructions."
        },
        {
            title: "High Humidity Safety",
            description: "Drink sufficient water. Wear light and comfortable clothing. Maintain proper ventilation at home."
        }
    ],

    ml: [
        {
            title: "ചൂടുള്ള കാലാവസ്ഥയിലെ സുരക്ഷ",
            description: "ധാരാളം വെള്ളം കുടിക്കുക. ഉച്ചസമയത്തെ നേരിട്ടുള്ള വെയിൽ ഒഴിവാക്കുക. പുറത്തുപോകുമ്പോൾ കുട ഉപയോഗിക്കുക."
        },
        {
            title: "മഴക്കാല സുരക്ഷ",
            description: "കനത്ത മഴയുള്ളപ്പോൾ സുരക്ഷിതമായ സ്ഥലത്ത് നിൽക്കുക. വെള്ളക്കെട്ടുള്ള റോഡുകൾ ഒഴിവാക്കുക. വൈദ്യുതി ലൈനുകളിൽ നിന്ന് അകന്നുനിൽക്കുക."
        },
        {
            title: "ഇടിമിന്നൽ സുരക്ഷ",
            description: "ഇടിമിന്നലുള്ളപ്പോൾ വീടിനുള്ളിൽ കഴിയുക. മരങ്ങളുടെ ചുവട്ടിൽ അഭയം തേടരുത്. തുറസ്സായ സ്ഥലങ്ങൾ ഒഴിവാക്കുക."
        },
        {
            title: "വെള്ളപ്പൊക്ക സുരക്ഷ",
            description: "വെള്ളപ്പൊക്കത്തിലൂടെ നടക്കുകയോ വാഹനമോടിക്കുകയോ ചെയ്യരുത്. വെള്ളം കയറിയ പ്രദേശങ്ങളിൽ നിന്ന് അകന്നുനിൽക്കുക. ഔദ്യോഗിക സുരക്ഷാ നിർദേശങ്ങൾ പാലിക്കുക."
        },
        {
            title: "ഉയർന്ന ഈർപ്പം: സുരക്ഷാ നിർദേശങ്ങൾ",
            description: "ആവശ്യത്തിന് വെള്ളം കുടിക്കുക. ഇളം നിറത്തിലുള്ളതും സുഖകരവുമായ വസ്ത്രങ്ങൾ ധരിക്കുക. വീട്ടിൽ ശരിയായ വായുസഞ്ചാരം ഉറപ്പാക്കുക."
        }
    ]

};

function changeTipLanguage(button, language) {

    const card = button.closest(".weather-tip-card");

    const cards = Array.from(
        document.querySelectorAll(".weather-tip-card")
    );

    const index = cards.indexOf(card);

    if (
        index === -1 ||
        !weatherTips[language] ||
        !weatherTips[language][index]
    ) {
        return;
    }

    const tip = weatherTips[language][index];

    card.querySelector(".tip-title").textContent = tip.title;
    card.querySelector(".tip-description").textContent = tip.description;

    card.querySelectorAll(".tip-language-buttons button")
        .forEach(function(btn) {
            btn.classList.remove("active");
        });

    button.classList.add("active");
}

// AUTO REFRESH EVERY 10 SECONDS

setTimeout(function () {
    location.reload();
}, 10000);

</script>

</body>
</html>