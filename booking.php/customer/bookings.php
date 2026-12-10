<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$userId = (int) current_user()['UserID'];

// Handle booking cancellation requests submitted via POST. The cancellation process checks if the order exists, verifies its status, and ensures that past screenings cannot be cancelled. If the cancellation is valid, the order's payment status is updated to 'Cancelled', any seat holds are released, and any earned points are deducted from the user's account. The transaction is committed, and a success message is set in the session. If any errors occur during the process, the transaction is rolled back, and an error message is displayed.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_verify();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM `Order` WHERE OrderID = ? AND UserID = ?");
        $stmt->bind_param('ii', $orderId, $userId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        if (!$order) {
            throw new RuntimeException('Booking not found.');
        }
        if (!in_array($order['PaymentStatus'], ['Pending', 'Paid'], true)) {
            throw new RuntimeException('This booking has already been cancelled or cannot be cancelled.');
        }
        $tstmt = $conn->prepare("
            SELECT t.*, s.ShowDate, s.StartTime
            FROM Ticket t JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
            WHERE t.OrderID = ?
        ");
        $tstmt->bind_param('i', $orderId);
        $tstmt->execute();
        $tickets = $tstmt->get_result()->fetch_all(MYSQLI_ASSOC);
        // Check every seat in the order before changing its payment status.
        foreach ($tickets as $ticket) {
            $when = strtotime($ticket['ShowDate'] . ' ' . $ticket['StartTime']);
            if ($when !== false && $when < time() && $order['PaymentStatus'] === 'Paid') {
                throw new RuntimeException('Past screenings cannot be cancelled.');
            }
        }
        // Update the order's payment status to 'Cancelled' and release any seat holds associated with the order. If the order had earned points, deduct those points from the user's account and update their membership tier accordingly. The transaction is committed, and a success message is set in the session.
        $status = 'Cancelled';
        $upd = $conn->prepare("UPDATE `Order` SET PaymentStatus=? WHERE OrderID=? AND UserID=? AND PaymentStatus IN ('Pending', 'Paid')");
        $upd->bind_param('sii', $status, $orderId, $userId);
        $upd->execute();
        if ($upd->affected_rows !== 1) {
            throw new RuntimeException('This booking has already been cancelled or cannot be cancelled.');
        }
        $releaseHold = $conn->prepare('DELETE FROM SeatHold WHERE ShowtimeID=? AND SeatNumber=? AND UserID=?');
        foreach ($tickets as $ticket) {
            $releaseHold->bind_param('isi', $ticket['ShowtimeID'], $ticket['SeatNumber'], $userId);
            $releaseHold->execute();
        }
        if ((int) $order['PointsEarned'] > 0 && $order['PaymentStatus'] === 'Paid') {
            $pts = (int) $order['PointsEarned'];
            $adj = $conn->prepare('UPDATE User SET PointsBalance = GREATEST(0, PointsBalance - ?), TotalPoints = GREATEST(0, TotalPoints - ?) WHERE UserID = ?');
            $adj->bind_param('iii', $pts, $pts, $userId);
            $adj->execute();
            update_member_tier($conn, $userId);
        }
        $conn->commit();
        $_SESSION['flash_success'] = 'Booking cancelled. Seats are now available, and booking details have been kept.';
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = $e->getMessage();
    }
    redirect('/customer/bookings.php');
}

// Keep ticket rows for booking history; seat availability is derived from the order's status.
// LEFT JOINs keep food-only orders visible even though they have no tickets.
$stmt = $conn->prepare("
    SELECT o.*, GROUP_CONCAT(CONCAT(t.SeatNumber, ' (', t.TicketType, ')') SEPARATOR ', ') AS seats,
           m.MovieName, s.ShowDate, s.StartTime, s.ShowtimeID, h.HallType
    FROM `Order` o
    LEFT JOIN Ticket t ON t.OrderID = o.OrderID
    LEFT JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
    LEFT JOIN Movie m ON m.MovieID = s.MovieID
    LEFT JOIN Hall h ON h.HallID = s.HallID
    WHERE o.UserID = ?
    GROUP BY o.OrderID
    ORDER BY o.OrderID DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'My Tickets';
$navActive = 'bookings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    // The bookings page displays a table of the user's past and upcoming bookings, including order ID, movie name, showtime details, hall type, selected seats, payment status, total amount, and available actions. Users can change seats for pending bookings or cancel bookings that are still pending or paid.
    <table>
        <thead>
        <tr><th>Order</th><th>Movie</th><th>Showtime</th><th>Hall type</th><th>Seats</th><th>Status</th><th>Total</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td>#<?= (int) $o['OrderID'] ?></td>
                <td><?= h($o['MovieName'] ?? 'Food only') ?></td>
                <td><?= h($o['ShowDate'] ? ($o['ShowDate'] . ' ' . substr((string) $o['StartTime'], 0, 5)) : '-') ?></td>
                <td><?= h($o['HallType'] ?? '-') ?></td>
                <td><?= h($o['seats'] ?? '-') ?></td>
                <td><?= h($o['PaymentStatus']) ?></td>
                <td><?= money_rm((float) $o['TotalAmount']) ?></td>
                <td>
                    <?php if ($o['PaymentStatus'] === 'Pending' && $o['ShowtimeID']): ?>
                        <a class="btn btn-link" href="<?= h(APP_BASE) ?>/customer/seats.php?showtime=<?= (int) $o['ShowtimeID'] ?>&order=<?= (int) $o['OrderID'] ?>">Change seats</a>
                    <?php endif; ?>
                    <?php if (in_array($o['PaymentStatus'], ['Pending', 'Paid'], true)): ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('Cancel this booking?');">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="order_id" value="<?= (int) $o['OrderID'] ?>">
                            <button class="btn btn-danger" type="submit">Cancel</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
