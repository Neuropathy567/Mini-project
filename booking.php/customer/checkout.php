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

// The booking array contains the selected showtime, tickets, and any order being edited. If editing an existing order, the order ID is included to allow reuse of the pending order.

$showtimeId = $booking ? (int) $booking['showtime_id'] : 0;
$editingOrderId = (int) ($booking['edit_order'] ?? 0);
$show = null;
$cinemaId = 0;

if ($booking) {
    $stmt = $conn->prepare("
        SELECT s.*, m.MovieName, h.HallType,
               h.CinemaID, c.CinemaName, c.Location
        FROM Showtime s
        JOIN Movie m ON m.MovieID = s.MovieID
        JOIN Hall h ON h.HallID = s.HallID
        JOIN Cinema c ON c.CinemaID = h.CinemaID
        WHERE s.ShowtimeID = ?
    ");
    $stmt->bind_param('i', $showtimeId);
    $stmt->execute();
    $show = $stmt->get_result()->fetch_assoc();

    if (!$show) {
        exit('Selected showtime could not be found.');
    }

    $cinemaId = (int) $show['CinemaID'];
} else {
    // Food-only orders must use the cinema selected on the food page.
    $cinemaId = (int) ($_SESSION['food_cinema_id'] ?? 0);

    if ($cinemaId <= 0) {
        $_SESSION['flash_error'] = 'Please select a cinema before ordering food.';
        redirect('/customer/food.php');
    }

    $cinemaStmt = $conn->prepare(
        'SELECT CinemaID, CinemaName, Location FROM Cinema WHERE CinemaID = ?'
    );
    $cinemaStmt->bind_param('i', $cinemaId);
    $cinemaStmt->execute();
    $selectedCinema = $cinemaStmt->get_result()->fetch_assoc();

    if (!$selectedCinema) {
        unset($_SESSION['food_cinema_id']);
        $_SESSION['flash_error'] = 'Selected cinema is unavailable. Please choose again.';
        redirect('/customer/food.php');
    }
}
$foodStmt = $conn->prepare("
    SELECT f.*, cf.FoodQty AS CinemaFoodQty
    FROM Food f
    JOIN CinemaFood cf ON cf.FoodID = f.FoodID
    WHERE cf.CinemaID = ?
      AND cf.FoodQty > 0
      AND (f.ExpiryDate IS NULL OR f.ExpiryDate >= CURDATE())
    ORDER BY f.FoodName
");
$foodStmt->bind_param('i', $cinemaId);
$foodStmt->execute();
$foodItems = $foodStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$ticketSubtotal = 0.0;
// Ticket and food totals are calculated separately so promo and voucher scopes can be enforced.
if ($booking) {
foreach ($booking['tickets'] ?? [] as $t) {
    $ticketSubtotal += (float) $t['price'];
}
}
$errors = [];
$promoCode = trim((string) ($_POST['promo'] ?? ''));
$voucherRedemptionId = (int) ($_POST['VoucherRedemptionID'] ?? 0);
$foodQty = (array) ($_POST['food_qty'] ?? $_SESSION['food_cart'] ?? []);
$foodPaymentSelection = (array) ($_POST['food_payment'] ?? $_SESSION['food_payment'] ?? []);
$paymentMethod = (string) ($_POST['PaymentMethod'] ?? 'E-wallet');
$promo = null;
$discount = 0.0;
$voucherDiscount = 0.0;
$foodTotal = 0.0;
$foodPointsTotal = 0;
$pointsBalance = (int) current_user()['PointsBalance'];
$foodLines = [];
$foodPaymentModes = [];

// Validate food quantities and payment modes, and calculate the food subtotal and points required. The food payment modes are stored in the session so they can be reused if the form is reloaded due to validation errors.
foreach ($foodItems as $food) {
    $foodId = (int) $food['FoodID'];
    $qty = max(0, (int) ($foodQty[$food['FoodID']] ?? 0));
    $requestedMode = $foodPaymentSelection[$foodId] ?? 'cash';
    $paymentMode = is_string($requestedMode) ? $requestedMode : '';
    if (!in_array($paymentMode, ['cash', 'points'], true)) {
        if ($qty > 0) {
            $errors[] = 'Select a valid payment option for ' . $food['FoodName'] . '.';
        }
        $paymentMode = 'cash';
    }

    $pointsRequired = (int) $food['PointsRequired'];
    if ($paymentMode === 'points' && $pointsRequired <= 0) {
        if ($qty > 0) {
            $errors[] = $food['FoodName'] . ' cannot be redeemed with points.';
        }
        $paymentMode = 'cash';
    }
    $foodPaymentModes[$foodId] = $paymentMode;

    if ($qty > 0) {
        if ($qty > (int) $food['CinemaFoodQty']) {
            $errors[] = $food['FoodName'] . ' does not have enough stock.';
            continue;
        }
        $pointsPaid = $paymentMode === 'points' ? $qty * $pointsRequired : 0;
        $sub = $paymentMode === 'cash' ? $qty * (float) $food['FoodPrice'] : 0.0;
        $foodPointsTotal += $pointsPaid;
        $foodTotal += $sub;
        $foodLines[] = [
            'food' => $food,
            'qty' => $qty,
            'sub' => $sub,
            'points_paid' => $pointsPaid,
            'payment_mode' => $paymentMode,
        ];
    }
}
$_SESSION['food_payment'] = $foodPaymentModes;
if ($foodPointsTotal > 0 && $foodPointsTotal > $pointsBalance) {
    $errors[] = 'Not enough loyalty points for the selected food. You have ' . $pointsBalance . ' points available.';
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
        // Orders retain PromoID after cancellation, so any prior recorded use consumes this code for the account.
        $promoUsageStmt = $conn->prepare('SELECT OrderID FROM `Order` WHERE UserID = ? AND PromoID = ? AND OrderID <> ? LIMIT 1');
        $promoUsageStmt->bind_param('iii', $userId, $promoIdForCheck, $editingOrderId);
        $promoUsageStmt->execute();
        if ($promoUsageStmt->get_result()->fetch_assoc()) {
            $errors[] = 'You have already used this promotion code on your account.';
            $promo = null;
        } else {
            $base = $ticketSubtotal + $foodTotal;
            if ($base <= 0) {
                $errors[] = 'Promotion codes require an order with a cash subtotal.';
                $promo = null;
            } else {
                $discount = $promo['DiscountType'] === 'percent'
                    ? round($base * ((float) $promo['DiscountValue'] / 100), 2)
                    : (float) $promo['DiscountValue'];
                $discount = min($discount, $base);
            }
        }
    }
}

// Fetch all available vouchers for this user to display in the checkout form. The voucher's discount amount and scope are used to calculate the final order total.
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

// The order subtotal is the sum of ticket and food totals before any discounts. Voucher eligibility is checked against the subtotal of the applicable items (tickets, food, or all).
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

    // Validate the selected voucher against the order subtotal and its scope. If the voucher is not applicable, an error is added to the errors array.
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
        $insufficientFoodPoints = false;
        try {
            if ($voucherRedemptionId > 0) {
                // Lock the redemption before payment and mark it used in the same transaction as the order.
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

            // Serialize this account's payments so two concurrent checkouts cannot reuse one promo code.
            $userLockStmt = $conn->prepare('SELECT UserID FROM User WHERE UserID = ? FOR UPDATE');
            $userLockStmt->bind_param('i', $userId);
            $userLockStmt->execute();
            $userLockStmt->get_result()->fetch_assoc();

            $memberStmt = $conn->prepare('SELECT u.PointsBalance, t.GetPointRate FROM User u JOIN UserTier t ON t.TierID = u.TierID WHERE u.UserID = ?');
            $memberStmt->bind_param('i', $userId);
            $memberStmt->execute();
            $member = $memberStmt->get_result()->fetch_assoc();
            if (!$member) {
                throw new RuntimeException('Customer account could not be found.');
            }
            if ($foodPointsTotal > 0 && $foodPointsTotal > (int) $member['PointsBalance']) {
                $insufficientFoodPoints = true;
                throw new RuntimeException('Not enough loyalty points for the selected food.');
            }
            $rate = (float) $member['GetPointRate'];
            // Earn points from cash-paid tickets and food. Points-paid food is excluded
            // because only the cash purchase amount can earn loyalty points.
            $eligiblePurchaseSubtotal = $ticketSubtotal + $foodTotal;
            $pointsEarned = (int) floor($eligiblePurchaseSubtotal * $rate);
            $promoId = $promo ? (int) $promo['PromoID'] : 0;
            $editOrder = $editingOrderId;

            // Check if the promo code has already been used by this account in another order. If so, mark it as unavailable and throw an exception to rollback the transaction.
            if ($promoId > 0) {
                $promoUseCheck = $conn->prepare('SELECT OrderID FROM `Order` WHERE UserID = ? AND PromoID = ? AND OrderID <> ? LIMIT 1 FOR UPDATE');
                $promoUseCheck->bind_param('iii', $userId, $promoId, $editOrder);
                $promoUseCheck->execute();
                if ($promoUseCheck->get_result()->fetch_assoc()) {
                    $promoUnavailable = true;
                    throw new RuntimeException('This promotion code has already been used by this account.');
                }
            }

            // Check that all selected seats are still held by this user and not booked by another user. If any seat is no longer held, throw an exception to rollback the transaction.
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
                // Reuse a pending order only when the customer is completing a seat-change checkout.
                $del = $conn->prepare('DELETE FROM Ticket WHERE OrderID = ?');
                $del->bind_param('i', $editOrder);
                $del->execute();
                $upd = $conn->prepare('
                UPDATE `Order`
                SET PointsUsed = ?,
                    PointsEarned = ?,
                    PaymentMethod = ?,
                    PaymentStatus = ?,
                    PromoID = NULLIF(?, 0),
                    DiscountAmount = ?,
                    TotalAmount = ?,
                    CinemaID = ?
                WHERE OrderID = ?
                AND UserID = ?
                AND PaymentStatus = "Pending"
                ');

            $status = 'Paid';

            $upd->bind_param(
                'iissiddiii',
                $foodPointsTotal,
                $pointsEarned,
                $paymentMethod,
                $status,
                $promoId,
                $totalDiscount,
                $grand,
                $cinemaId,
                $editOrder,
                $userId
            );

            $upd->execute();

            if ($upd->affected_rows !== 1) {
                throw new RuntimeException('Pending order could not be updated.');
            }

            $orderId = $editOrder;
            } else {
               $ins = $conn->prepare('
                 INSERT INTO `Order`
                (UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod,
                PaymentStatus, PromoID, DiscountAmount, TotalAmount)
                VALUES (?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?)
                ');
                $status = 'Paid';

                $ins->bind_param(
                'iiiissidd',
                $userId,
                $cinemaId,
                $foodPointsTotal,
                $pointsEarned,
                $paymentMethod,
                $status,
                $promoId,
                $totalDiscount,
                $grand
            );
                $ins->execute();
                $orderId = (int) $conn->insert_id;
            }

            // Mark the selected voucher as used in the same transaction as the order. If the voucher is no longer available, mark it as unavailable and throw an exception to rollback the transaction.
            if ($voucherRedemptionId > 0) {
                $useVoucherStmt = $conn->prepare("UPDATE Redemption SET Status = 'Used' WHERE RedemptionID = ? AND UserID = ? AND Status = 'Available'");
                $useVoucherStmt->bind_param('ii', $voucherRedemptionId, $userId);
                $useVoucherStmt->execute();
                if ($useVoucherStmt->affected_rows !== 1) {
                    $voucherUnavailable = true;
                    throw new RuntimeException('The selected reward voucher is no longer available.');
                }
            }

            // Insert tickets for the order if there are any selected seats. Each ticket is associated with the order ID, showtime ID, seat number, ticket type, and ticket price. If any seat is no longer available, an exception is thrown to rollback the transaction.
            if ($booking) {
                $ticketIns = $conn->prepare('INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice) VALUES (?, ?, ?, ?, ?)');
                foreach ($booking['tickets'] as $ticket) {
                    $ticketIns->bind_param('ssiid', $ticket['seat'], $ticket['type'], $orderId, $showtimeId, $ticket['price']);
                    $ticketIns->execute();
                }
            }

            
            // Record each food line and deduct stock from the selected cinema.
            $foodIns = $conn->prepare(
                'INSERT INTO FoodOrderDetail
                (OrderID, FoodID, FoodStock, PointsPaid, SubTotal)
                VALUES (?, ?, ?, ?, ?)'
            );

          $stockCheck = $conn->prepare('
            SELECT FoodQty
            FROM CinemaFood
            WHERE CinemaID = ?
            AND FoodID = ?
            FOR UPDATE
        ');

            $stockUpd = $conn->prepare('
                UPDATE CinemaFood
                SET FoodQty = FoodQty - ?
                WHERE CinemaID = ?
                AND FoodID = ?
                AND FoodQty >= ?
            ');

            foreach ($foodLines as $line) {
                $fid = (int) $line['food']['FoodID'];
                $qty = (int) $line['qty'];
                $pointsPaid = (int) $line['points_paid'];
                $sub = (float) $line['sub'];

                // Lock and check the selected cinema's stock.
                $stockCheck->bind_param('ii', $cinemaId, $fid);
                $stockCheck->execute();

                $stockRow = $stockCheck->get_result()->fetch_assoc();

                if (!$stockRow || (int) $stockRow['FoodQty'] < $qty) {
                    throw new RuntimeException(
                        'Insufficient stock for ' . $line['food']['FoodName'] . '.'
                    );
                }

                // Deduct the stock.
               $stockUpd->bind_param(
                    'iiii',
                    $qty,
                    $cinemaId,
                    $fid,
                    $qty
                );

                $stockUpd->execute();

                if ($stockUpd->affected_rows !== 1) {
                    throw new RuntimeException(
                        'Food stock changed. Please retry.'
                    );
                }

                // Save food order details.
                $foodIns->bind_param(
                    'iiiid',
                    $orderId,
                    $fid,
                    $qty,
                    $pointsPaid,
                    $sub
                );
                $foodIns->execute();
            }

            $foodIns->close();
            $stockCheck->close();
            $stockUpd->close();

            // If the order is a booking, clear any seat holds for this user and showtime.

            
               

            // If the order is a booking, clear any seat holds for this user and showtime. This ensures that the seats are no longer held after the order is completed.
            if ($booking) {
                $clearHold = $conn->prepare('DELETE FROM SeatHold WHERE UserID = ? AND ShowtimeID = ?');
                $clearHold->bind_param('ii', $userId, $showtimeId);
                $clearHold->execute();
            }

            // Commit the transaction and clear the session variables for the booking and food cart. Refresh the user session to reflect any changes in points or tier. Set a success message in the session and redirect to the bookings page.
            $conn->commit();
            if ($foodOnly) {
                unset(
                    $_SESSION['food_only_checkout'],
                    $_SESSION['food_cart'],
                    $_SESSION['food_payment'],
                    $_SESSION['food_cinema_id']
                );
            } else {
                unset(
                    $_SESSION['booking'],
                    $_SESSION['food_cart'],
                    $_SESSION['food_only_checkout'],
                    $_SESSION['food_payment']
                );
            }
            refresh_user_session($conn);
            $foodPointsMessage = $foodPointsTotal > 0
                ? ' Food redeemed with ' . $foodPointsTotal . ' points.'
                : '';
            $_SESSION['flash_success'] = $foodOnly
                ? 'Food order placed successfully. Loyalty points awarded: ' . $pointsEarned . '.' . $foodPointsMessage
                : 'Payment successful. Loyalty points awarded: ' . $pointsEarned . '.' . $foodPointsMessage;
                redirect('/customer/bookings.php');
            } catch (Throwable $e) {
            $conn->rollback();

            error_log('CHECKOUT ERROR: ' . $e->getMessage());

            if ($promoUnavailable) {
                $errors[] = 'This promotion code was just used on your account. Please remove it or choose another code.';
            } elseif ($voucherUnavailable) {
                $errors[] = 'The selected voucher was just used or is no longer available. Please choose another voucher.';
            } elseif ($insufficientFoodPoints) {
                $errors[] = 'Not enough loyalty points for the selected food. Please adjust the payment option or quantity.';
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
    <!-- The checkout form displays the selected movie and showtime details, the list of selected tickets with their seat numbers, types, and prices, or the food order details if it's a food-only order. It also shows any errors that occurred during the checkout process. The form allows the user to apply a promo code, select a reward voucher, choose a payment method, and submit the payment. -->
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
            <p class="muted">
                Cinema:
                <?= h($booking ? $show['CinemaName'] : $selectedCinema['CinemaName']) ?>
                —
                <?= h($booking ? $show['Location'] : $selectedCinema['Location']) ?>
            </p>
        <?php if ($foodLines): ?>
            <h4>Order details</h4>
            <ul>
                <?php foreach ($foodLines as $line): ?>
                    <li>
                        <?= h($line['food']['FoodName']) ?> × <?= (int) $line['qty'] ?> ·
                        <?= (int) $line['points_paid'] > 0
                            ? (int) $line['points_paid'] . ' points'
                            : money_rm((float) $line['sub']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <!-- CSRF token is included in the form to protect against cross-site request forgery attacks. The token is generated and verified on the server side to ensure that the form submission is legitimate. -->
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <h3><?= $foodOnly ? 'Add on' : 'Pre-order food' ?></h3>
        <?php foreach ($foodItems as $food): ?>
            <?php
            $foodId = (int) $food['FoodID'];
            $pointsRequired = (int) $food['PointsRequired'];
            $selectedFoodPayment = $foodPaymentModes[$foodId] ?? 'cash';
            $selectedFoodQty = max(0, (int) ($foodQty[$food['FoodID']] ?? 0));
             $availableFoodQty = max(0, (int) $food['CinemaFoodQty']);
            ?>
            <div class="food-checkout-row">
                <span class="food-checkout-description"><?= h($food['FoodName']) ?> (<?= h($food['FoodType']) ?>) · <?= money_rm((float) $food['FoodPrice']) ?> · stock <?= $availableFoodQty ?></span>
                <div class="food-checkout-controls">
                    <?php if ($pointsRequired > 0): ?>
                        <div class="food-checkout-control food-payment-control">
                            <label for="food-payment-<?= $foodId ?>">Pay with</label>
                            <select id="food-payment-<?= $foodId ?>" name="food_payment[<?= $foodId ?>]">
                                <option value="cash" <?= $selectedFoodPayment === 'cash' ? 'selected' : '' ?>>Cash (<?= money_rm((float) $food['FoodPrice']) ?>)</option>
                                <option value="points" <?= $selectedFoodPayment === 'points' ? 'selected' : '' ?>>Points (<?= $pointsRequired ?>)</option>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="food-checkout-control food-quantity-control">
                        <input
                            id="food-qty-<?= $foodId ?>"
                            type="number"
                            name="food_qty[<?= $foodId ?>]"
                            min="0"
                            max="<?= $availableFoodQty ?>"
                            value="<?= $selectedFoodQty ?>"
                            aria-label="Quantity for <?= h($food['FoodName']) ?>"
                        >
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <!-- The reward voucher selection allows customers to choose from their available reward vouchers to apply a discount to their order. If no vouchers are available, a message is displayed indicating that there are no unused reward vouchers. -->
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
        <!-- The order summary displays the subtotal for tickets and food, the total discounts applied from promotions and vouchers, and the final grand total to be paid. Customers can apply discounts or proceed to pay for their order. -->
        <p>Tickets: <?= money_rm($ticketSubtotal) ?> · Food: <?= money_rm($foodTotal) ?> · Food paid with points: <?= $foodPointsTotal ?> · Promo: <?= money_rm($discount) ?> · Voucher: <?= money_rm($voucherDiscount) ?></p>
        <p class="muted">Available points: <?= $pointsBalance ?></p>
        <h3>Total <?= money_rm($grand) ?></h3>
        <div class="form-actions">
            <button class="btn btn-ghost" type="submit" name="recalc" value="1">Apply discounts</button>
            <button class="btn btn-primary" type="submit" name="pay" value="1">Pay now</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
