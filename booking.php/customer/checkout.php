<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();
refresh_user_session($conn);

$booking = $_SESSION['booking'] ?? null;
if (!$booking) {
    $_SESSION['flash_error'] = 'Select seats before checkout.';
    redirect('/index.php');
}

$showtimeId = (int) $booking['showtime_id'];
$stmt = $conn->prepare("
    SELECT s.*, m.MovieName, h.HallType
    FROM Showtime s JOIN Movie m ON m.MovieID = s.MovieID JOIN Hall h ON h.HallID = s.HallID
    WHERE s.ShowtimeID = ?
");
$stmt->bind_param('i', $showtimeId);
$stmt->execute();
$show = $stmt->get_result()->fetch_assoc();

$foodItems = $conn->query('SELECT * FROM Food WHERE FoodQty > 0 ORDER BY FoodName')->fetch_all(MYSQLI_ASSOC);
$ticketSubtotal = 0.0;
foreach ($booking['tickets'] as $t) {
    $ticketSubtotal += (float) $t['price'];
}

$errors = [];
$promoCode = trim((string) ($_POST['promo'] ?? ''));
$foodQty = (array) ($_POST['food_qty'] ?? $_SESSION['food_cart'] ?? []);
$paymentMethod = (string) ($_POST['PaymentMethod'] ?? 'E-wallet');
$promo = null;
$discount = 0.0;
$foodTotal = 0.0;
$foodLines = [];

foreach ($foodItems as $food) {
    $qty = max(0, (int) ($foodQty[$food['FoodID']] ?? 0));
    if ($qty > 0) {
        if ($qty > (int) $food['FoodQty']) {
            $errors[] = $food['FoodName'] . ' does not have enough stock.';
            continue;
        }
        $sub = $qty * (float) $food['FoodPrice'];
        $foodTotal += $sub;
        $foodLines[] = ['food' => $food, 'qty' => $qty, 'sub' => $sub];
    }
}

if ($promoCode !== '') {
    $today = date('Y-m-d');
    $pstmt = $conn->prepare("SELECT * FROM Promotion WHERE PromoCode = ? AND Status = 'Active' AND ValidFrom <= ? AND ValidTo >= ?");
    $pstmt->bind_param('sss', $promoCode, $today, $today);
    $pstmt->execute();
    $promo = $pstmt->get_result()->fetch_assoc();
    if (!$promo) {
        $errors[] = 'Promotion code is invalid or expired.';
    } else {
        $base = $ticketSubtotal + $foodTotal;
        $discount = $promo['DiscountType'] === 'percent'
            ? round($base * ((float) $promo['DiscountValue'] / 100), 2)
            : (float) $promo['DiscountValue'];
        $discount = min($discount, $base);
    }
}

$grand = max(0, $ticketSubtotal + $foodTotal - $discount);
$methods = ['Credit card', 'Debit card', 'E-wallet', 'Bank'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay']) && !$errors) {
    csrf_verify();
    if (!in_array($paymentMethod, $methods, true)) {
        $errors[] = 'Select a valid payment method.';
    }
    if (!$errors) {
        $userId = (int) current_user()['UserID'];
        $conn->begin_transaction();
        try {
            $tierStmt = $conn->prepare('SELECT t.GetPointRate FROM User u JOIN UserTier t ON t.TierID = u.TierID WHERE u.UserID = ?');
            $tierStmt->bind_param('i', $userId);
            $tierStmt->execute();
            $rate = (float) ($tierStmt->get_result()->fetch_assoc()['GetPointRate'] ?? 1);
            $pointsEarned = (int) floor($ticketSubtotal * $rate);
            $promoId = $promo ? (int) $promo['PromoID'] : 0;
            $zeroPointsUsed = 0;
            $editOrder = (int) ($booking['edit_order'] ?? 0);

            if ($editOrder > 0) {
                $del = $conn->prepare('DELETE FROM Ticket WHERE OrderID = ?');
                $del->bind_param('i', $editOrder);
                $del->execute();
                $upd = $conn->prepare('UPDATE `Order` SET PointsUsed=?, PointsEarned=?, PaymentMethod=?, PaymentStatus=?, PromoID=NULLIF(?,0), DiscountAmount=?, TotalAmount=? WHERE OrderID=? AND UserID=? AND PaymentStatus="Pending"');
                $status = 'Paid';
                $upd->bind_param('issiiddii', $zeroPointsUsed, $pointsEarned, $paymentMethod, $status, $promoId, $discount, $grand, $editOrder, $userId);
                $upd->execute();
                $orderId = $editOrder;
            } else {
                $ins = $conn->prepare('INSERT INTO `Order` (UserID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount) VALUES (?, ?, ?, ?, ?, NULLIF(?,0), ?, ?)');
                $status = 'Paid';
                $ins->bind_param('iiissidd', $userId, $zeroPointsUsed, $pointsEarned, $paymentMethod, $status, $promoId, $discount, $grand);
                $ins->execute();
                $orderId = (int) $conn->insert_id;
            }

            $ticketIns = $conn->prepare('INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice) VALUES (?, ?, ?, ?, ?)');
            foreach ($booking['tickets'] as $ticket) {
                $ticketIns->bind_param('ssiid', $ticket['seat'], $ticket['type'], $orderId, $showtimeId, $ticket['price']);
                $ticketIns->execute();
            }

            $foodIns = $conn->prepare('INSERT INTO FoodOrderDetail (OrderID, FoodID, FoodStock, PointsPaid, SubTotal) VALUES (?, ?, ?, 0, ?)');
            $stockUpd = $conn->prepare('UPDATE Food SET FoodQty = FoodQty - ? WHERE FoodID = ? AND FoodQty >= ?');
            foreach ($foodLines as $line) {
                $fid = (int) $line['food']['FoodID'];
                $qty = (int) $line['qty'];
                $sub = (float) $line['sub'];
                $stockUpd->bind_param('iii', $qty, $fid, $qty);
                $stockUpd->execute();
                if ($stockUpd->affected_rows !== 1) {
                    throw new RuntimeException('Food stock changed. Please retry.');
                }
                $foodIns->bind_param('iiid', $orderId, $fid, $qty, $sub);
                $foodIns->execute();
            }

            $pts = $conn->prepare('UPDATE User SET PointsBalance = PointsBalance + ?, TotalPoints = TotalPoints + ? WHERE UserID = ?');
            $pts->bind_param('iii', $pointsEarned, $pointsEarned, $userId);
            $pts->execute();
            update_member_tier($conn, $userId);

            $clearHold = $conn->prepare('DELETE FROM SeatHold WHERE UserID = ? AND ShowtimeID = ?');
            $clearHold->bind_param('ii', $userId, $showtimeId);
            $clearHold->execute();

            $conn->commit();
            unset($_SESSION['booking'], $_SESSION['food_cart']);
            refresh_user_session($conn);
            $_SESSION['flash_success'] = 'Payment successful. Loyalty points awarded: ' . $pointsEarned;
            redirect('/customer/bookings.php');
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = 'Booking could not be completed. A selected seat may have just been taken.';
        }
    }
}

$pageTitle = 'Payment';
$navActive = 'bookings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <h3><?= h($show['MovieName']) ?></h3>
    <p class="muted"><?= h($show['ShowDate']) ?> <?= h(substr((string) $show['StartTime'], 0, 5)) ?></p>
    <ul>
        <?php foreach ($booking['tickets'] as $t): ?>
            <li><?= h($t['seat']) ?> · <?= h($t['type']) ?> · <?= money_rm((float) $t['price']) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <h3>Pre-order food</h3>
        <?php foreach ($foodItems as $food): ?>
            <div class="toolbar">
                <span><?= h($food['FoodName']) ?> (<?= h($food['FoodType']) ?>) · <?= money_rm((float) $food['FoodPrice']) ?> · stock <?= (int) $food['FoodQty'] ?></span>
                <input style="max-width:90px" type="number" min="0" max="<?= (int) $food['FoodQty'] ?>" name="food_qty[<?= (int) $food['FoodID'] ?>]" value="<?= (int) ($foodQty[$food['FoodID']] ?? 0) ?>">
            </div>
        <?php endforeach; ?>
        <label>Promo code</label>
        <input type="text" name="promo" value="<?= h($promoCode) ?>" placeholder="e.g. CINEMA10">
        <label style="margin-top:12px;display:block;">Payment method</label>
        <select name="PaymentMethod">
            <?php foreach ($methods as $m): ?>
                <option value="<?= h($m) ?>" <?= $paymentMethod === $m ? 'selected' : '' ?>><?= h($m) ?></option>
            <?php endforeach; ?>
        </select>
        <p>Tickets: <?= money_rm($ticketSubtotal) ?> · Food: <?= money_rm($foodTotal) ?> · Discount: <?= money_rm($discount) ?></p>
        <h3>Total <?= money_rm($grand) ?></h3>
        <div class="form-actions">
            <button class="btn btn-ghost" type="submit" name="recalc" value="1">Apply promo</button>
            <button class="btn btn-primary" type="submit" name="pay" value="1">Pay now</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
