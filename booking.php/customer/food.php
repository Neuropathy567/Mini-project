<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

/*
 * Load all cinemas.
 * Assumes Cinema has CinemaID and CinemaName columns.
 */
$cinemas = $conn->query(
    'SELECT CinemaID, CinemaName, Location
     FROM Cinema
     ORDER BY Location'
)->fetch_all(MYSQLI_ASSOC);

$cinemaId = (int) ($_GET['cinema_id'] ?? $_POST['cinema_id'] ?? $_SESSION['food_cinema_id'] ?? 0);

/*
 * Validate the selected cinema.
 */
$selectedCinema = null;

if ($cinemaId > 0) {
     $cinemaStmt = $conn->prepare(
        'SELECT CinemaID, CinemaName, Location
        FROM Cinema
        WHERE CinemaID = ?'
    );
    $cinemaStmt->bind_param('i', $cinemaId);
    $cinemaStmt->execute();
    $selectedCinema = $cinemaStmt->get_result()->fetch_assoc();

    if (!$selectedCinema) {
        $cinemaId = 0;
    }
}

/*
 * Handle food order submission.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (!$selectedCinema) {
        $_SESSION['flash_error'] = 'Please select a cinema first.';
        redirect('/customer/food.php');
    }

    $quantities = [];

    foreach ((array) ($_POST['food_qty'] ?? []) as $foodId => $quantity) {
        $foodId = (int) $foodId;
        $quantity = max(0, (int) $quantity);

        if ($foodId > 0 && $quantity > 0) {
            $quantities[$foodId] = $quantity;
        }
    }

    if (!$quantities) {
        $_SESSION['flash_error'] = 'Choose at least one food item to order.';
        redirect('/customer/food.php?cinema_id=' . $cinemaId);
    }

    /*
     * Store the selected cinema and food cart.
     * Checkout will reload prices and stock from the database.
     */
    $_SESSION['food_cinema_id'] = $cinemaId;
    $_SESSION['food_cart'] = $quantities;
    $_SESSION['food_payment'] = [];
    $_SESSION['food_only_checkout'] = true;

    redirect('/customer/checkout.php');
}

/*
 * Search and category filters.
 */
$q = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');

$items = [];

if ($selectedCinema) {
    /*
     * Food details are shared.
     * Stock is retrieved separately for the selected cinema.
     * COALESCE displays 0 if an inventory record does not exist.
     */
    $sql = "
        SELECT
            f.*,
            COALESCE(cf.FoodQty, 0) AS CinemaFoodQty
        FROM Food f
        LEFT JOIN CinemaFood cf
            ON cf.FoodID = f.FoodID
            AND cf.CinemaID = ?
        WHERE (f.ExpiryDate IS NULL OR f.ExpiryDate >= CURDATE())
    ";

    $types = 'i';
    $params = [$cinemaId];

    if ($q !== '') {
        $sql .= ' AND f.FoodName LIKE ?';
        $types .= 's';
        $params[] = '%' . $q . '%';
    }

    if (in_array($category, ['Snacks', 'Main Course', 'Beverages'], true)) {
        $sql .= ' AND f.FoodType = ?';
        $types .= 's';
        $params[] = $category;
    }

    $sql .= ' ORDER BY f.FoodType, f.FoodName';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = 'Food & Beverage';
$navActive = 'food';

require dirname(__DIR__) . '/includes/header.php';
?>

<h2>Choose Cinema</h2>

<form class="filter-bar" method="get">
    <div>
        <label for="cinema_id">Cinema</label>
        <select id="cinema_id" name="cinema_id" required>
            <option value="">Select a cinema</option>

            <?php foreach ($cinemas as $cinema): ?>
            <option
                value="<?= (int)$cinema['CinemaID'] ?>"
                <?= $cinemaId === (int)$cinema['CinemaID'] ? 'selected' : '' ?>
            >
                <?= h($cinema['CinemaName'] . ' - ' . $cinema['Location']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label for="q">Search Food</label>
        <input
            type="text"
            id="q"
            name="q"
            value="<?= h($q) ?>"
            placeholder="Search by food name"
        >
    </div>

    <div>
        <label for="category">Category</label>
        <select id="category" name="category">
            <option value="">All Categories</option>

            <?php foreach (['Snacks', 'Main Course', 'Beverages'] as $cat): ?>
                <option value="<?= h($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>>
                    <?= h($cat) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <button class="btn btn-primary" type="submit">Filter</button>
</form>

<?php if (!$selectedCinema): ?>

    <p class="muted">Please select a cinema to view its available food items.</p>

<?php else: ?>

    <h3>
        <?= h($selectedCinema['CinemaName'] . ' - ' . $selectedCinema['Location']) ?>
        - Food Menu
    </h3>

    <p class="muted">
        Food orders will be placed at this cinema. Stock availability is based on the selected cinema.
    </p>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="cinema_id" value="<?= $cinemaId ?>">

        <div class="food-grid">

            <?php foreach ($items as $item):
                $stock = max(0, (int) $item['CinemaFoodQty']);
                $low = $stock > 0 && $stock < 50;
                ?>

                <article class="food-card">
                    <div class="body">

                        <h3><?= h($item['FoodName']) ?></h3>

                        <p class="muted">
                            <?= h($item['FoodType']) ?>
                            ·
                            <?= money_rm((float) $item['FoodPrice']) ?>
                        </p>

                        <?php if ((int) $item['PointsRequired'] > 0): ?>
                            <p class="muted">
                                Also redeem for
                                <?= (int) $item['PointsRequired'] ?>
                                points each at checkout.
                            </p>
                        <?php endif; ?>

                        <?php if ($stock <= 0): ?>

                            <span class="badge badge-warn">Out of Stock</span>

                        <?php else: ?>

                            <span class="badge <?= $low ? 'badge-warn' : 'badge-ok' ?>">
                                <?= $low ? 'Low Stock' : 'Available' ?>
                            </span>

                        <?php endif; ?>

                        <p class="muted">
                            Available quantity: <?= $stock ?>
                        </p>

                        <div class="food-card-quantity">
                            <label for="food-<?= (int) $item['FoodID'] ?>">
                                Quantity
                            </label>

                            <input
                                id="food-<?= (int) $item['FoodID'] ?>"
                                type="number"
                                min="0"
                                max="<?= $stock ?>"
                                name="food_qty[<?= (int) $item['FoodID'] ?>]"
                                value="<?= (int) ($_SESSION['food_cart'][$item['FoodID']] ?? 0) ?>"
                                <?= $stock <= 0 ? 'disabled' : '' ?>
                            >
                        </div>

                    </div>
                </article>

            <?php endforeach; ?>

        </div>

        <?php if ($items): ?>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit">
                    Order Food
                </button>
            </div>

        <?php else: ?>

            <p class="muted">No food items are currently available.</p>

        <?php endif; ?>

    </form>

<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
