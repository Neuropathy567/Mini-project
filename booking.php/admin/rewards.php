<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

$rewardTypes = ['voucher', 'Collectibles'];
$voucherScopes = [
    'all' => 'Any purchase',
    'tickets' => 'Tickets only',
    'food' => 'Food only',
];
$item = [
    'RewardName' => '',
    'RewardType' => 'voucher',
    'PointsRequired' => '0',
    'Stock' => '0',
    'VoucherAmount' => '',
    'VoucherScope' => 'all',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $item['RewardName'] = trim((string) ($_POST['RewardName'] ?? ''));
    $item['RewardType'] = (string) ($_POST['RewardType'] ?? '');
    $item['PointsRequired'] = trim((string) ($_POST['PointsRequired'] ?? ''));
    $item['Stock'] = trim((string) ($_POST['Stock'] ?? ''));
    $item['VoucherAmount'] = trim((string) ($_POST['VoucherAmount'] ?? ''));
    $item['VoucherScope'] = (string) ($_POST['VoucherScope'] ?? '');

    // Validate reward name, type, points required, stock, and voucher-specific fields. Ensure that the reward name is not empty and does not exceed 50 characters. Check that the reward type is either "voucher" or "Collectibles". Validate that points required and stock are non-negative whole numbers. For vouchers, validate that the voucher amount is a positive number with up to two decimal places and that the voucher scope is one of the predefined options. If any validation fails, store the error messages in the $errors array.
    if ($item['RewardName'] === '') {
        $errors['RewardName'] = 'Reward name cannot be empty.';
    } elseif (mb_strlen($item['RewardName']) > 50) {
        $errors['RewardName'] = 'Reward name cannot exceed 50 characters.';
    }
    if (!in_array($item['RewardType'], $rewardTypes, true)) {
        $errors['RewardType'] = 'Please select a valid reward type.';
    }

    $pointsRequired = filter_var($item['PointsRequired'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 2147483647],
    ]);
    if ($pointsRequired === false) {
        $errors['PointsRequired'] = 'Points required must be a non-negative whole number.';
    }
    $stock = filter_var($item['Stock'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 2147483647],
    ]);
    if ($stock === false) {
        $errors['Stock'] = 'Stock must be a non-negative whole number.';
    }

    // Validate voucher-specific fields only if the reward type is "voucher". For vouchers, ensure that the voucher amount is a positive number with up to two decimal places and that the voucher scope is one of the predefined options. If the reward type is not "voucher", reset the voucher amount and scope to default values.
    $voucherAmount = null;
    if ($item['RewardType'] === 'voucher') {
        // A voucher needs a value and an eligible purchase category; collectibles do not.
        if (
            !preg_match('/^\d+(?:\.\d{1,2})?$/D', $item['VoucherAmount'])
            || (float) $item['VoucherAmount'] <= 0
            || (float) $item['VoucherAmount'] > 99999999.99
        ) {
            $errors['VoucherAmount'] = 'Enter a voucher value greater than RM0.00 (up to two decimal places).';
        } else {
            $voucherAmount = (float) $item['VoucherAmount'];
        }
        if (!array_key_exists($item['VoucherScope'], $voucherScopes)) {
            $errors['VoucherScope'] = 'Please select where this voucher can be used.';
        }
    } else {
        $item['VoucherAmount'] = '';
        $item['VoucherScope'] = 'all';
    }

    if (!$errors) {
        // Non-voucher rewards store NULL for the discount value and use the default scope.
        $voucherAmountValue = $voucherAmount ?? 0.0;
        $stmt = $conn->prepare('INSERT INTO Reward (RewardName, RewardType, PointsRequired, Stock, VoucherAmount, VoucherScope) VALUES (?, ?, ?, ?, NULLIF(?, 0), ?)');
        $stmt->bind_param('ssiids', $item['RewardName'], $item['RewardType'], $pointsRequired, $stock, $voucherAmountValue, $item['VoucherScope']);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Reward item added.';
        redirect('/admin/rewards.php');
    }
}

