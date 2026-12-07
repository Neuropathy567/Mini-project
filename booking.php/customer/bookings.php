<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$userId = (int) current_user()['UserID'];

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
        $tstmt = $conn->prepare("
            SELECT t.*, s.ShowDate, s.StartTime
            FROM Ticket t JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
            WHERE t.OrderID = ?
        ");
        $tstmt->bind_param('i', $orderId);
        $tstmt->execute();
        $tickets = $tstmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($tickets as $ticket) {
            $when = strtotime($ticket['ShowDate'] . ' ' . $ticket['StartTime']);
            if ($when !== false && $when < time() && $order['PaymentStatus'] === 'Paid') {
                throw new RuntimeException('Past screenings cannot be cancelled.');
            }
        }
        $del = $conn->prepare('DELETE FROM Ticket WHERE OrderID = ?');
        $del->bind_param('i', $orderId);
        $del->execute();
        $status = 'Refunded';
        $upd = $conn->prepare('UPDATE `Order` SET PaymentStatus=? WHERE OrderID=?');
        $upd->bind_param('si', $status, $orderId);
        $upd->execute();
        if ((int) $order['PointsEarned'] > 0 && $order['PaymentStatus'] === 'Paid') {
            $pts = (int) $order['PointsEarned'];
            $adj = $conn->prepare('UPDATE User SET PointsBalance = GREATEST(0, PointsBalance - ?), TotalPoints = GREATEST(0, TotalPoints - ?) WHERE UserID = ?');
            $adj->bind_param('iii', $pts, $pts, $userId);
            $adj->execute();
            update_member_tier($conn, $userId);
        }
        $conn->commit();
        $_SESSION['flash_success'] = 'Booking cancelled and seats released.';
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = $e->getMessage();
    }
    redirect('/customer/bookings.php');
}

$stmt = $conn->prepare("
    SELECT o.*, GROUP_CONCAT(CONCAT(t.SeatNumber, ' (', t.TicketType, ')') SEPARATOR ', ') AS seats,
           m.MovieName, s.ShowDate, s.StartTime, s.ShowtimeID
    FROM `Order` o
    LEFT JOIN Ticket t ON t.OrderID = o.OrderID
    LEFT JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
    LEFT JOIN Movie m ON m.MovieID = s.MovieID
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
    <table>
        <thead>
        <tr><th>Order</th><th>Movie</th><th>Showtime</th><th>Seats</th><th>Status</th><th>Total</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td>#<?= (int) $o['OrderID'] ?></td>
                <td><?= h($o['MovieName'] ?? 'Food only') ?></td>
                <td><?= h($o['ShowDate'] ? ($o['ShowDate'] . ' ' . substr((string) $o['StartTime'], 0, 5)) : '-') ?></td>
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
