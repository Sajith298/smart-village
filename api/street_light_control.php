<?php
header("Content-Type: application/json");
require_once "../db.php";

define("ESP32_TOKEN", "SV_GATE_2026_K8mP4xQ9vR2nL7cW5zT1");

if (!hash_equals(ESP32_TOKEN, $_SERVER["HTTP_X_API_TOKEN"] ?? "")) {
    http_response_code(401);
    exit(json_encode(["status"=>"error","message"=>"Unauthorized"]));
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $result = $conn->query("SELECT light_number, is_on FROM street_light_states ORDER BY light_number");
    $lights = [];

    while ($row = $result->fetch_assoc()) {
        $lights[] = [
            "light_number" => (int)$row["light_number"],
            "is_on" => (int)$row["is_on"]
        ];
    }

    exit(json_encode(["status"=>"success","lights"=>$lights]));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $light = (int)($_POST["light_number"] ?? 0);
    $state = $_POST["is_on"] ?? "";

    if ($light < 1 || $light > 4 || !in_array($state, ["0","1"], true)) {
        http_response_code(400);
        exit(json_encode(["status"=>"error","message"=>"Invalid light or state"]));
    }

    $stmt = $conn->prepare("UPDATE street_light_states SET is_on=? WHERE light_number=?");
    $stmt->bind_param("ii", $state, $light);

    if ($stmt->execute() && $stmt->affected_rows >= 0) {
        exit(json_encode(["status"=>"success","message"=>"Light updated"]));
    }

    http_response_code(500);
    exit(json_encode(["status"=>"error","message"=>"Update failed"]));
}

http_response_code(405);
echo json_encode(["status"=>"error","message"=>"Method not allowed"]);