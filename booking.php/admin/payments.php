<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $id = (int) ($_POST['order_id'] ?? 0);
    $status = (string) ($_POST['PaymentStatus'] ?? 'Paid');
    if (in_array($status, ['Pending', 'Paid', 'Refunded'], true)) {
        // Cancellation is final here; staff may update other statuses but cannot reopen a cancelled order.
        $stmt = $conn->prepare('UPDATE `Order` SET PaymentStatus=? WHERE OrderID=? AND PaymentStatus <> "Cancelled"');
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Payment record updated.';
    }
    redirect('/admin/payments.php');
}

$orders = $conn->query("
    SELECT o.*, u.UserName, p.PromoCode
    FROM `Order` o
    JOIN User u ON u.UserID = o.UserID
    LEFT JOIN Promotion p ON p.PromoID = o.PromoID
    ORDER BY o.OrderID DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Payment Records';
$navActive = 'payments';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <!-- The payments table displays a list of all orders, including the order ID, customer name, payment method, payment status, applied promo code (if any), total amount, and order date. Staff can update the payment status of each order using a dropdown menu. If an order has been cancelled, the dropdown is disabled to prevent further changes. The table allows staff to manage payment records efficiently. -->
    <table>
        <thead>
        <tr><th>Order</th><th>Customer</th><th>Method</th><th>Status</th><th>Promo</th><th>Total</th><th>Date</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td>#<?= (int) $o['OrderID'] ?></td>
                <td><?= h($o['UserName']) ?></td>
                <td><?= h($o['PaymentMethod']) ?></td>
                <td><?= h($o['PaymentStatus']) ?></td>
                <td><?= h($o['PromoCode'] ?? '-') ?></td>
                <td><?= money_rm((float) $o['TotalAmount']) ?></td>
                <td><?= h($o['OrderDateTime']) ?></td>
                <td>
                    <?php $statusOptions = ['Pending', 'Paid', 'Refunded']; ?>
                    <?php if ($o['PaymentStatus'] === 'Cancelled'): $statusOptions[] = 'Cancelled'; endif; ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= (int) $o['OrderID'] ?>">
                        <select name="PaymentStatus" <?= $o['PaymentStatus'] === 'Cancelled' ? 'disabled' : '' ?>>
                            <?php foreach ($statusOptions as $st): ?>
                                <option value="<?= $st ?>" <?= $o['PaymentStatus'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p></p>
                        <button class="btn btn-primary" type="submit" <?= $o['PaymentStatus'] === 'Cancelled' ? 'disabled' : '' ?>>Update</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
