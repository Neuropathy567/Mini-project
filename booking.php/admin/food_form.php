<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

$categories = ['Snacks', 'Main Course', 'Beverages'];
$id = (int) ($_GET['id'] ?? 0);
$item = [
    'FoodCode' => '',
    'FoodName' => '',
    'FoodType' => '',
    'FoodQty' => '',
    'FoodPrice' => '',
    'PointsRequired' => '0',
    'ExpiryDate' => '',
];
if ($id > 0) {
    $stmt = $conn->prepare('SELECT * FROM Food WHERE FoodID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    if ($found) {
        $item = $found;
    } else {
        $id = 0;
    }
}

$errors = [];
$today = date('Y-m-d');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $item['FoodName'] = trim((string) ($_POST['FoodName'] ?? ''));
    $item['FoodType'] = (string) ($_POST['FoodType'] ?? '');
    $item['FoodQty'] = trim((string) ($_POST['FoodQty'] ?? ''));
    $item['FoodPrice'] = trim((string) ($_POST['FoodPrice'] ?? ''));
    $item['PointsRequired'] = trim((string) ($_POST['PointsRequired'] ?? '0'));
    $item['ExpiryDate'] = (string) ($_POST['ExpiryDate'] ?? '');
    $item['FoodCode'] = trim((string) ($_POST['FoodCode'] ?? ''));

    // Validate the form inputs to ensure that required fields are filled and have valid values. 
    // Check for empty food name, valid category selection, non-negative stock quantity and price, and a valid expiry date if provided. 
    // If any validation fails, add an error message to the $errors array.
    if ($item['FoodName'] === '') {
        $errors['FoodName'] = 'Food name cannot be empty.';
    }
    if (!in_array($item['FoodType'], $categories, true)) {
        $errors['FoodType'] = 'Please select a category.';
    }
    if ($item['FoodQty'] === '' || (int) $item['FoodQty'] < 0) {
        $errors['FoodQty'] = 'Stock quantity cannot be empty or negative.';
    }
    if ($item['FoodPrice'] === '' || (float) $item['FoodPrice'] < 0) {
        $errors['FoodPrice'] = 'Price cannot be empty or negative.';
    }
    $pointsRequired = filter_var($item['PointsRequired'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0],
    ]);
    if ($pointsRequired === false) {
        $errors['PointsRequired'] = 'Points required must be a non-negative whole number.';
    }
    if ($item['ExpiryDate'] !== '') {
        // Expiry is optional, but a supplied date must be a real calendar date and not in the past.
        $expiryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $item['ExpiryDate']);
        if (!$expiryDate || $expiryDate->format('Y-m-d') !== $item['ExpiryDate']) {
            $errors['ExpiryDate'] = 'Enter a valid expiry date.';
        } elseif ($item['ExpiryDate'] < $today) {
            $errors['ExpiryDate'] = 'Expiry date cannot be in the past.';
        }
    }

    if (!$errors) {
        $qty = (int) $item['FoodQty'];
        $price = (float) $item['FoodPrice'];
        $points = (int) $pointsRequired;
        // Store an empty expiry as SQL NULL so items without a tracked expiry remain valid.
        $expiry = $item['ExpiryDate'] !== '' ? $item['ExpiryDate'] : null;
        if ($id > 0) {
            $stmt = $conn->prepare('UPDATE Food SET FoodCode=?, FoodName=?, FoodType=?, FoodQty=?, FoodPrice=?, PointsRequired=?, ExpiryDate=? WHERE FoodID=?');
            $stmt->bind_param('sssidisi', $item['FoodCode'], $item['FoodName'], $item['FoodType'], $qty, $price, $points, $expiry, $id);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Food item updated.';
        } else {
            $stmt = $conn->prepare('INSERT INTO Food (FoodCode, FoodName, FoodType, FoodQty, FoodPrice, PointsRequired, ExpiryDate) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('sssidis', $item['FoodCode'], $item['FoodName'], $item['FoodType'], $qty, $price, $points, $expiry);
            $stmt->execute();
            $newId = (int) $conn->insert_id;
            if ($item['FoodCode'] === '') {
                // Generate a readable code from the database ID only when staff leaves it blank.
                $code = 'F' . str_pad((string) (100 + $newId), 3, '0', STR_PAD_LEFT);
                $upd = $conn->prepare('UPDATE Food SET FoodCode=? WHERE FoodID=?');
                $upd->bind_param('si', $code, $newId);
                $upd->execute();
            }
            $_SESSION['flash_success'] = 'Food item added.';
        }
        redirect('/admin/food.php');
    }
}

$pageTitle = $id ? 'Edit Food' : 'Add Food';
$navActive = 'food';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="form-grid">
            <!-- The food form allows staff to add or edit a food item in the system. It includes fields for the food name, category, quantity, price, points required, expiry date, and an optional food code. The form uses CSRF protection and displays validation errors for each field if any validation fails. When submitted, the form processes the input and either updates an existing food item or adds a new one to the database. -->
            <div>
                <label>Food Name</label>
                <input type="text" name="FoodName" value="<?= h((string) $item['FoodName']) ?>" placeholder="Enter food name">
                <?php if (isset($errors['FoodName'])): ?><div class="field-error"><?= h($errors['FoodName']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Category</label>
                <select name="FoodType">
                    <option value="">Select category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat ?>" <?= $item['FoodType'] === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['FoodType'])): ?><div class="field-error"><?= h($errors['FoodType']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Quantity</label>
                <input type="number" min="0" name="FoodQty" value="<?= h((string) $item['FoodQty']) ?>">
                <?php if (isset($errors['FoodQty'])): ?><div class="field-error"><?= h($errors['FoodQty']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Price (RM)</label>
                <input type="number" min="0" step="0.01" name="FoodPrice" value="<?= h((string) $item['FoodPrice']) ?>">
                <?php if (isset($errors['FoodPrice'])): ?><div class="field-error"><?= h($errors['FoodPrice']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Expiry Date</label>
                <input type="date" name="ExpiryDate" min="<?= h($today) ?>" value="<?= h((string) $item['ExpiryDate']) ?>">
                <?php if (isset($errors['ExpiryDate'])): ?><div class="field-error"><?= h($errors['ExpiryDate']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Food ID / Code</label>
                <input type="text" name="FoodCode" value="<?= h((string) $item['FoodCode']) ?>" placeholder="e.g. F107">
            </div>
            <div>
                <label>Points Required</label>
                <input type="number" min="0" name="PointsRequired" value="<?= h((string) $item['PointsRequired']) ?>">
                <?php if (isset($errors['PointsRequired'])): ?><div class="field-error"><?= h($errors['PointsRequired']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= h(APP_BASE) ?>/admin/food.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Submit</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
