<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'cinema_booking';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Database connection failed. Import sql/schema.sql in phpMyAdmin, then refresh.');
}

if (!defined('APP_BASE')) {
    // Keep generated links rooted at this app when it runs inside the XAMPP htdocs folder.
    define('APP_BASE', '/cinema_Booking/booking.php');
}

function h(?string $value): string
{
    // Escape values at HTML output boundaries to prevent markup injection.
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    // Exit after sending the redirect so the original page cannot continue rendering.
    header('Location: ' . APP_BASE . $path);
    exit;
}

function money_rm(float $amount): string
{
    return 'RM ' . number_format($amount, 2);
}
