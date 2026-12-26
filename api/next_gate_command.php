<?php
header("Content-Type: application/json");
require_once "../db.php";

define("ESP32_TOKEN", "SV_GATE_2026_K8mP4xQ9vR2nL7cW5zT1");

$token = $_SERVER["HTTP_X_API_TOKEN"] ?? "";
if (!hash_equals(ESP32_TOKEN, $token)) {
    http_response_code(401);
    exit(json_encode(["status" => "error", "message" => "Unauthorized"]));
}

try {
    $conn->begin_transaction();

    $result = $conn->query("
        SELECT id, command, booking_id
        FROM gate_commands
        WHERE status = 'pending'
        ORDER BY id ASC
        LIMIT 1 FOR UPDATE
    ");

    $command = $result->fetch_assoc();

    if (!$command) {
        $conn->commit();
        exit(json_encode(["status" => "success", "command" => null]));
    }

    $stmt = $conn->prepare("
        UPDATE gate_commands SET status = 'processing'
        WHERE id = ?
    ");
    $stmt->bind_param("i", $command["id"]);
    $stmt->execute();

    $conn->commit();

    echo json_encode([
        "status" => "success",
        "id" => (int)$command["id"],
        "command" => $command["command"],
        "booking_id" => (int)$command["booking_id"]
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error"]);
}