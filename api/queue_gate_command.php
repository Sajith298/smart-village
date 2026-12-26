<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    exit(json_encode(["status"=>"error","message"=>"Login required"]));
}

require_once "../db.php";

$userId = (int)$_SESSION["user_id"];
$bookingId = (int)($_POST["booking_id"] ?? 0);
$command = $_POST["command"] ?? "";

if (!$bookingId || !in_array($command, ["OPEN_ENTRY","CLOSE_ENTRY","OPEN_EXIT"], true)) {
    http_response_code(400);
    exit(json_encode(["status"=>"error","message"=>"Invalid input"]));
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT id, status, expires_at FROM parking_bookings WHERE id=? AND user_id=? FOR UPDATE");
    $stmt->bind_param("ii", $bookingId, $userId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();

    if (!$booking) throw new Exception("Booking not found");

    $allowed = [
        "OPEN_ENTRY" => ["booked"],
        "CLOSE_ENTRY" => ["opened"],
        "OPEN_EXIT" => ["occupied"]
    ];

    if (!in_array($booking["status"], $allowed[$command], true)) {
        throw new Exception("Invalid booking status");
    }

    if ($command === "OPEN_ENTRY" && strtotime($booking["expires_at"]) <= time()) {
        throw new Exception("Booking expired");
    }

    $stmt = $conn->prepare("SELECT id FROM gate_commands WHERE booking_id=? AND status IN ('pending','processing') LIMIT 1");
    $stmt->bind_param("i", $bookingId);
    $stmt->execute();

    if ($stmt->get_result()->num_rows) {
        throw new Exception("A gate command is already pending");
    }

    $stmt = $conn->prepare("INSERT INTO gate_commands (command, booking_id) VALUES (?, ?)");
    $stmt->bind_param("si", $command, $bookingId);
    $stmt->execute();

    if ($command === "OPEN_ENTRY") {
        $stmt = $conn->prepare("UPDATE parking_bookings SET status='opened', gate_opened_at=NOW() WHERE id=?");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();
    }

    $conn->commit();
    echo json_encode(["status"=>"success","message"=>"Gate command queued"]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(["status"=>"error","message"=>$e->getMessage()]);
}