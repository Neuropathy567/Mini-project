<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();
refresh_user_session($conn);
$userId = (int) current_user()['UserID'];

$foodOnly = !empty($_SESSION['food_only_checkout']);
$booking = $foodOnly ? null : ($_SESSION['booking'] ?? null);
if (!$booking && !$foodOnly) {
    $_SESSION['flash_error'] = 'Select seats before checkout.';
    redirect('/index.php');
}

$showtimeId = $booking ? (int) $booking['showtime_id'] : 0;
$editingOrderId = (int) ($booking['edit_order'] ?? 0);
$show = null;
if ($booking) {
    $stmt = $conn->prepare("
        SELECT s.*, m.MovieName, h.HallType
        FROM Showtime s JOIN Movie m ON m.MovieID = s.MovieID JOIN Hall h ON h.HallID = s.HallID
        WHERE s.ShowtimeID = ?
    ");
    $stmt->bind_param('i', $showtimeId);
    $stmt->execute();
    $show = $stmt->get_result()->fetch_assoc();
}

$foodItems = $conn->query('SELECT * FROM Food ORDER BY FoodName')->fetch_all(MYSQLI_ASSOC);
$ticketSubtotal = 0.0;
foreach ($booking['tickets'] ?? [] as $t) {
    $ticketSubtotal += (float) $t['price'];
}

$errors = [];
$promoCode = trim((string) ($_POST['promo'] ?? ''));
$voucherRedemptionId = (int) ($_POST['VoucherRedemptionID'] ?? 0);
$foodQty = (array) ($_POST['food_qty'] ?? $_SESSION['food_cart'] ?? []);
$paymentMethod = (string) ($_POST['PaymentMethod'] ?? 'E-wallet');
$promo = null;
$discount = 0.0;
$voucherDiscount = 0.0;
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
if ($foodOnly && !$foodLines && !$errors) {
    $errors[] = 'Choose at least one available food item to order.';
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
        $promoIdForCheck = (int) $promo['PromoID'];
        $promoUsageStmt = $conn->prepare('SELECT OrderID FROM `Order` WHERE UserID = ? AND PromoID = ? AND OrderID <> ? LIMIT 1');
        $promoUsageStmt->bind_param('iii', $userId, $promoIdForCheck, $editingOrderId);
        $promoUsageStmt->execute();
        if ($promoUsageStmt->get_result()->fetch_assoc()) {
            $errors[] = 'You have already used this promotion code on your account.';
            $promo = null;
        } else {
            $base = $ticketSubtotal + $foodTotal;
            $discount = $promo['DiscountType'] === 'percent'
                ? round($base * ((float) $promo['DiscountValue'] / 100), 2)
                : (float) $promo['DiscountValue'];
            $discount = min($discount, $base);
        }
    }
}

