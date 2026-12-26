<?php

$databaseUrl = getenv('DATABASE_URL');

if ($databaseUrl) {
    // EthioDeploy MySQL Connection
    $db = parse_url($databaseUrl);
    $host = $db['host'];
    $port = isset($db['port']) ? $db['port'] : 3306;
    $username = $db['user'];
    $password = isset($db['pass']) ? urldecode($db['pass']) : '';
    $database = ltrim($db['path'], '/');

    $conn = new mysqli($host, $username, $password, $database, $port);
} else {
    // Local XAMPP Connection
    $host = "localhost";
    $username = "root";
    $password = "";
    $database = "smart_village";

    $conn = new mysqli($host, $username, $password, $database);
}

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '+05:30'");

?>
