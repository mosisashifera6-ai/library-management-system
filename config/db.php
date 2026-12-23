<?php
/**
 * Shared PDO connection for the Library Management System.
 * XAMPP default MySQL settings: 127.0.0.1:3306, user root, no password.
 * Change these values if your local MySQL configuration is different.
 */
$host = "127.0.0.1";
$port = 3306;
$dbname = "library_management_system";
$username = "root";
$password = "";

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

try {
    $conn = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $conn->exec("SET SESSION wait_timeout = 60");
} catch (PDOException $e) {
    error_log("[Library DB] Connection failed: " . $e->getMessage());
    http_response_code(503);
    exit("The library database is temporarily unavailable. Please check that MySQL is running in XAMPP and try again.");
}
