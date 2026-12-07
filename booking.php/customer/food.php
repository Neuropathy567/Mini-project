<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$q = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');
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
<p class="muted">Add snacks during ticket checkout so they are packed with your reservation.</p>
<div class="food-grid">
    <?php foreach ($items as $item):
        $low = (int) $item['FoodQty'] < 50;
        ?>
        <article class="food-card">
            <div class="body">
                <h3><?= h($item['FoodName']) ?></h3>
                <p class="muted"><?= h($item['FoodType']) ?> · <?= money_rm((float) $item['FoodPrice']) ?></p>
                <span class="badge <?= $low ? 'badge-warn' : 'badge-ok' ?>"><?= $low ? 'Low Stock' : 'Available' ?></span>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
