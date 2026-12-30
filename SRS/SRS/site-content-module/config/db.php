<?php

declare(strict_types=1);

// Use strict MySQLi exceptions so connection and query failures can be handled safely.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = 'localhost';
$username = 'root';
$password = '';
$database = 'student_registration_system';
$charset = 'utf8mb4';

// Keep the reusable connection in $conn for pages that include this file.
$conn = null;

try {
    $conn = new mysqli($host, $username, $password, $database);
    $conn->set_charset($charset);
} catch (mysqli_sql_exception $exception) {
    // Log a generic server-side message; do not expose connection details to visitors.
    error_log('Student Registration System database connection failed.');
    $conn = null;
}
