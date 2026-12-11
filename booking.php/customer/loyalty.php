<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();
refresh_user_session($conn);

$userId = (int) current_user()['UserID'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $rewardId = (int) ($_POST['reward_id'] ?? 0);
    $conn->begin_transaction();
    try {
        // Lock reward stock and the member balance together to prevent concurrent overspending.
        $stmt = $conn->prepare('SELECT * FROM Reward WHERE RewardID = ? FOR UPDATE');
        $stmt->bind_param('i', $rewardId);
        $stmt->execute();
        $reward = $stmt->get_result()->fetch_assoc();
        $ustmt = $conn->prepare('SELECT * FROM User WHERE UserID = ? FOR UPDATE');
        $ustmt->bind_param('i', $userId);
        $ustmt->execute();
        $user = $ustmt->get_result()->fetch_assoc();
        if (!$reward || (int) $reward['Stock'] <= 0) {
            throw new RuntimeException('Reward is out of stock.');
        }
        if ((int) $user['PointsBalance'] < (int) $reward['PointsRequired']) {
            throw new RuntimeException('Not enough points.');
        }
        $pts = (int) $reward['PointsRequired'];
        // Debit points and stock before recording redemption; the transaction rolls all three back on failure.
        $updU = $conn->prepare('UPDATE User SET PointsBalance = PointsBalance - ? WHERE UserID = ?');
        $updU->bind_param('ii', $pts, $userId);
        $updU->execute();
        $updR = $conn->prepare('UPDATE Reward SET Stock = Stock - 1 WHERE RewardID = ?');
        $updR->bind_param('i', $rewardId);
        $updR->execute();
        $status = $reward['RewardType'] === 'voucher' ? 'Available' : 'Not applicable';
        $today = date('Y-m-d');
        $ins = $conn->prepare('INSERT INTO Redemption (UserID, RewardID, PointsDeducted, RedeemDate, Status) VALUES (?, ?, ?, ?, ?)');
        $ins->bind_param('iiiss', $userId, $rewardId, $pts, $today, $status);
        $ins->execute();
        $conn->commit();
        $_SESSION['flash_success'] = 'Reward redeemed.';
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = $e->getMessage();
    }
    redirect('/customer/loyalty.php');
}

$info = $conn->query('SELECT u.*, t.TierName, t.GetPointRate, t.RequiredPoints FROM User u JOIN UserTier t ON t.TierID = u.TierID WHERE u.UserID = ' . $userId)->fetch_assoc();
$rewards = $conn->query('SELECT * FROM Reward ORDER BY PointsRequired')->fetch_all(MYSQLI_ASSOC);
$voucherScopes = ['all' => 'Any purchase', 'tickets' => 'Tickets only', 'food' => 'Food only'];
$history = $conn->query('SELECT r.*, rw.RewardName FROM Redemption r JOIN Reward rw ON rw.RewardID = r.RewardID WHERE r.UserID = ' . $userId . ' ORDER BY r.RedemptionID DESC')->fetch_all(MYSQLI_ASSOC);
$next = $conn->query('SELECT * FROM UserTier WHERE RequiredPoints > ' . (int) $info['TotalPoints'] . ' ORDER BY RequiredPoints ASC LIMIT 1')->fetch_assoc();

$pageTitle = 'Membership';
$navActive = 'loyalty';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card" style="margin-bottom:18px">
    <!-- The loyalty page shows the user's current tier, point balance, total points earned, and the next tier's requirements. It also lists available rewards for redemption and the user's redemption history. -->
    <h3><?= h($info['TierName']) ?> member</h3>
    <p>Point balance: <strong><?= (int) $info['PointsBalance'] ?></strong></p>
    <p>Total points earned: <strong><?= (int) $info['TotalPoints'] ?></strong></p>
    <p class="muted">Earn rate: <?= h($info['GetPointRate']) ?>x cash-paid ticket and food amount after a successful payment.
        <?= $next ? 'Reach ' . (int) $next['RequiredPoints'] . ' total points for ' . h($next['TierName']) . '.' : 'You are on the highest tier.' ?></p>
</div>
<div class="card" style="margin-bottom:18px">
    <h3>Redeem rewards</h3>
    <p class="muted">Voucher rewards can be applied at checkout after redemption.</p>
    <table>
        <thead><tr><th>Reward</th><th>Type</th><th>Benefit</th><th>Points</th><th>Stock</th><th></th></tr></thead>
        <tbody>
        <!-- The rewards table lists all available rewards, their type (voucher or other), the benefit (voucher amount and scope for vouchers), the points required for redemption, the current stock, and a "Redeem" button for each reward. -->
        <?php foreach ($rewards as $r): ?>
            <tr>
                <td><?= h($r['RewardName']) ?></td>
                <td><?= h($r['RewardType']) ?></td>
                <td>
                    <?php if ($r['RewardType'] === 'voucher' && $r['VoucherAmount'] !== null): ?>
                        <?= money_rm((float) $r['VoucherAmount']) ?> · <?= h($voucherScopes[$r['VoucherScope']] ?? 'Any purchase') ?>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td><?= (int) $r['PointsRequired'] ?></td>
                <td><?= (int) $r['Stock'] ?></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="reward_id" value="<?= (int) $r['RewardID'] ?>">
                        <button class="btn btn-primary" type="submit">Redeem</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<div class="card">
    <h3>Redemption history</h3>
    <table>
        <thead><tr><th>Item</th><th>Points</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
            <!-- The redemption history table lists all rewards the user has redeemed, including the reward name, points deducted, redemption date, and current status (e.g., Available, Not applicable, etc.). -->
        <?php foreach ($history as $hrow): ?>
            <tr>
                <td><?= h($hrow['RewardName']) ?></td>
                <td><?= (int) $hrow['PointsDeducted'] ?></td>
                <td><?= h($hrow['RedeemDate']) ?></td>
                <td><?= h($hrow['Status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
