<?php

header("Content-Type: application/json");

require_once "../db.php";

// Accept POST request only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => "error",
        "message" => "POST request required"
    ]);

    exit();
}

// Get sensor values
$temperature = $_POST["temperature"] ?? null;
$humidity = $_POST["humidity"] ?? null;
$rainStatus = $_POST["rain_status"] ?? null;

// Validate values
if (
    !is_numeric($temperature) ||
    !is_numeric($humidity) ||
    !in_array($rainStatus, ["Detected", "Dry"], true)
) {
    http_response_code(400);

    echo json_encode([
        "status" => "error",
        "message" => "Invalid sensor data"
    ]);

    exit();
}

// Insert data into database
$sql = "INSERT INTO weather_history
        (temperature, humidity, rain_status)
        VALUES (?, ?, ?)";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => "error",
        "message" => "Database query preparation failed"
    ]);

    exit();
}

$temp = (float) $temperature;
$humid = (float) $humidity;

$stmt->bind_param("dds", $temp, $humid, $rainStatus);

if ($stmt->execute()) {

    echo json_encode([
        "status" => "success",
        "message" => "Weather data saved successfully",
        "temperature" => $temp,
        "humidity" => $humid,
        "rain_status" => $rainStatus
    ]);

} else {

    http_response_code(500);

    echo json_encode([
        "status" => "error",
        "message" => "Failed to save weather data"
    ]);

}

$stmt->close();
$conn->close();

?>