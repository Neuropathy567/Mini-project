<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_verify();
    $id = (int) ($_POST['food_id'] ?? 0);
    $stmt = $conn->prepare('DELETE FROM Food WHERE FoodID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $_SESSION['flash_success'] = 'Food item deleted.';
    redirect('/admin/food.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');

$sql = 'SELECT * FROM Food WHERE 1=1';
$types = '';
$params = [];
if ($q !== '') {
    // Match both the display name and the staff-facing code using the same search term.
    $sql .= ' AND (FoodName LIKE ? OR FoodCode LIKE ?)';
    $types .= 'ss';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
if (in_array($category, ['Snacks', 'Main Course', 'Beverages'], true)) {
    $sql .= ' AND FoodType = ?';
    $types .= 's';
    $params[] = $category;
}
$sql .= ' ORDER BY FoodCode, FoodID';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($statusFilter === 'Available') {
    // Keep the stock threshold consistent with the badges shown in this list.
    $items = array_values(array_filter($items, fn($i) => (int) $i['FoodQty'] >= 50));
} elseif ($statusFilter === 'Low Stock') {
    $items = array_values(array_filter($items, fn($i) => (int) $i['FoodQty'] < 50));
}

$pageTitle = 'Food List';
$navActive = 'food';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="toolbar">
    <div></div>
    <a class="btn btn-primary" href="<?= h(APP_BASE) ?>/admin/food_form.php">Add New Food</a>
</div>
<form class="filter-bar" method="get">
    <div>
        <label>Search Food</label>
        <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by food name or ID...">
    </div>
    <div>
        <!-- The category filter allows staff to filter the food list by category (Snacks, Main Course, Beverages). The selected category is preserved in the dropdown after form submission. -->
        <label>Category</label>
        <select name="category">
            <option value="">All Categories</option>
            <?php foreach (['Snacks', 'Main Course', 'Beverages'] as $cat): ?>
                <option value="<?= $cat ?>" <?= $category === $cat ? 'selected' : '' ?>><?= $cat ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <!-- The status filter allows staff to filter the food list by availability status (Available or Low Stock). The selected status is preserved in the dropdown after form submission. -->
        <label>Status</label>
        <select name="status">
            <option value="">All Status</option>
            <option value="Available" <?= $statusFilter === 'Available' ? 'selected' : '' ?>>Available</option>
            <option value="Low Stock" <?= $statusFilter === 'Low Stock' ? 'selected' : '' ?>>Low Stock</option>
        </select>
    </div>
    <button class="btn btn-primary" type="submit">Filter</button>
</form>
<div class="card">
    <!-- The food list table displays all food items in the system, including their ID, name, category, quantity, expiry date, availability status, and actions (Edit/Delete). Staff can manage food items efficiently using this interface. The table is populated with data from the database and allows filtering by search term, category, and status. -->
    <table>
        <thead>
        <tr>
            <th>Food ID</th>
            <th>Food Name</th>
            <th>Category</th>
            <th>Quantity</th>
            <th>Expiry Date</th>
            <th>Availability</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $item):
            $low = (int) $item['FoodQty'] < 50;
            $expiry = $item['ExpiryDate'] ? date('d M Y', strtotime((string) $item['ExpiryDate'])) : '-';
            ?>
            <tr>
                <td><?= h($item['FoodCode'] ?: ('F' . str_pad((string) $item['FoodID'], 3, '0', STR_PAD_LEFT))) ?></td>
                <td><?= h($item['FoodName']) ?></td>
                <td><?= h($item['FoodType']) ?></td>
                <td><?= (int) $item['FoodQty'] ?></td>
                <td><?= h($expiry) ?></td>
                <td>
                    <span class="badge <?= $low ? 'badge-warn' : 'badge-ok' ?>"><?= $low ? 'Low Stock' : 'Available' ?></span>
                </td>
                <td>
                    <a class="btn btn-link" href="<?= h(APP_BASE) ?>/admin/food_form.php?id=<?= (int) $item['FoodID'] ?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete this food item?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="food_id" value="<?= (int) $item['FoodID'] ?>">
                        <button class="btn btn-danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
