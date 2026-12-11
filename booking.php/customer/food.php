<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $quantities = [];
    // Store only selected IDs and quantities; checkout reloads prices and stock from the database.
    foreach ((array) ($_POST['food_qty'] ?? []) as $foodId => $quantity) {
        $foodId = (int) $foodId;
        $quantity = max(0, (int) $quantity);
        if ($foodId > 0 && $quantity > 0) {
            $quantities[$foodId] = $quantity;
        }
    }

    if (!$quantities) {
        $_SESSION['flash_error'] = 'Choose at least one food item to order.';
        redirect('/customer/food.php');
    }

    $_SESSION['food_cart'] = $quantities;
    $_SESSION['food_payment'] = [];
    $_SESSION['food_only_checkout'] = true;
    redirect('/customer/checkout.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');
// Build only the filters the customer selected; bind their values to keep the SQL structure fixed.
$sql = 'SELECT * FROM Food WHERE FoodQty > 0';
$types = '';
$params = [];
if ($q !== '') {
    $sql .= ' AND FoodName LIKE ?';
    $types .= 's';
    $like = '%' . $q . '%';
    $params[] = $like;
}
if (in_array($category, ['Snacks', 'Main Course', 'Beverages'], true)) {
    $sql .= ' AND FoodType = ?';
    $types .= 's';
    $params[] = $category;
}
$sql .= ' ORDER BY FoodID';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Food & Beverage';
$navActive = 'food';
require dirname(__DIR__) . '/includes/header.php';
?>
<form class="filter-bar" method="get">
    <!-- The food filter bar allows customers to search for food items by name and filter by category. The form submits via GET, and the selected filters are preserved in the input fields. -->
    <div>
        <label>Search Food</label>
        <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by food name">
    </div>
    <div>
        <label>Category</label>
        <select name="category">
            <option value="">All Categories</option>
            <?php foreach (['Snacks', 'Main Course', 'Beverages'] as $cat): ?>
                <option value="<?= $cat ?>" <?= $category === $cat ? 'selected' : '' ?>><?= $cat ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div></div>
    <button class="btn btn-primary" type="submit">Filter</button>
</form>
<p class="muted">Choose food and continue directly to payment. A movie ticket is not required.</p>
<form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div class="food-grid">
        <?php foreach ($items as $item):
            $low = (int) $item['FoodQty'] < 50;
            ?>
            <article class="food-card">
                <div class="body">
                    <!-- Food cards show cash price, stock, and any points redemption value configured by staff. -->
                    <h3><?= h($item['FoodName']) ?></h3>
                    <p class="muted"><?= h($item['FoodType']) ?> · <?= money_rm((float) $item['FoodPrice']) ?></p>
                    <?php if ((int) $item['PointsRequired'] > 0): ?>
                        <p class="muted">Also redeem for <?= (int) $item['PointsRequired'] ?> points each at checkout.</p>
                    <?php endif; ?>
                    <span class="badge <?= $low ? 'badge-warn' : 'badge-ok' ?>"><?= $low ? 'Low Stock' : 'Available' ?></span>
                    <div class="food-card-quantity">
                        <label for="food-<?= (int) $item['FoodID'] ?>">Quantity</label>
                        <input id="food-<?= (int) $item['FoodID'] ?>" type="number" min="0" max="<?= (int) $item['FoodQty'] ?>" name="food_qty[<?= (int) $item['FoodID'] ?>]" value="<?= (int) ($_SESSION['food_cart'][$item['FoodID']] ?? 0) ?>">
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($items): ?>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Order food</button>
        </div>
    <?php else: ?>
        <p class="muted">No food items are currently available.</p>
    <?php endif; ?>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
