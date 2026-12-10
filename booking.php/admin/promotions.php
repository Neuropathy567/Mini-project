<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM Promotion WHERE PromoID = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Promotion deleted.';
        redirect('/admin/promotions.php');
    }
    if ($action === 'generate') {
        // Use random bytes rather than a predictable timestamp for generated codes.
        $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $name = 'Auto promo ' . $code;
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+30 days'));
        $type = 'percent';
        $value = 10.00;
        $status = 'Active';
        $stmt = $conn->prepare('INSERT INTO Promotion (PromoCode, PromoName, DiscountType, DiscountValue, ValidFrom, ValidTo, Status) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssdsss', $code, $name, $type, $value, $from, $to, $status);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Generated promotion code: ' . $code;
        redirect('/admin/promotions.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $code = strtoupper(trim((string) ($_POST['PromoCode'] ?? '')));
    $name = trim((string) ($_POST['PromoName'] ?? ''));
    $type = (string) ($_POST['DiscountType'] ?? 'percent');
    $value = (float) ($_POST['DiscountValue'] ?? 0);
    $from = (string) ($_POST['ValidFrom'] ?? '');
    $to = (string) ($_POST['ValidTo'] ?? '');
    $status = (string) ($_POST['Status'] ?? 'Active');
    $today = date('Y-m-d');
    // Parse and round-trip dates to reject malformed dates that PHP might otherwise normalize.
    $fromDate = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
    $toDate = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
    // Validate that all required fields are present and that the dates are valid and in the correct order. Ensure that the discount value is non-negative. If any validation fails, set an error message in the session and redirect back to the promotions page.
    if (!$code || !$name || !$from || !$to || $value < 0) {
        $_SESSION['flash_error'] = 'Please complete all promotion fields.';
    } elseif (!$fromDate || $fromDate->format('Y-m-d') !== $from || !$toDate || $toDate->format('Y-m-d') !== $to) {
        $_SESSION['flash_error'] = 'Enter valid promotion dates.';
    } elseif ($from < $today || $to < $today) {
        $_SESSION['flash_error'] = 'Promotion dates cannot be in the past.';
    } elseif ($to <= $from) {
        $_SESSION['flash_error'] = 'Valid to date must be after valid from date.';
    } else {
        if ($id > 0) {
            $stmt = $conn->prepare('UPDATE Promotion SET PromoCode=?, PromoName=?, DiscountType=?, DiscountValue=?, ValidFrom=?, ValidTo=?, Status=? WHERE PromoID=?');
            $stmt->bind_param('sssdsssi', $code, $name, $type, $value, $from, $to, $status, $id);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Promotion updated.';
        } else {
            $stmt = $conn->prepare('INSERT INTO Promotion (PromoCode, PromoName, DiscountType, DiscountValue, ValidFrom, ValidTo, Status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('sssdsss', $code, $name, $type, $value, $from, $to, $status);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Promotion created.';
        }
    }
    redirect('/admin/promotions.php');
}

$promos = $conn->query('SELECT * FROM Promotion ORDER BY PromoID DESC')->fetch_all(MYSQLI_ASSOC);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($promos as $p) {
    if ((int) $p['PromoID'] === $editId) {
        $edit = $p;
        break;
    }
}

$pageTitle = 'Promotions';
$navActive = 'promos';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="toolbar">
    <!-- The promotions page allows staff to manage promotion codes, including creating new promotions, editing existing ones, and deleting them. Staff can also auto-generate a promotion code with default settings. The page displays a form for adding or editing promotions, with fields for the promo code, name, discount type and value, validity dates, and status. Below the form is a table listing all existing promotions with options to edit or delete each one. -->
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="generate">
        <button class="btn btn-ghost" type="submit">Auto-generate promo code</button>
    </form>
</div>
<div class="card" style="margin-bottom:18px">
    <!-- The promotion form allows staff to create or edit a promotion code. It includes fields for the promo code, promotion name, discount type (percent or fixed), discount value, validity dates (from and to), and status (active or inactive). The form uses CSRF protection and pre-fills fields with existing data when editing a promotion. JavaScript is used to ensure that the "Valid To" date is always after the "Valid From" date and that both dates are not in the past. -->
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= $edit ? (int) $edit['PromoID'] : 0 ?>">
        <div>
            <label>Promo code</label>
            <input type="text" name="PromoCode" value="<?= h($edit['PromoCode'] ?? '') ?>">
        </div>
        <div>
            <label>Promotion name</label>
            <input type="text" name="PromoName" value="<?= h($edit['PromoName'] ?? '') ?>">
        </div>
        <div>
            <label>Discount type</label>
            <select name="DiscountType">
                <option value="percent" <?= ($edit['DiscountType'] ?? '') === 'percent' ? 'selected' : '' ?>>Percent</option>
                <option value="fixed" <?= ($edit['DiscountType'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed (RM)</option>
            </select>
        </div>
        <div>
            <label>Discount value</label>
            <input type="number" step="0.01" min="0" name="DiscountValue" value="<?= h((string) ($edit['DiscountValue'] ?? '10')) ?>">
        </div>
        <div>
            <label>Valid from</label>
            <input type="date" name="ValidFrom" min="<?= h(date('Y-m-d')) ?>" value="<?= h($edit['ValidFrom'] ?? '') ?>">
        </div>
        <div>
            <label>Valid to</label>
            <input type="date" name="ValidTo" min="<?= h(date('Y-m-d')) ?>" value="<?= h($edit['ValidTo'] ?? '') ?>">
        </div>
        <div>
            <label>Status</label>
            <select name="Status">
                <option value="Active">Active</option>
                <option value="Inactive" <?= ($edit['Status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div class="form-actions" style="align-self:end">
            <button class="btn btn-primary" type="submit"><?= $edit ? 'Update' : 'Create' ?></button>
        </div>
    </form>
</div>
<script>
// JavaScript to ensure that the "Valid To" date is always after the "Valid From" date and that both dates are not in the past. When the "Valid From" date changes, the minimum allowed "Valid To" date is updated to be at least one day after the selected "Valid From" date or today's date, whichever is later. This prevents staff from creating promotions with invalid date ranges.
const validFromInput = document.querySelector('[name="ValidFrom"]');
const validToInput = document.querySelector('[name="ValidTo"]');
const promotionToday = validFromInput.min;
function nextDate(value) {
    // Date inputs use calendar dates; midnight avoids timezone shifts when adding one day.
    const date = new Date(value + 'T00:00:00');
    date.setDate(date.getDate() + 1);
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0')
    ].join('-');
}
function updateValidToMinimum() {
    const afterValidFrom = validFromInput.value ? nextDate(validFromInput.value) : promotionToday;
    validToInput.min = afterValidFrom > promotionToday ? afterValidFrom : promotionToday;
}
validFromInput.addEventListener('change', updateValidToMinimum);
updateValidToMinimum();
</script>
<div class="card">
    <!-- The promotions table lists all existing promotion codes, including their code, name, discount type and value, validity dates, and status. Each promotion has options to edit or delete it. The table is populated with data from the database and allows staff to manage promotions efficiently. -->
    <table>
        <thead><tr><th>Code</th><th>Name</th><th>Discount</th><th>Validity</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($promos as $p): ?>
            <tr>
                <td><?= h($p['PromoCode']) ?></td>
                <td><?= h($p['PromoName']) ?></td>
                <td><?= $p['DiscountType'] === 'percent' ? h($p['DiscountValue']) . '%' : money_rm((float) $p['DiscountValue']) ?></td>
                <td><?= h($p['ValidFrom']) ?> to <?= h($p['ValidTo']) ?></td>
                <td><?= h($p['Status']) ?></td>
                <td>
                    <a class="btn btn-link" href="?edit=<?= (int) $p['PromoID'] ?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete promotion?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $p['PromoID'] ?>">
                        <button class="btn btn-danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
