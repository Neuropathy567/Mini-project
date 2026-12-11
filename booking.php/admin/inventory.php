<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';

require_staff();

// Get all cinemas
$cinemas = $conn->query(
    'SELECT CinemaID, CinemaName, Location
     FROM Cinema
     ORDER BY Location'
)->fetch_all(MYSQLI_ASSOC);

// Selected cinema
$cinemaId = (int) ($_GET['cinema_id'] ?? $_POST['cinema_id'] ?? 0);

if ($cinemaId <= 0 && $cinemas) {
    $cinemaId = (int) $cinemas[0]['CinemaID'];
}

// Save inventory
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $cinemaId = (int) ($_POST['cinema_id'] ?? 0);
    $stocks = (array) ($_POST['stock'] ?? []);

    $validCinema = false;

    foreach ($cinemas as $cinema) {
        if ((int) $cinema['CinemaID'] === $cinemaId) {
            $validCinema = true;
            break;
        }
    }

    if (!$validCinema) {
        $_SESSION['flash_error'] = 'Please select a valid cinema.';
        redirect('/admin/inventory.php');
    }

    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare(
            'INSERT INTO CinemaFood (CinemaID, FoodID, FoodQty)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE FoodQty = VALUES(FoodQty)'
        );

        foreach ($stocks as $foodId => $quantity) {
            $foodId = (int) $foodId;

            if (
                $foodId <= 0
                || filter_var($quantity, FILTER_VALIDATE_INT) === false
                || (int) $quantity < 0
            ) {
                throw new RuntimeException(
                    'Stock quantity must be a non-negative whole number.'
                );
            }

            $quantity = (int) $quantity;

            $stmt->bind_param(
                'iii',
                $cinemaId,
                $foodId,
                $quantity
            );

            $stmt->execute();
        }

        $stmt->close();
        $conn->commit();

        $_SESSION['flash_success'] = 'Cinema inventory updated successfully.';

    } catch (Throwable $e) {
        $conn->rollback();

        $_SESSION['flash_error'] =
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to update cinema inventory.';
    }

    redirect('/admin/inventory.php?cinema_id=' . $cinemaId);
}

// Get selected cinema
$cinemaStmt = $conn->prepare(
    'SELECT CinemaID, CinemaName, Location
     FROM Cinema
     WHERE CinemaID = ?'
);

$cinemaStmt->bind_param('i', $cinemaId);
$cinemaStmt->execute();

$selectedCinema = $cinemaStmt->get_result()->fetch_assoc();
$cinemaStmt->close();

// Get food items and their stock for selected cinema
$stmt = $conn->prepare(
    'SELECT
        f.FoodID,
        f.FoodCode,
        f.FoodName,
        f.FoodType,
        f.FoodPrice,
        COALESCE(cf.FoodQty, 0) AS FoodQty
     FROM Food f
     LEFT JOIN CinemaFood cf
        ON f.FoodID = cf.FoodID
        AND cf.CinemaID = ?
     ORDER BY f.FoodCode, f.FoodID'
);

$stmt->bind_param('i', $cinemaId);
$stmt->execute();

$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Cinema Inventory';
$navActive = 'food';

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="toolbar">
    <div>
        <a
            class="btn btn-ghost"
            href="<?= h(APP_BASE) ?>/admin/food.php"
        >
            Back to Food List
        </a>
    </div>
</div>

<div class="card">
    <h2>Manage Cinema Inventory</h2>

    <form method="get" class="filter-bar">
        <div>
            <label>Select Cinema</label>

            <select name="cinema_id" onchange="this.form.submit()">
                <?php foreach ($cinemas as $cinema): ?>
                    <option
                        value="<?= (int) $cinema['CinemaID'] ?>"
                        <?= $cinemaId === (int) $cinema['CinemaID'] ? 'selected' : '' ?>
                    >
                        <?= h(
                            $cinema['CinemaName']
                            . ' - '
                            . $cinema['Location']
                        ) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button class="btn btn-primary" type="submit">
            View Inventory
        </button>
    </form>
</div>

<?php if ($selectedCinema): ?>

    <div class="card">
        <h3>
            <?= h($selectedCinema['CinemaName']) ?>
            - <?= h($selectedCinema['Location']) ?>
        </h3>

        <form method="post">
            <input
                type="hidden"
                name="csrf"
                value="<?= h(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="cinema_id"
                value="<?= (int) $cinemaId ?>"
            >

            <table>
                <thead>
                    <tr>
                        <th>Food ID</th>
                        <th>Food Name</th>
                        <th>Category</th>
                        <th>Price (RM)</th>
                        <th>Current Stock</th>
                        <th>Update Stock</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$items): ?>
                        <tr>
                            <td colspan="6">
                                No food items found.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($items as $item): ?>
                        <?php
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
                                <?= (int) $item['FoodQty'] ?>
                            </td>

                            <td>
                                <input
                                    type="number"
                                    name="stock[<?= (int) $item['FoodID'] ?>]"
                                    value="<?= (int) $item['FoodQty'] ?>"
                                    min="0"
                                    step="1"
                                    required
                                >
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="margin-top: 20px;">
                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Save Inventory
                </button>
            </div>
        </form>
    </div>

<?php else: ?>

    <div class="card">
        No cinema found. Please add a cinema first.
    </div>

<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
