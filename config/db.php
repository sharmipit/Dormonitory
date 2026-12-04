<?php

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "dormonitory_db";

try {
    // utf8mb4 so names like "Nuñez" are stored and read correctly
    $pdo = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    // Log the real reason, but never show database details to visitors
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Service temporarily unavailable. Please try again later.');
}

?>