$rewards = $conn->query('SELECT * FROM Reward ORDER BY PointsRequired, RewardName')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Rewards';
$navActive = 'rewards';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card" style="margin-bottom:18px">
    <!-- The rewards page allows staff to add new reward items, specifying the name, type (voucher or collectible), points required for redemption, stock quantity, and voucher details if applicable. It also displays a table of existing reward items with their details. -->
    <h3>Add Reward Item</h3>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div>
            <label for="reward-name">Reward Name</label>
            <input id="reward-name" type="text" name="RewardName" maxlength="50" value="<?= h($item['RewardName']) ?>" required>
            <?php if (isset($errors['RewardName'])): ?><div class="field-error"><?= h($errors['RewardName']) ?></div><?php endif; ?>
        </div>
        <div>
            <label for="reward-type">Reward Type</label>
            <select id="reward-type" name="RewardType" required>
                <?php foreach ($rewardTypes as $type): ?>
                    <option value="<?= h($type) ?>" <?= $item['RewardType'] === $type ? 'selected' : '' ?>><?= h($type) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['RewardType'])): ?><div class="field-error"><?= h($errors['RewardType']) ?></div><?php endif; ?>
        </div>
        <div class="voucher-field">
            <label for="reward-voucher-amount">Voucher Value (RM)</label>
            <input id="reward-voucher-amount" type="number" name="VoucherAmount" min="0.01" max="99999999.99" step="0.01" value="<?= h($item['VoucherAmount']) ?>">
            <?php if (isset($errors['VoucherAmount'])): ?><div class="field-error"><?= h($errors['VoucherAmount']) ?></div><?php endif; ?>
        </div>
        <div class="voucher-field">
            <label for="reward-voucher-scope">Voucher Applies To</label>
            <select id="reward-voucher-scope" name="VoucherScope">
                <?php foreach ($voucherScopes as $scope => $label): ?>
                    <option value="<?= h($scope) ?>" <?= $item['VoucherScope'] === $scope ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['VoucherScope'])): ?><div class="field-error"><?= h($errors['VoucherScope']) ?></div><?php endif; ?>
        </div>
        <div>
            <label for="reward-points">Points Required</label>
            <input id="reward-points" type="number" name="PointsRequired" min="0" step="1" value="<?= h($item['PointsRequired']) ?>" required>
            <?php if (isset($errors['PointsRequired'])): ?><div class="field-error"><?= h($errors['PointsRequired']) ?></div><?php endif; ?>
        </div>
        <div>
            <label for="reward-stock">Stock</label>
            <input id="reward-stock" type="number" name="Stock" min="0" step="1" value="<?= h($item['Stock']) ?>" required>
            <?php if (isset($errors['Stock'])): ?><div class="field-error"><?= h($errors['Stock']) ?></div><?php endif; ?>
        </div>
        <div class="form-actions" style="grid-column:1/-1">
            <button class="btn btn-primary" type="submit">Add Reward</button>
        </div>
    </form>
</div>
<script>
// JavaScript to toggle visibility and required attributes of voucher-specific fields based on the selected reward type. If "voucher" is selected, the voucher amount and scope fields are shown and required; if "Collectibles" is selected, those fields are hidden and not required.
const rewardTypeInput = document.querySelector('#reward-type');
const voucherFields = document.querySelectorAll('.voucher-field');
function toggleVoucherFields() {
    // Keep voucher-only inputs out of the form when staff chooses a physical collectible.
    const isVoucher = rewardTypeInput.value === 'voucher';
    for (const field of voucherFields) {
        field.hidden = !isVoucher;
        const input = field.querySelector('input, select');
        input.required = isVoucher;
    }
}
rewardTypeInput.addEventListener('change', toggleVoucherFields);
toggleVoucherFields();
</script>
<div class="card">
    <!-- The rewards table lists all available reward items, including their name, type, benefit (voucher amount and scope for vouchers), points required for redemption, and current stock. If no rewards have been added yet, a message is displayed indicating that. -->
    <h3>Reward Items</h3>
    <table>
        <thead><tr><th>Reward</th><th>Type</th><th>Benefit</th><th>Points Required</th><th>Stock</th></tr></thead>
        <tbody>
        <?php if (!$rewards): ?>
            <tr><td colspan="5" class="muted">No reward items have been added yet.</td></tr>
        <?php else: ?>
            <?php foreach ($rewards as $reward): ?>
                <tr>
                    <td><?= h($reward['RewardName']) ?></td>
                    <td><?= h($reward['RewardType']) ?></td>
                    <td>
                        <?php if ($reward['RewardType'] === 'voucher' && $reward['VoucherAmount'] !== null): ?>
                            <?= money_rm((float) $reward['VoucherAmount']) ?> · <?= h($voucherScopes[$reward['VoucherScope']] ?? 'Any purchase') ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td><?= (int) $reward['PointsRequired'] ?></td>
                    <td><?= (int) $reward['Stock'] ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
