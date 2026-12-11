<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$userId = (int) current_user()['UserID'];

// Handle booking cancellation requests by preserving the order history, freeing seats and food stock, refunding points spent on food, and removing earned points.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_verify();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM `Order` WHERE OrderID = ? AND UserID = ?");
        $stmt->bind_param('ii', $orderId, $userId);
        $stmt->execute();
        $orderResult = $stmt->get_result();
        $order = $orderResult->fetch_assoc();
        $orderResult->free();
        $stmt->close();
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
        $ticketResult = $tstmt->get_result();
        $tickets = $ticketResult->fetch_all(MYSQLI_ASSOC);
        $ticketResult->free();
        $tstmt->close();
        // Check every seat in the order before changing its payment status.
        foreach ($tickets as $ticket) {
            $when = strtotime($ticket['ShowDate'] . ' ' . $ticket['StartTime']);
            if ($when !== false && $when < time() && $order['PaymentStatus'] === 'Paid') {
                throw new RuntimeException('Past screenings cannot be cancelled.');
            }
        }
        // Cancel only once so stock and points are adjusted at most once.
        $status = 'Cancelled';
        $upd = $conn->prepare("UPDATE `Order` SET PaymentStatus=? WHERE OrderID=? AND UserID=? AND PaymentStatus IN ('Pending', 'Paid')");
        $upd->bind_param('sii', $status, $orderId, $userId);
        $upd->execute();
        if ($upd->affected_rows !== 1) {
            throw new RuntimeException('This booking has already been cancelled or cannot be cancelled.');
        }
        $upd->close();
        $releaseHold = $conn->prepare('DELETE FROM SeatHold WHERE ShowtimeID=? AND SeatNumber=? AND UserID=?');
        foreach ($tickets as $ticket) {
            $releaseHold->bind_param('isi', $ticket['ShowtimeID'], $ticket['SeatNumber'], $userId);
            $releaseHold->execute();
        }
        $releaseHold->close();
        // If the booking was paid, restock food items and adjust points balance.
        if ($order['PaymentStatus'] === 'Paid') {
            $foodStmt = $conn->prepare('SELECT FoodID, FoodStock FROM FoodOrderDetail WHERE OrderID = ?');
            $foodStmt->bind_param('i', $orderId);
            $foodStmt->execute();
            $foodResult = $foodStmt->get_result();
            $foodOrders = $foodResult->fetch_all(MYSQLI_ASSOC);
            $foodResult->free();
            $foodStmt->close();
            $cinemaId = (int) ($order['CinemaID'] ?? 0);

            if ($foodOrders && $cinemaId <= 0) {
                throw new RuntimeException(
                    'Cannot cancel this order because its cinema information is missing. Please contact staff.'
                );
            }

            if ($cinemaId > 0 && $foodOrders) {
                $restock = $conn->prepare('
                    UPDATE CinemaFood
                    SET FoodQty = FoodQty + ?
                    WHERE CinemaID = ? AND FoodID = ?
                ');

                foreach ($foodOrders as $foodOrder) {
                    $foodId = (int) $foodOrder['FoodID'];
                    $foodQty = (int) $foodOrder['FoodStock'];

                    $restock->bind_param('iii', $foodQty, $cinemaId, $foodId);
                    $restock->execute();

                    if ($restock->affected_rows !== 1) {
                        throw new RuntimeException('Could not restore food stock for this cinema.');
                    }
                }

                $restock->close();
            }
            $pointsEarned = (int) $order['PointsEarned'];
            $pointsUsed = (int) $order['PointsUsed'];
            if ($pointsEarned > 0 || $pointsUsed > 0) {
                // Refund restores points spent on food and removes all points earned by the
                // cancelled order, even if that makes the available balance negative.
                $adj = $conn->prepare('UPDATE User SET PointsBalance = PointsBalance - ? + ?, TotalPoints = TotalPoints - ? WHERE UserID = ?');
                $adj->bind_param('iiii', $pointsEarned, $pointsUsed, $pointsEarned, $userId);
                $adj->execute();
                $adj->close();
                update_member_tier($conn, $userId);
            }
        }
        $conn->commit();
        refresh_user_session($conn);
        $_SESSION['flash_success'] = 'Booking cancelled.';
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            $_SESSION['flash_error'] = $e->getMessage();
            redirect('/customer/bookings.php');
        }
        $_SESSION['flash_error'] = $e->getMessage();
    }
    redirect('/customer/bookings.php');
}

// Keep ticket rows for booking history; seat availability is derived from the order's status.
// LEFT JOINs keep food-only orders visible even though they have no tickets.
$stmt = $conn->prepare("
   SELECT o.*,
       GROUP_CONCAT(
           CONCAT(t.SeatNumber, ' (', t.TicketType, ')')
           SEPARATOR ', '
       ) AS seats,
       m.MovieName,
       s.ShowDate,
       s.StartTime,
       s.ShowtimeID,
       h.HallType,
       c.CinemaName
    FROM `Order` o
    LEFT JOIN Ticket t ON t.OrderID = o.OrderID
    LEFT JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
    LEFT JOIN Movie m ON m.MovieID = s.MovieID
    LEFT JOIN Hall h ON h.HallID = s.HallID
    LEFT JOIN Cinema c ON c.CinemaID = o.CinemaID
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
    <!-- The bookings page displays a table of the user's past and upcoming bookings, including order ID, movie name, showtime details, hall type, selected seats, payment status, total amount, and available actions. Users can change seats for pending bookings or cancel bookings that are still pending or paid. -->
    <table>
        <thead>
        <tr>
            <th>Order</th>
            <th>Cinema</th>
            <th>Movie</th>
            <th>Showtime</th>
            <th>Hall type</th>
            <th>Seats</th>
            <th>Status</th>
            <th>Total</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td>#<?= (int) $o['OrderID'] ?></td>
                <td><?= h($o['CinemaName'] ?? '-') ?></td>
                <td><?= h($o['MovieName'] ?? 'Food only') ?></td>
                <td><?= h($o['ShowDate'] ? ($o['ShowDate'] . ' ' . substr((string) $o['StartTime'], 0, 5)) : '-') ?></td>
                <td><?= h($o['HallType'] ?? '-') ?></td>
                <td><?= h($o['seats'] ?? '-') ?></td>
                <td><?= h($o['PaymentStatus']) ?></td>
                <td><?= money_rm((float) $o['TotalAmount']) ?></td>
                <td>
                <?php if ($o['PaymentStatus'] === 'Paid'): ?>
                    <a class="btn btn-primary"
                    href="<?= h(APP_BASE) ?>/customer/receipt.php?order=<?= (int) $o['OrderID'] ?>">
                        View Receipt
                    </a>
                <?php endif; ?>

                <?php if ($o['PaymentStatus'] === 'Pending' && $o['ShowtimeID']): ?>
                    <a class="btn btn-link"
                    href="<?= h(APP_BASE) ?>/customer/seats.php?showtime=<?= (int) $o['ShowtimeID'] ?>&order=<?= (int) $o['OrderID'] ?>">
                        Change seats
                    </a>
                <?php endif; ?>

                <?php if (in_array($o['PaymentStatus'], ['Pending', 'Paid'], true)): ?>
                    <form method="post" style="display:inline"
                        onsubmit="return confirm('Cancel this booking?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="order_id" value="<?= (int) $o['OrderID'] ?>">
                        <button type="submit" class="btn"
                        style="width: 120px; background: transparent; color: #dc3545; border: 1px solid #dc3545;">
                        Cancel
                        </button>
                    </form>
                <?php endif; ?>
            </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
