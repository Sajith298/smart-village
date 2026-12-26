<?php
header("Content-Type: application/json");
require_once "../db.php";

define("ESP32_TOKEN", "SV_GATE_2026_K8mP4xQ9vR2nL7cW5zT1");

if (!hash_equals(ESP32_TOKEN, $_SERVER["HTTP_X_API_TOKEN"] ?? "")) {
    http_response_code(401);
    exit(json_encode(["status"=>"error","message"=>"Unauthorized"]));
}

$id = (int)($_POST["id"] ?? 0);
$result = $_POST["result"] ?? "";

if (!$id || !in_array($result, ["success","timeout","failed"], true)) {
    http_response_code(400);
    exit(json_encode(["status"=>"error","message"=>"Invalid input"]));
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT command, booking_id, status
        FROM gate_commands WHERE id=? FOR UPDATE
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $cmd = $stmt->get_result()->fetch_assoc();

    if (!$cmd || $cmd["status"] !== "processing") {
        throw new Exception("Invalid command");
    }

    $bookingId = (int)$cmd["booking_id"];
    $command = $cmd["command"];

    if ($result === "timeout" && $command !== "OPEN_ENTRY") {
        throw new Exception("Invalid timeout command");
    }

    if ($result === "success") {

        if ($command === "OPEN_ENTRY") {
            $stmt = $conn->prepare("
                SELECT id FROM parking_bookings
                WHERE id=? AND status='opened'
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();

            if (!$stmt->get_result()->fetch_assoc()) {
                throw new Exception("Booking is not opened");
            }

        } elseif ($command === "CLOSE_ENTRY") {

            $stmt = $conn->prepare("
                UPDATE parking_bookings
                SET status='occupied'
                WHERE id=? AND status='opened'
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();

            if (!$stmt->affected_rows) {
                throw new Exception("Booking update failed");
            }

            $stmt = $conn->prepare("
                UPDATE parking_slots
                SET status='occupied'
                WHERE id=(SELECT slot_id FROM parking_bookings WHERE id=?)
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();

        } elseif ($command === "OPEN_EXIT") {

            $stmt = $conn->prepare("
                UPDATE parking_bookings
                SET status='completed', left_at=NOW()
                WHERE id=? AND status='occupied'
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();

            if (!$stmt->affected_rows) {
                throw new Exception("Booking update failed");
            }

            $stmt = $conn->prepare("
                UPDATE parking_slots
                SET status='available'
                WHERE id=(SELECT slot_id FROM parking_bookings WHERE id=?)
            ");
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();

        } else {
            throw new Exception("Unknown command");
        }

    } elseif ($result === "timeout") {

        $stmt = $conn->prepare("
            UPDATE parking_bookings
            SET status='cancelled'
            WHERE id=? AND status='opened'
        ");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();

        if (!$stmt->affected_rows) {
            throw new Exception("Booking update failed");
        }

        $stmt = $conn->prepare("
            UPDATE parking_slots
            SET status='available'
            WHERE id=(SELECT slot_id FROM parking_bookings WHERE id=?)
        ");
        $stmt->bind_param("i", $bookingId);
        $stmt->execute();
    }

    $commandStatus = ($result === "failed") ? "failed" : "completed";

    $stmt = $conn->prepare("
        UPDATE gate_commands
        SET status=?, processed_at=NOW()
        WHERE id=? AND status='processing'
    ");
    $stmt->bind_param("si", $commandStatus, $id);
    $stmt->execute();

    if (!$stmt->affected_rows) {
        throw new Exception("Command update failed");
    }

    $conn->commit();

    echo json_encode([
        "status"=>"success",
        "message"=>"Command updated"
    ]);

} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode([
        "status"=>"error",
        "message"=>$e->getMessage()
    ]);
}
?>