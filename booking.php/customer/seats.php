<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$showtimeId = (int) ($_GET['showtime'] ?? 0);
$editOrder = (int) ($_GET['order'] ?? 0);
$stmt = $conn->prepare("
    SELECT s.*, m.MovieName, h.HallType, h.RowsCount, h.SeatsPerRow
    FROM Showtime s
    JOIN Movie m ON m.MovieID = s.MovieID
    JOIN Hall h ON h.HallID = s.HallID
    WHERE s.ShowtimeID = ?
");
$stmt->bind_param('i', $showtimeId);
$stmt->execute();
$show = $stmt->get_result()->fetch_assoc();
if (!$show) {
    $_SESSION['flash_error'] = 'Showtime not found.';
    redirect('/index.php');
}

$userId = (int) current_user()['UserID'];
// Expired holds must be removed before current availability is calculated.
$conn->query("DELETE FROM SeatHold WHERE ExpiresAt < NOW()");

$taken = [];
// Cancelled/refunded tickets remain in history but must not block their seats.
$tstmt = $conn->prepare("SELECT t.SeatNumber FROM Ticket t JOIN `Order` o ON o.OrderID = t.OrderID WHERE t.ShowtimeID = ? AND o.PaymentStatus NOT IN ('Cancelled', 'Refunded')");
$tstmt->bind_param('i', $showtimeId);
$tstmt->execute();
foreach ($tstmt->get_result() as $row) {
    $taken[$row['SeatNumber']] = 'taken';
}

$hstmt = $conn->prepare('SELECT SeatNumber, UserID FROM SeatHold WHERE ShowtimeID = ? AND ExpiresAt >= NOW()');
$hstmt->bind_param('i', $showtimeId);
$hstmt->execute();
foreach ($hstmt->get_result() as $row) {
    $taken[$row['SeatNumber']] = ((int) $row['UserID'] === $userId) ? 'mine' : 'held';
}

$currentSeats = [];
if ($editOrder > 0) {
    // Temporarily free this customer's own pending seats while they choose replacements.
    $ostmt = $conn->prepare("SELECT t.SeatNumber FROM Ticket t JOIN `Order` o ON o.OrderID = t.OrderID WHERE o.OrderID = ? AND o.UserID = ? AND o.PaymentStatus = 'Pending'");
    $ostmt->bind_param('ii', $editOrder, $userId);
    $ostmt->execute();
    foreach ($ostmt->get_result() as $row) {
        $currentSeats[] = $row['SeatNumber'];
        unset($taken[$row['SeatNumber']]);
    }
}

$rows = range('A', chr(ord('A') + (int) $show['RowsCount'] - 1));
$cols = (int) $show['SeatsPerRow'];
$errors = [];

// The seat selection form is submitted via POST, and the selected seats are held for 5 minutes while the user completes checkout.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $selected = array_values(array_filter(array_map('strval', (array) ($_POST['seats'] ?? []))));
    $types = (array) ($_POST['types'] ?? []);
    if (!$selected) {
        $errors[] = 'Please select at least one available seat.';
    }

    $validTypes = ['Adult', 'Student', 'OKU'];
    $tickets = [];
    foreach ($selected as $seat) {
        $type = (string) ($types[$seat] ?? 'Adult');
        if (!in_array($type, $validTypes, true)) {
            $type = 'Adult';
        }
        $multiplier = $type === 'Adult' ? 1.0 : 0.8;
        $tickets[] = [
            'seat' => $seat,
            'type' => $type,
            'price' => round((float) $show['BasePrice'] * $multiplier, 2),
        ];
    }

    if (!$errors) {
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM SeatHold WHERE ExpiresAt < NOW()");
            $clear = $conn->prepare('DELETE FROM SeatHold WHERE UserID = ? AND ShowtimeID = ?');
            $clear->bind_param('ii', $userId, $showtimeId);
            $clear->execute();

            $check = $conn->prepare("SELECT t.TicketID FROM Ticket t JOIN `Order` o ON o.OrderID = t.OrderID WHERE t.ShowtimeID = ? AND t.SeatNumber = ? AND o.PaymentStatus NOT IN ('Cancelled', 'Refunded') FOR UPDATE");
            $hold = $conn->prepare('INSERT INTO SeatHold (ShowtimeID, SeatNumber, UserID, ExpiresAt) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))');
            // Hold the entire selection in one transaction so partial seat selections are not left behind.
            foreach ($tickets as $ticket) {
                if (in_array($ticket['seat'], $currentSeats, true)) {
                    continue;
                }
                $check->bind_param('is', $showtimeId, $ticket['seat']);
                $check->execute();
                if ($check->get_result()->fetch_assoc()) {
                    throw new RuntimeException('Seat ' . $ticket['seat'] . ' is already booked.');
                }
                $hold->bind_param('isi', $showtimeId, $ticket['seat'], $userId);
                $hold->execute();
                $check->bind_param('is', $showtimeId, $ticket['seat']);
                $check->execute();
                if ($check->get_result()->fetch_assoc()) {
                    throw new RuntimeException('Seat ' . $ticket['seat'] . ' is already booked.');
                }
            }
            $conn->commit();
            unset($_SESSION['food_only_checkout']);
            $_SESSION['booking'] = [
                'showtime_id' => $showtimeId,
                'tickets' => $tickets,
                'edit_order' => $editOrder,
            ];
            redirect('/customer/checkout.php');
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Select Seats';
$navActive = 'home';
require dirname(__DIR__) . '/includes/header.php';
?>
<!-- The seat selection page shows the movie name, showtime details, and a visual seat map. Customers can select available seats and specify ticket types before proceeding to checkout. -->
<div class="card">
    <h2><?= h($show['MovieName']) ?></h2>
    <p class="muted"><?= h($show['ShowDate']) ?> · <?= h(substr((string) $show['StartTime'], 0, 5)) ?> · <?= h($show['HallType']) ?> · <?= money_rm((float) $show['BasePrice']) ?></p>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <div class="screen">SCREEN</div>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="seat-map">
            <?php foreach ($rows as $rowLetter): ?>
                <div class="seat-row">
                    <strong><?= $rowLetter ?></strong>
                    <?php for ($c = 1; $c <= $cols; $c++):
                        $seat = $rowLetter . $c;
                        $state = $taken[$seat] ?? '';
                        ?>
                        <button type="button"
                                class="seat <?= h($state) ?>"
                                data-seat="<?= h($seat) ?>"
                                <?= $state === 'taken' || $state === 'held' ? 'disabled' : '' ?>><?= $c ?></button>
                    <?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="ticket-types"></div>
        <p class="muted">Grey seats are reserved. Purple seats are held for you. Student/OKU tickets are 20% off.</p>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Continue to payment</button>
        </div>
    </form>
</div>
<script>
window.preselectedSeats = <?= json_encode($currentSeats) ?>;
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
