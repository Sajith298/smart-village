<?php

session_start();

header("Content-Type: application/json");

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Please login first."
    ]);
    exit();
}

require_once "db.php";

$userId = (int) $_SESSION["user_id"];
$action = $_POST["action"] ?? $_GET["action"] ?? "";

// Automatically expire bookings after 30 minutes
function expireBookings($conn)
{
    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("
            SELECT id, slot_id
            FROM parking_bookings
            WHERE status = 'booked'
            AND expires_at <= NOW()
            FOR UPDATE
        ");

        $stmt->execute();
        $result = $stmt->get_result();

        while ($booking = $result->fetch_assoc()) {

            $updateBooking = $conn->prepare("
                UPDATE parking_bookings
                SET status = 'expired'
                WHERE id = ?
                AND status = 'booked'
            ");

            $updateBooking->bind_param("i", $booking["id"]);
            $updateBooking->execute();
            $updateBooking->close();

            $updateSlot = $conn->prepare("
                UPDATE parking_slots
                SET status = 'available'
                WHERE id = ?
                AND status = 'booked'
            ");

            $updateSlot->bind_param("i", $booking["slot_id"]);
            $updateSlot->execute();
            $updateSlot->close();
        }

        $stmt->close();
        $conn->commit();

    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

try {

    // Check and expire old bookings
    expireBookings($conn);

    // BOOK PARKING SLOT
    if ($action === "book") {

        $slotId = (int)($_POST["slot_id"] ?? 0);

        if ($slotId <= 0) {
            throw new Exception("Invalid parking slot.");
        }

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT status
            FROM parking_slots
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->bind_param("i", $slotId);
        $stmt->execute();

        $slot = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$slot || $slot["status"] !== "available") {
            throw new Exception("This parking slot is not available.");
        }

        // Prevent multiple active bookings by same user
        $check = $conn->prepare("
            SELECT id
            FROM parking_bookings
            WHERE user_id = ?
            AND status IN ('booked', 'opened', 'occupied')
            LIMIT 1
        ");

        $check->bind_param("i", $userId);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $check->close();
            throw new Exception("You already have an active parking booking.");
        }

        $check->close();

        $insert = $conn->prepare("
            INSERT INTO parking_bookings
            (slot_id, user_id, status, booked_at, expires_at)
            VALUES (
                ?, ?,
                'booked',
                NOW(),
                DATE_ADD(NOW(), INTERVAL 30 MINUTE)
            )
        ");

        $insert->bind_param("ii", $slotId, $userId);
        $insert->execute();
        $insert->close();

        $update = $conn->prepare("
            UPDATE parking_slots
            SET status = 'booked'
            WHERE id = ?
        ");

        $update->bind_param("i", $slotId);
        $update->execute();
        $update->close();

        $conn->commit();

        echo json_encode([
            "success" => true,
            "message" => "Parking slot booked successfully. Open the gate within 30 minutes."
        ]);
        exit();
    }

    // CANCEL BOOKING
    if ($action === "cancel") {

        $bookingId = (int)($_POST["booking_id"] ?? 0);

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT slot_id
            FROM parking_bookings
            WHERE id = ?
            AND user_id = ?
            AND status = 'booked'
            AND expires_at > NOW()
            FOR UPDATE
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();

        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            throw new Exception("Booking cannot be cancelled.");
        }

        $update = $conn->prepare("
            UPDATE parking_bookings
            SET status = 'cancelled'
            WHERE id = ?
        ");

        $update->bind_param("i", $bookingId);
        $update->execute();
        $update->close();

        $slotUpdate = $conn->prepare("
            UPDATE parking_slots
            SET status = 'available'
            WHERE id = ?
        ");

        $slotUpdate->bind_param("i", $booking["slot_id"]);
        $slotUpdate->execute();
        $slotUpdate->close();

        $conn->commit();

        echo json_encode([
            "success" => true,
            "message" => "Parking booking cancelled successfully."
        ]);
        exit();
    }

    // OPEN PARKING GATE
    if ($action === "open") {

        $bookingId = (int)($_POST["booking_id"] ?? 0);

        $stmt = $conn->prepare("
            UPDATE parking_bookings
            SET status = 'opened',
                gate_opened_at = NOW()
            WHERE id = ?
            AND user_id = ?
            AND status = 'booked'
            AND expires_at > NOW()
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {

            $stmt->close();

            echo json_encode([
                "success" => true,
                "message" => "Gate opening command registered successfully."
            ]);

        } else {

            $stmt->close();

            throw new Exception("Booking expired or gate already opened.");
        }

        exit();
    }

    // LEAVING PARKING
    if ($action === "leave") {

        $bookingId = (int)($_POST["booking_id"] ?? 0);

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT slot_id
            FROM parking_bookings
            WHERE id = ?
            AND user_id = ?
            AND status IN ('opened', 'occupied')
            FOR UPDATE
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();

        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            throw new Exception("Active parking session not found.");
        }

        $update = $conn->prepare("
            UPDATE parking_bookings
            SET status = 'completed',
                left_at = NOW()
            WHERE id = ?
        ");

        $update->bind_param("i", $bookingId);
        $update->execute();
        $update->close();

        $slotUpdate = $conn->prepare("
            UPDATE parking_slots
            SET status = 'available'
            WHERE id = ?
        ");

        $slotUpdate->bind_param("i", $booking["slot_id"]);
        $slotUpdate->execute();
        $slotUpdate->close();

        $conn->commit();

        echo json_encode([
            "success" => true,
            "message" => "Parking session completed. Slot is now available."
        ]);
        exit();
    }

    // REFRESH PARKING INFORMATION
    if ($action === "refresh") {

        $slots = [];

        $result = $conn->query("
            SELECT id, slot_number, status
            FROM parking_slots
            ORDER BY id ASC
        ");

        while ($row = $result->fetch_assoc()) {
            $slots[] = $row;
        }

        $stmt = $conn->prepare("
            SELECT
                id,
                slot_id,
                status,
                expires_at,
                gate_opened_at
            FROM parking_bookings
            WHERE user_id = ?
            AND status IN ('booked', 'opened', 'occupied')
            ORDER BY id DESC
            LIMIT 1
        ");

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        echo json_encode([
            "success" => true,
            "slots" => $slots,
            "my_booking" => $booking
        ]);
        exit();
    }

    throw new Exception("Invalid action.");

} catch (Throwable $e) {

    if ($conn->errno || $conn->connect_errno) {
        // Connection errors are handled below.
    }

    // Roll back an active transaction if necessary
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
    exit();
}
?>