$voucherStmt = $conn->prepare("
    SELECT r.RedemptionID, rw.RewardName, rw.VoucherAmount, rw.VoucherScope
    FROM Redemption r
    JOIN Reward rw ON rw.RewardID = r.RewardID
    WHERE r.UserID = ? AND r.Status = 'Available' AND rw.RewardType = 'voucher'
    ORDER BY r.RedemptionID
");
$voucherStmt->bind_param('i', $userId);
$voucherStmt->execute();
$availableVouchers = $voucherStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$orderSubtotal = $ticketSubtotal + $foodTotal;
$selectedVoucher = null;
if ($voucherRedemptionId > 0) {
    $selectedVoucherStmt = $conn->prepare("
        SELECT r.RedemptionID, rw.RewardName, rw.VoucherAmount, rw.VoucherScope
        FROM Redemption r
        JOIN Reward rw ON rw.RewardID = r.RewardID
        WHERE r.RedemptionID = ? AND r.UserID = ? AND r.Status = 'Available' AND rw.RewardType = 'voucher'
    ");
    $selectedVoucherStmt->bind_param('ii', $voucherRedemptionId, $userId);
    $selectedVoucherStmt->execute();
    $selectedVoucher = $selectedVoucherStmt->get_result()->fetch_assoc();

    if (!$selectedVoucher) {
        $errors[] = 'The selected reward voucher is no longer available.';
    } elseif ($selectedVoucher['VoucherAmount'] === null || (float) $selectedVoucher['VoucherAmount'] <= 0) {
        $errors[] = 'This reward voucher has no usable discount value. Please contact staff.';
    } else {
        $voucherEligibleSubtotal = match ($selectedVoucher['VoucherScope']) {
            'tickets' => $ticketSubtotal,
            'food' => $foodTotal,
            'all' => $orderSubtotal,
            default => 0.0,
        };
        if ($voucherEligibleSubtotal <= 0) {
            $voucherScopeLabel = ['tickets' => 'a ticket', 'food' => 'a food item', 'all' => 'an item'][$selectedVoucher['VoucherScope']] ?? 'an eligible item';
            $errors[] = 'This voucher requires ' . $voucherScopeLabel . ' in your order.';
        } elseif ($orderSubtotal <= $discount) {
            $errors[] = 'The promotion already covers this order, so the voucher cannot be applied.';
        } else {
            $voucherDiscount = min(
                (float) $selectedVoucher['VoucherAmount'],
                $voucherEligibleSubtotal,
                $orderSubtotal - $discount
            );
        }
    }
}

$totalDiscount = min($discount + $voucherDiscount, $orderSubtotal);
$grand = max(0, $orderSubtotal - $totalDiscount);
$methods = ['Credit card', 'Debit card', 'E-wallet', 'Bank'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay']) && !$errors) {
    csrf_verify();
    if (!in_array($paymentMethod, $methods, true)) {
        $errors[] = 'Select a valid payment method.';
    }
    if (!$errors) {
        $conn->begin_transaction();
        $voucherUnavailable = false;
        $promoUnavailable = false;
        try {
            if ($voucherRedemptionId > 0) {
                $lockVoucherStmt = $conn->prepare("
                    SELECT r.RedemptionID
                    FROM Redemption r
                    JOIN Reward rw ON rw.RewardID = r.RewardID
                    WHERE r.RedemptionID = ? AND r.UserID = ? AND r.Status = 'Available' AND rw.RewardType = 'voucher'
                    FOR UPDATE
                ");
                $lockVoucherStmt->bind_param('ii', $voucherRedemptionId, $userId);
                $lockVoucherStmt->execute();
                if (!$lockVoucherStmt->get_result()->fetch_assoc()) {
                    $voucherUnavailable = true;
                    throw new RuntimeException('The selected reward voucher is no longer available.');
                }
            }

            $userLockStmt = $conn->prepare('SELECT UserID FROM User WHERE UserID = ? FOR UPDATE');
            $userLockStmt->bind_param('i', $userId);
            $userLockStmt->execute();
            $userLockStmt->get_result()->fetch_assoc();

            $tierStmt = $conn->prepare('SELECT t.GetPointRate FROM User u JOIN UserTier t ON t.TierID = u.TierID WHERE u.UserID = ?');
            $tierStmt->bind_param('i', $userId);
            $tierStmt->execute();
            $rate = (float) ($tierStmt->get_result()->fetch_assoc()['GetPointRate'] ?? 1);
            $pointsEarned = (int) floor($ticketSubtotal * $rate);
            $promoId = $promo ? (int) $promo['PromoID'] : 0;
            $zeroPointsUsed = 0;
            $editOrder = $editingOrderId;

            if ($promoId > 0) {
                $promoUseCheck = $conn->prepare('SELECT OrderID FROM `Order` WHERE UserID = ? AND PromoID = ? AND OrderID <> ? LIMIT 1 FOR UPDATE');
                $promoUseCheck->bind_param('iii', $userId, $promoId, $editOrder);
                $promoUseCheck->execute();
                if ($promoUseCheck->get_result()->fetch_assoc()) {
                    $promoUnavailable = true;
                    throw new RuntimeException('This promotion code has already been used by this account.');
                }
            }

            if ($booking) {
                $activeTicketCheck = $conn->prepare("SELECT t.TicketID FROM Ticket t JOIN `Order` o ON o.OrderID = t.OrderID WHERE t.ShowtimeID=? AND t.SeatNumber=? AND t.OrderID<>? AND o.PaymentStatus NOT IN ('Cancelled', 'Refunded') FOR UPDATE");
                $holdCheck = $conn->prepare('SELECT HoldID FROM SeatHold WHERE ShowtimeID=? AND SeatNumber=? AND UserID=? AND ExpiresAt>=NOW() FOR UPDATE');
                $currentTicketCheck = $conn->prepare("SELECT t.TicketID FROM Ticket t JOIN `Order` o ON o.OrderID = t.OrderID WHERE t.OrderID=? AND t.ShowtimeID=? AND t.SeatNumber=? AND o.PaymentStatus='Pending' FOR UPDATE");
                foreach ($booking['tickets'] as $ticket) {
                    $seat = (string) $ticket['seat'];
                    $activeTicketCheck->bind_param('isi', $showtimeId, $seat, $editOrder);
                    $activeTicketCheck->execute();
                    if ($activeTicketCheck->get_result()->fetch_assoc()) {
                        throw new RuntimeException('Seat ' . $seat . ' is already booked.');
                    }

                    $holdCheck->bind_param('isi', $showtimeId, $seat, $userId);
                    $holdCheck->execute();
                    $hasHold = (bool) $holdCheck->get_result()->fetch_assoc();
                    if (!$hasHold && $editOrder > 0) {
                        $currentTicketCheck->bind_param('iis', $editOrder, $showtimeId, $seat);
                        $currentTicketCheck->execute();
                        $hasHold = (bool) $currentTicketCheck->get_result()->fetch_assoc();
                    }
                    if (!$hasHold) {
                        throw new RuntimeException('The seat hold expired. Please select your seats again.');
                    }
                }
            }

            if ($editOrder > 0) {
                $del = $conn->prepare('DELETE FROM Ticket WHERE OrderID = ?');
                $del->bind_param('i', $editOrder);
                $del->execute();
                $upd = $conn->prepare('UPDATE `Order` SET PointsUsed=?, PointsEarned=?, PaymentMethod=?, PaymentStatus=?, PromoID=NULLIF(?,0), DiscountAmount=?, TotalAmount=? WHERE OrderID=? AND UserID=? AND PaymentStatus="Pending"');
                $status = 'Paid';
                $upd->bind_param('issiiddii', $zeroPointsUsed, $pointsEarned, $paymentMethod, $status, $promoId, $totalDiscount, $grand, $editOrder, $userId);
                $upd->execute();
                $orderId = $editOrder;
            } else {
                $ins = $conn->prepare('INSERT INTO `Order` (UserID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount) VALUES (?, ?, ?, ?, ?, NULLIF(?,0), ?, ?)');
                $status = 'Paid';
                $ins->bind_param('iiissidd', $userId, $zeroPointsUsed, $pointsEarned, $paymentMethod, $status, $promoId, $totalDiscount, $grand);
                $ins->execute();
                $orderId = (int) $conn->insert_id;
            }

            if ($voucherRedemptionId > 0) {
                $useVoucherStmt = $conn->prepare("UPDATE Redemption SET Status = 'Used' WHERE RedemptionID = ? AND UserID = ? AND Status = 'Available'");
                $useVoucherStmt->bind_param('ii', $voucherRedemptionId, $userId);
                $useVoucherStmt->execute();
                if ($useVoucherStmt->affected_rows !== 1) {
                    $voucherUnavailable = true;
                    throw new RuntimeException('The selected reward voucher is no longer available.');
                }
            }

            if ($booking) {
                $ticketIns = $conn->prepare('INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice) VALUES (?, ?, ?, ?, ?)');
                foreach ($booking['tickets'] as $ticket) {
                    $ticketIns->bind_param('ssiid', $ticket['seat'], $ticket['type'], $orderId, $showtimeId, $ticket['price']);
                    $ticketIns->execute();
                }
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

            if ($booking) {
                $clearHold = $conn->prepare('DELETE FROM SeatHold WHERE UserID = ? AND ShowtimeID = ?');
                $clearHold->bind_param('ii', $userId, $showtimeId);
                $clearHold->execute();
            }

            $conn->commit();
            if ($foodOnly) {
                unset($_SESSION['food_only_checkout'], $_SESSION['food_cart']);
            } else {
                unset($_SESSION['booking'], $_SESSION['food_cart'], $_SESSION['food_only_checkout']);
            }
            refresh_user_session($conn);
            $_SESSION['flash_success'] = $foodOnly
                ? 'Food order placed successfully.'
                : 'Payment successful. Loyalty points awarded: ' . $pointsEarned;
            redirect('/customer/bookings.php');
        } catch (Throwable $e) {
            $conn->rollback();
            if ($promoUnavailable) {
                $errors[] = 'This promotion code was just used on your account. Please remove it or choose another code.';
            } elseif ($voucherUnavailable) {
                $errors[] = 'The selected voucher was just used or is no longer available. Please choose another voucher.';
            } else {
                $errors[] = $booking
                    ? 'Booking could not be completed. A selected seat may have just been taken.'
                    : 'Food order could not be completed. Please check the available stock and try again.';
            }
        }
    }
}

$pageTitle = 'Payment';
$navActive = 'bookings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <?php if ($booking): ?>
        <h3><?= h($show['MovieName']) ?></h3>
        <p class="muted"><?= h($show['ShowDate']) ?> <?= h(substr((string) $show['StartTime'], 0, 5)) ?> · <?= h($show['HallType']) ?></p>
        <ul>
            <?php foreach ($booking['tickets'] as $t): ?>
                <li><?= h($t['seat']) ?> · <?= h($t['type']) ?> · <?= money_rm((float) $t['price']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <h3>Food order</h3>
        <?php if ($foodLines): ?>
            <h4>Order details</h4>
            <ul>
                <?php foreach ($foodLines as $line): ?>
                    <li><?= h($line['food']['FoodName']) ?> × <?= (int) $line['qty'] ?> · <?= money_rm((float) $line['sub']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <h3><?= $foodOnly ? 'Add on' : 'Pre-order food' ?></h3>
        <?php foreach ($foodItems as $food): ?>
            <div class="toolbar">
                <span><?= h($food['FoodName']) ?> (<?= h($food['FoodType']) ?>) · <?= money_rm((float) $food['FoodPrice']) ?> · stock <?= (int) $food['FoodQty'] ?></span>
                <input style="max-width:90px" type="number" min="0" max="<?= (int) $food['FoodQty'] ?>" name="food_qty[<?= (int) $food['FoodID'] ?>]" value="<?= (int) ($foodQty[$food['FoodID']] ?? 0) ?>">
            </div>
        <?php endforeach; ?>
        <label for="reward-voucher">Reward voucher</label>
        <select id="reward-voucher" name="VoucherRedemptionID">
            <option value="0">No voucher</option>
            <?php foreach ($availableVouchers as $voucher): ?>
                <?php $voucherScopeLabel = ['all' => 'Any purchase', 'tickets' => 'Tickets only', 'food' => 'Food only'][$voucher['VoucherScope']] ?? 'Any purchase'; ?>
                <option value="<?= (int) $voucher['RedemptionID'] ?>" <?= $voucherRedemptionId === (int) $voucher['RedemptionID'] ? 'selected' : '' ?>>
                    <?= h($voucher['RewardName']) ?> — <?= money_rm((float) $voucher['VoucherAmount']) ?> off (<?= h($voucherScopeLabel) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (!$availableVouchers): ?><p class="muted">No unused reward vouchers are available.</p><?php endif; ?>
        <label>Promo code</label>
        <input type="text" name="promo" value="<?= h($promoCode) ?>" placeholder="e.g. CINEMA10">
        <label style="margin-top:12px;display:block;">Payment method</label>
        <select name="PaymentMethod">
            <?php foreach ($methods as $m): ?>
                <option value="<?= h($m) ?>" <?= $paymentMethod === $m ? 'selected' : '' ?>><?= h($m) ?></option>
            <?php endforeach; ?>
        </select>
        <p>Tickets: <?= money_rm($ticketSubtotal) ?> · Food: <?= money_rm($foodTotal) ?> · Promo: <?= money_rm($discount) ?> · Voucher: <?= money_rm($voucherDiscount) ?></p>
        <h3>Total <?= money_rm($grand) ?></h3>
        <div class="form-actions">
            <button class="btn btn-ghost" type="submit" name="recalc" value="1">Apply discounts</button>
            <button class="btn btn-primary" type="submit" name="pay" value="1">Pay now</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
