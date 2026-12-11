<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';

require_staff();

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'delete'
) {
    csrf_verify();

    $id = (int) ($_POST['food_id'] ?? 0);

    if ($id > 0) {
        try {
            $stmt = $conn->prepare(
                'DELETE FROM Food WHERE FoodID = ?'
            );
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();

            $_SESSION['flash_success'] = 'Food item deleted.';
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash_error'] =
                'Unable to delete this food item because it may be used in existing orders.';
        }
    }

    redirect('/admin/food.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');

$sql = '
    SELECT
        FoodID,
        FoodCode,
        FoodName,
        FoodType,
        FoodPrice,
        PointsRequired,
        ExpiryDate
    FROM Food
    WHERE 1 = 1
';

$types = '';
$params = [];

if ($q !== '') {
    $sql .= ' AND (FoodName LIKE ? OR FoodCode LIKE ?)';
    $types .= 'ss';

    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}

if (
    in_array(
        $category,
        ['Snacks', 'Main Course', 'Beverages'],
        true
    )
) {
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
$stmt->close();

$pageTitle = 'Food List';
$navActive = 'food';

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="toolbar">
    <div>
        <a
            class="btn btn-ghost"
            href="<?= h(APP_BASE) ?>/admin/inventory.php"
        >
            Manage Cinema Inventory
        </a>
    </div>

    <a
        class="btn btn-primary"
        href="<?= h(APP_BASE) ?>/admin/food_form.php"
    >
        Add New Food
    </a>
</div>

<form class="filter-bar" method="get">
    <div>
        <label>Search Food</label>
        <input
            type="text"
            name="q"
            value="<?= h($q) ?>"
            placeholder="Search by food name or ID..."
        >
    </div>

    <div>
        <label>Category</label>
        <select name="category">
            <option value="">All Categories</option>

            <?php foreach (
                ['Snacks', 'Main Course', 'Beverages'] as $cat
            ): ?>
                <option
                    value="<?= h($cat) ?>"
                    <?= $category === $cat ? 'selected' : '' ?>
                >
                    <?= h($cat) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <button class="btn btn-primary" type="submit">
        Filter
    </button>

    <a
        class="btn btn-ghost"
        href="<?= h(APP_BASE) ?>/admin/food.php"
    >
        Clear
    </a>
</form>

<div class="card">
    <table>
        <thead>
            <tr>
                <th>Food ID</th>
                <th>Food Name</th>
                <th>Category</th>
                <th>Price (RM)</th>
                <th>Points Required</th>
                <th>Expiry Date</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>
            <?php if (!$items): ?>
                <tr>
                    <td colspan="7">
                        No food items found.
                    </td>
                </tr>
            <?php endif; ?>

            <?php foreach ($items as $item): ?>
                <?php
                $expiry = $item['ExpiryDate']
                    ? date(
                        'd M Y',
                        strtotime((string) $item['ExpiryDate'])
                    )
                    : '-';

                $foodCode = $item['FoodCode']
                    ?: (
                        'F' . str_pad(
                            (string) $item['FoodID'],
                            3,
                            '0',
                            STR_PAD_LEFT
                        )
                    );
                ?>

                <tr>
                    <td><?= h($foodCode) ?></td>

                    <td><?= h($item['FoodName']) ?></td>

                    <td><?= h($item['FoodType']) ?></td>

                    <td>
                        <?= number_format(
                            (float) $item['FoodPrice'],
                            2
                        ) ?>
                    </td>

                    <td>
                        <?= (int) $item['PointsRequired'] ?>
                    </td>

                    <td><?= h($expiry) ?></td>

                    <td>
                        <a
                            class="btn btn-link"
                            href="<?= h(APP_BASE) ?>/admin/food_form.php?id=<?= (int) $item['FoodID'] ?>"
                        >
                            Edit
                        </a>

                        <form
                            method="post"
                            style="display:inline"
                            onsubmit="return confirm('Delete this food item?');"
                        >
                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= h(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="delete"
                            >

                            <input
                                type="hidden"
                                name="food_id"
                                value="<?= (int) $item['FoodID'] ?>"
                            >

                            <button
                                class="btn btn-danger"
                                type="submit"
                            >
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
