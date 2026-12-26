<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "smart_village";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '+05:30'");

?>