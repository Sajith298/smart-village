<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

require_once "db.php";

$userId = (int)$_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: parking.php");
    exit();
}

// Automatically expire bookings if the user
// has not opened the gate within 30 minutes.

$conn->query("
    UPDATE parking_bookings
    SET status = 'expired'
    WHERE status = 'booked'
    AND expires_at <= NOW()
");

$conn->query("
    UPDATE parking_slots ps
    SET ps.status = 'available'
    WHERE ps.status = 'booked'
    AND NOT EXISTS (
        SELECT 1
        FROM parking_bookings pb
        WHERE pb.slot_id = ps.id
        AND pb.status IN ('booked', 'opened', 'occupied')
    )
");

$action = $_POST["action"] ?? "";

$message = "Invalid parking action.";

try {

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

        $stmt = $conn->prepare("
            SELECT id
            FROM parking_bookings
            WHERE slot_id = ?
            AND status IN ('booked', 'opened', 'occupied')
            LIMIT 1
        ");

        $stmt->bind_param("i", $slotId);
        $stmt->execute();

        $existingBooking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existingBooking) {
            throw new Exception("This parking slot is already booked.");
        }

        $stmt = $conn->prepare("
            INSERT INTO parking_bookings
            (slot_id, user_id, status, expires_at)
            VALUES (?, ?, 'booked', DATE_ADD(NOW(), INTERVAL 30 MINUTE))
        ");

        $stmt->bind_param("ii", $slotId, $userId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE parking_slots
            SET status = 'booked'
            WHERE id = ?
        ");

        $stmt->bind_param("i", $slotId);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        $message = "Parking slot booked successfully! You have 30 minutes to open the gate.";
    }


    // CANCEL BOOKING

    elseif ($action === "cancel") {

        $bookingId = (int)($_POST["booking_id"] ?? 0);

        $stmt = $conn->prepare("
            SELECT slot_id
            FROM parking_bookings
            WHERE id = ?
            AND user_id = ?
            AND status = 'booked'
            AND expires_at > NOW()
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();

        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            throw new Exception("Booking cannot be cancelled.");
        }

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            UPDATE parking_bookings
            SET status = 'cancelled'
            WHERE id = ?
            AND user_id = ?
            AND status = 'booked'
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE parking_slots
            SET status = 'available'
            WHERE id = ?
        ");

        $stmt->bind_param("i", $booking["slot_id"]);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        $message = "Parking booking cancelled successfully.";
    }


    // OPEN GATE

    elseif ($action === "open_gate") {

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
            $message = "Gate opening request recorded successfully.";
        } else {
            $message = "Unable to open gate. Your booking may have expired.";
        }

        $stmt->close();
    }


    // LEAVE PARKING

    elseif ($action === "leave") {

        $bookingId = (int)($_POST["booking_id"] ?? 0);

        $stmt = $conn->prepare("
            SELECT slot_id
            FROM parking_bookings
            WHERE id = ?
            AND user_id = ?
            AND status IN ('opened', 'occupied')
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();

        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            throw new Exception("No active parking session found.");
        }

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            UPDATE parking_bookings
            SET status = 'completed',
                left_at = NOW()
            WHERE id = ?
            AND user_id = ?
            AND status IN ('opened', 'occupied')
        ");

        $stmt->bind_param("ii", $bookingId, $userId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE parking_slots
            SET status = 'available'
            WHERE id = ?
        ");

        $stmt->bind_param("i", $booking["slot_id"]);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        $message = "Parking session completed. Slot is now available.";
    }

} catch (Throwable $e) {

    if ($conn->errno === 0) {
        // No pending database error.
    }

    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
        // Ignore rollback errors.
    }

    $message = $e->getMessage();
}

$_SESSION["parking_message"] = $message;

header("Location: parking.php");
exit();

?>