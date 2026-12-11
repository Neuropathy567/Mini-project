<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';

require_login();

$userId = (int) current_user()['UserID'];
$orderId = (int) ($_GET['order'] ?? 0);

// Retrieve the order belonging to the logged-in customer.
$stmt = $conn->prepare("
    SELECT *
    FROM `Order`
    WHERE OrderID = ? AND UserID = ?
");
$stmt->bind_param('ii', $orderId, $userId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    http_response_code(404);
    exit('Receipt not found.');
}

if ($order['PaymentStatus'] !== 'Paid') {
    exit('Receipt is only available for paid orders.');
}

// Retrieve ticket details, if this order contains movie tickets.
$ticketStmt = $conn->prepare("
    SELECT t.*, m.MovieName, s.ShowDate, s.StartTime, h.HallType
    FROM Ticket t
    JOIN Showtime s ON s.ShowtimeID = t.ShowtimeID
    JOIN Movie m ON m.MovieID = s.MovieID
    JOIN Hall h ON h.HallID = s.HallID
    WHERE t.OrderID = ?
");
$ticketStmt->bind_param('i', $orderId);
$ticketStmt->execute();
$tickets = $ticketStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Retrieve food details, including food-only orders.
$foodStmt = $conn->prepare("
    SELECT d.*, f.FoodName
    FROM FoodOrderDetail d
    LEFT JOIN Food f ON f.FoodID = d.FoodID
    WHERE d.OrderID = ?
");
$foodStmt->bind_param('i', $orderId);
$foodStmt->execute();
$foods = $foodStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Payment Receipt';
$navActive = 'bookings';

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="card receipt">
    <div style="text-align:center;">
        <h2>Payment Receipt</h2>
        <h3>Payment Successful</h3>
        <p>Thank you for your purchase!</p>
    </div>

    <hr>

    <p><strong>Order ID:</strong> #<?= (int) $order['OrderID'] ?></p>
    <p><strong>Payment Status:</strong> <?= h($order['PaymentStatus']) ?></p>
    <p><strong>Payment Method:</strong> <?= h($order['PaymentMethod']) ?></p>
    <p><strong>Points Used:</strong> <?= (int) $order['PointsUsed'] ?></p>
    <p><strong>Points Earned:</strong> <?= (int) $order['PointsEarned'] ?></p>

    <?php if ($tickets): ?>
        <hr>
        <h3>Movie Tickets</h3>
        <table>
            <thead>
                <tr>
                    <th>Movie</th>
                    <th>Showtime</th>
                    <th>Seat</th>
                    <th>Type</th>
                    <th>Price</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $ticket): ?>
                    <tr>
                        <td><?= h($ticket['MovieName']) ?></td>
                        <td>
                            <?= h($ticket['ShowDate']) ?>
                            <?= h(substr((string) $ticket['StartTime'], 0, 5)) ?>
                        </td>
                        <td><?= h($ticket['SeatNumber']) ?></td>
                        <td><?= h($ticket['TicketType']) ?></td>
                        <td><?= money_rm((float) $ticket['TicketPrice']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($foods): ?>
        <hr>
        <h3>Food & Beverage</h3>
        <table>
            <thead>
                <tr>
                    <th>Food Name</th>
                    <th>Quantity</th>
                    <th>Subtotal</th>
                    <th>Points Paid</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($foods as $food): ?>
                    <tr>
                        <td><?= h($food['FoodName'] ?? 'Food item') ?></td>
                        <td><?= (int) $food['FoodStock'] ?></td>
                        <td><?= money_rm((float) $food['SubTotal']) ?></td>
                        <td><?= (int) $food['PointsPaid'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <hr>

    <p><strong>Discount:</strong>
        <?= money_rm((float) $order['DiscountAmount']) ?>
    </p>

    <h2 style="text-align:right;">
        Total Paid: <?= money_rm((float) $order['TotalAmount']) ?>
    </h2>

    <div class="form-actions">
        <a class="btn btn-ghost"
           href="<?= h(APP_BASE) ?>/customer/bookings.php">
            Back to My Tickets
        </a>

        <button class="btn btn-primary" onclick="window.print()">
            Print Receipt
        </button>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
