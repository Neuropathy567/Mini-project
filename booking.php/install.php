<?php
// install.php is a one-time script to create the database schema and insert an initial admin user. It should be removed after use.
declare(strict_types=1);

$mysqli = new mysqli('127.0.0.1', 'root', '');
if ($mysqli->connect_error) {
    exit('Cannot connect to MySQL. Start MySQL in XAMPP.');
}

$sql = file_get_contents(__DIR__ . '/sql/schema.sql');
if ($sql === false) {
    exit('Missing sql/schema.sql');
}

// schema.sql drops existing tables, so this installer is for fresh or intentionally reset databases only.
if (!$mysqli->multi_query($sql)) {
    exit('Schema import failed: ' . $mysqli->error);
}
do {
    // multi_query() requires each result set to be consumed before it can advance.
    if ($result = $mysqli->store_result()) {
        $result->free();
    }
} while ($mysqli->more_results() && $mysqli->next_result());

if ($mysqli->errno) {
    exit('Schema import failed: ' . $mysqli->error);
}

$mysqli->select_db('cinema_booking');
$adminHash = password_hash('admin123', PASSWORD_BCRYPT);
$custHash = password_hash('customer123', PASSWORD_BCRYPT);

$stmt = $mysqli->prepare('INSERT INTO User (UserName, UserEmail, UserPassword, UserPhone, UserGender, PointsBalance, TotalPoints, TierID, UserRole) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$adminName = 'Admin User';
$adminEmail = 'admin@cinema.com';
$adminPhone = '0120000000';
$gender = 'Male';
$zero = 0;
$tier = 1;
$roleStaff = 0;
$stmt->bind_param('sssssiiii', $adminName, $adminEmail, $adminHash, $adminPhone, $gender, $zero, $zero, $tier, $roleStaff);
$stmt->execute();

$custName = 'Alex Tan';
$custEmail = 'alex@cinema.com';
$custPhone = '0121112233';
$points = 120;
$total = 120;
$roleCust = 1;
$stmt->bind_param('sssssiiii', $custName, $custEmail, $custHash, $custPhone, $gender, $points, $total, $tier, $roleCust);
$stmt->execute();

if (PHP_SAPI === 'cli') {
    echo "Installed. Admin admin@cinema.com / admin123\n";
    exit(0);
}

header('Location: /cinema_Booking/booking.php/index.php');
exit;
