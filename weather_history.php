<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

require_once "db.php";

$userName = $_SESSION["user_name"] ?? "User";
$userRole = strtolower(trim($_SESSION["user_role"] ?? "user"));

$currentPage = basename($_SERVER["PHP_SELF"]);

// Date filter
$selectedDate = $_GET["date"] ?? "";

if ($selectedDate !== "") {
    $dateObject = DateTime::createFromFormat("Y-m-d", $selectedDate);

    if (!$dateObject || $dateObject->format("Y-m-d") !== $selectedDate) {
        $selectedDate = "";
    }
}

// Summary values
$averageTemperature = "--";
$maximumTemperature = "--";
$minimumTemperature = "--";

$averageHumidity = "--";
$maximumHumidity = "--";
$minimumHumidity = "--";

$totalRecords = 0;

// Prepare summary query
if ($selectedDate !== "") {

    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            AVG(temperature) AS avg_temp,
            MAX(temperature) AS max_temp,
            MIN(temperature) AS min_temp,
            AVG(humidity) AS avg_humidity,
            MAX(humidity) AS max_humidity,
            MIN(humidity) AS min_humidity
        FROM weather_history
        WHERE DATE(recorded_at) = ?
    ");

    $stmt->bind_param("s", $selectedDate);

} else {

    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            AVG(temperature) AS avg_temp,
            MAX(temperature) AS max_temp,
            MIN(temperature) AS min_temp,
            AVG(humidity) AS avg_humidity,
            MAX(humidity) AS max_humidity,
            MIN(humidity) AS min_humidity
        FROM weather_history
    ");

}

if ($stmt) {

    $stmt->execute();

    $summary = $stmt->get_result()->fetch_assoc();

    if ($summary) {

        $totalRecords = (int)$summary["total"];

        if ($totalRecords > 0) {

            $averageTemperature = number_format((float)$summary["avg_temp"], 1);
            $maximumTemperature = number_format((float)$summary["max_temp"], 1);
            $minimumTemperature = number_format((float)$summary["min_temp"], 1);

            $averageHumidity = number_format((float)$summary["avg_humidity"], 1);
            $maximumHumidity = number_format((float)$summary["max_humidity"], 1);
            $minimumHumidity = number_format((float)$summary["min_humidity"], 1);

        }

    }

    $stmt->close();
}

// Fetch weather records
$history = [];

