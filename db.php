<?php
declare(strict_types=1);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$host = 'localhost';
$username = 'root';
$password = '';
$database = 'task_db';

if (!class_exists('mysqli')) {
    die('Database extension mysqli is not enabled in PHP.');
}

$conn = @new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

$conn->set_charset('utf8mb4');
?>