if ($selectedDate !== "") {

    $stmt = $conn->prepare("
        SELECT id, temperature, humidity, recorded_at
        FROM weather_history
        WHERE DATE(recorded_at) = ?
        ORDER BY recorded_at DESC
        LIMIT 50
    ");

    $stmt->bind_param("s", $selectedDate);

} else {

    $stmt = $conn->prepare("
        SELECT id, temperature, humidity, recorded_at
        FROM weather_history
        ORDER BY recorded_at DESC
        LIMIT 50
    ");

}

if ($stmt) {

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Weather History | Smart Village</title>

<link rel="stylesheet" href="assets/css/dashboard.css">

<style>

.history-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.summary-card {
    background: #172f59;
    border: 1px solid #28518b;
    border-radius: 15px;
    padding: 20px;
}

.summary-card h3 {
    color: #b8d3f5;
    font-size: 13px;
    margin-bottom: 12px;
}

.summary-card .summary-value {
    font-size: 27px;
    font-weight: 700;
    color: #ffffff;
}

.summary-card p {
    color: #9bb8df;
    font-size: 12px;
    margin-top: 10px;
}

.history-filter {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 15px;
    background: #172f59;
    border: 1px solid #28518b;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 25px;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex: 1;
    min-width: 180px;
}

.filter-group label {
    color: #b8d3f5;
    font-size: 13px;
}

.filter-group input {
    padding: 12px;
    border-radius: 8px;
    border: 1px solid #42638f;
    background: #102545;
    color: #ffffff;
    outline: none;
}

.history-btn {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    background: #0879df;
    color: #ffffff;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
}

.history-btn:hover {
    opacity: 0.85;
}

.history-container {
    background: #172f59;
    border: 1px solid #28518b;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 25px;
}

.history-table-wrapper {
    overflow-x: auto;
}

.history-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.history-table th,
.history-table td {
    padding: 15px;
    text-align: left;
    border-bottom: 1px solid #31517c;
    font-size: 13px;
    white-space: nowrap;
}

.history-table th {
    color: #93c5fd;
}

.history-table td {
    color: #e2e8f0;
}

.history-empty {
    text-align: center;
    padding: 35px;
    color: #b8cce8;
}

.history-info {
    background: #142c50;
    border-left: 4px solid #18c5e8;
    padding: 17px;
    margin-bottom: 25px;
    border-radius: 10px;
    color: #c5ddf7;
    font-size: 13px;
    line-height: 1.7;
}

/* Light Theme */

body.light-theme .summary-card,
body.light-theme .history-container,
body.light-theme .history-filter {
    background: #ffffff;
    border-color: #e2e8f0;
}

body.light-theme .summary-card h3,
body.light-theme .history-filter label {
    color: #475569;
}

body.light-theme .summary-card .summary-value {
    color: #0f172a;
}

body.light-theme .summary-card p {
    color: #64748b;
}

body.light-theme .filter-group input {
    background: #f8fafc;
    color: #0f172a;
    border-color: #cbd5e1;
}

body.light-theme .history-table th {
    color: #0369a1;
}

body.light-theme .history-table td {
    color: #334155;
}

body.light-theme .history-table th,
body.light-theme .history-table td {
    border-bottom-color: #e2e8f0;
}

body.light-theme .history-empty {
    color: #475569;
}

body.light-theme .history-info {
    background: #ffffff;
    color: #475569;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #0284c7;
}

/* Responsive */

@media(max-width: 900px) {

    .history-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 600px) {

    .history-summary {
        grid-template-columns: 1fr;
    }

    .history-container {
        padding: 15px;
    }

    .history-filter {
        padding: 15px;
    }

    .filter-group {
        min-width: 100%;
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

            <a href="dashboard.php" class="menu-item">
                <span>▦</span> Dashboard
            </a>

            <?php if ($userRole === "developer"): ?>

            <a href="street_lights.php" class="menu-item">
                <span>💡</span> Street Lights
            </a>

            <?php endif; ?>

            <a href="weather.php" class="menu-item">
                <span>🌤️</span> Weather Monitoring
            </a>

            <a href="parking.php" class="menu-item">
                <span>🅿️</span> Parking Status
            </a>

            <p class="menu-title">PANCHAYAT SERVICES</p>

            <a href="complaints.php" class="menu-item">
                <span>📝</span> Complaints
            </a>

            <a href="notices.php" class="menu-item">
                <span>📢</span> Notices
            </a>

            <a href="emergency.php" class="menu-item">
                <span>🚨</span> Emergency Info
            </a>

            <p class="menu-title">SYSTEM</p>

            <a href="settings.php" class="menu-item">
                <span>⚙️</span> Settings
            </a>

            <a href="profile.php" class="menu-item">
                <span>👤</span> My Profile
            </a>

            <a href="login.php" class="menu-item logout">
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
                <h1>Weather History</h1>
                <p>Temperature and Humidity Records</p>
            </div>

            <div class="header-profile">

                <div class="profile-avatar">
                    <?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?>
                </div>

                <div class="profile-info">

                    <strong>
                        <?= htmlspecialchars($userName) ?>
                    </strong>

                    <span>
                        <?= htmlspecialchars(ucfirst($userRole)) ?>
                    </span>

                </div>

            </div>

        </header>

        <!-- SUMMARY -->

        <div class="section-heading">
            <h2>Weather Summary</h2>
            <span><?= $totalRecords ?> Records</span>
        </div>

        <section class="history-summary">

            <div class="summary-card">
                <h3>Average Temperature</h3>
                <div class="summary-value">
                    <?= $averageTemperature ?> °C
                </div>
                <p>Maximum: <?= $maximumTemperature ?> °C</p>
                <p>Minimum: <?= $minimumTemperature ?> °C</p>
            </div>

            <div class="summary-card">
                <h3>Average Humidity</h3>
                <div class="summary-value">
                    <?= $averageHumidity ?> %
                </div>
                <p>Maximum: <?= $maximumHumidity ?> %</p>
                <p>Minimum: <?= $minimumHumidity ?> %</p>
            </div>

            <div class="summary-card">
                <h3>Total Readings</h3>
                <div class="summary-value">
                    <?= $totalRecords ?>
                </div>
                <p>Available database records</p>
            </div>

        </section>

        <!-- DATE FILTER -->

        <div class="section-heading">
            <h2>Filter Weather Records</h2>
        </div>

        <form method="GET" class="history-filter">

            <div class="filter-group">

                <label for="date">Select Date</label>

                <input
                    type="date"
                    id="date"
                    name="date"
                    value="<?= htmlspecialchars($selectedDate) ?>"
                >

            </div>

            <button type="submit" class="history-btn">
                Apply Filter
            </button>

            <a href="weather_history.php" class="history-btn">
                ↻ Refresh / Reset
            </a>

        </form>

        <!-- WEATHER RECORDS -->

        <section class="history-container">

            <div class="section-heading">
                <h2>📊 Weather Records</h2>
                <span>Latest 50 readings</span>
            </div>

            <?php if (count($history) > 0): ?>

            <div class="history-table-wrapper">

                <table class="history-table">

                    <thead>

                        <tr>
                            <th>Record ID</th>
                            <th>Temperature</th>
                            <th>Humidity</th>
                            <th>Date & Time</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($history as $record): ?>

                        <tr>

                            <td>
                                #<?= (int)$record["id"] ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($record["temperature"]) ?> °C
                            </td>

                            <td>
                                <?= htmlspecialchars($record["humidity"]) ?> %
                            </td>

                            <td>
                                <?= htmlspecialchars($record["recorded_at"]) ?>
                            </td>

                        </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <?php else: ?>

            <div class="history-empty">

                <div style="font-size:40px;">🌤️</div>

                <h3>No Weather Records Available</h3>

                <p>
                    <?php if ($selectedDate !== ""): ?>

                        No readings found for the selected date.

                    <?php else: ?>

                        Weather readings will appear here after
                        ESP32 and DHT22 integration.

                    <?php endif; ?>
                </p>

            </div>

            <?php endif; ?>

        </section>

        <div class="history-info">

            <strong>Information:</strong>

            This page displays weather readings stored in the
            database. Summary values are calculated from all
            matching records. The table displays the latest
            50 matching readings.

        </div>

        <footer class="dashboard-footer">

            © 2026 Smart Village – IoT Based Digital Panchayat.
            All Rights Reserved.

        </footer>

    </main>

</div>

<script src="assets/js/script.js"></script>

</body>
</html>