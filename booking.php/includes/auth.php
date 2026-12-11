<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const SESSION_IDLE_SECONDS = 900; // 15 minutes

if (!empty($_SESSION['LAST_ACTIVITY']) && (time() - (int) $_SESSION['LAST_ACTIVITY'] > SESSION_IDLE_SECONDS)) {
    // Destroy the expired identity, then start a clean session for the one-time message.
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['flash_error'] = 'Your session expired after 15 minutes of inactivity. Please log in again.';
}
$_SESSION['LAST_ACTIVITY'] = time();

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_staff(): bool
{
    $user = current_user();
    return $user !== null && (int) $user['UserRole'] === 0;
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['flash_error'] = 'Please log in to continue.';
        redirect('/login.php');
    }

    // Check if the logged-in user's account is still active.
    global $conn;
    $userId = (int) current_user()['UserID'];
    $stmt = $conn->prepare('SELECT MembershipStatus FROM User WHERE UserID = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $result->free();
    $stmt->close();
    if (!$user || $user['MembershipStatus'] !== 'Active') {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash_error'] = 'This account is no longer active. Please log in with an active account.';
        redirect('/login.php');
    }
}

function require_staff(): void
{
    require_login();
    if (!is_staff()) {
        $_SESSION['flash_error'] = 'Staff access only.';
        redirect('/index.php');
    }
}

function login_user(array $user): void
{
    // Rotate the session identifier after authentication to prevent session fixation.
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'UserID' => (int) $user['UserID'],
        'UserName' => $user['UserName'],
        'UserEmail' => $user['UserEmail'],
        'UserRole' => (int) $user['UserRole'],
        'TierID' => (int) $user['TierID'],
        'PointsBalance' => (int) $user['PointsBalance'],
        'TotalPoints' => (int) $user['TotalPoints'],
    ];
    $_SESSION['UserId'] = (int) $user['UserID'];
    $_SESSION['Username'] = $user['UserName'];
}

function refresh_user_session(mysqli $conn): void
{
    if (!is_logged_in()) {
        return;
    }
    $id = (int) current_user()['UserID'];
    // Reload mutable account fields so point or profile changes appear immediately in the session.
    $stmt = $conn->prepare('SELECT UserID, UserName, UserEmail, UserRole, TierID, PointsBalance, TotalPoints FROM User WHERE UserID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $result->free();
    $stmt->close();
    if ($user) {
        login_user($user);
    }
}

function flash(string $key): ?string
{
    if (empty($_SESSION[$key])) {
        return null;
    }
    // Flash messages are consumed once so they do not repeat on later page loads.
    $msg = (string) $_SESSION[$key];
    unset($_SESSION[$key]);
    return $msg;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_verify(): void
{
    $token = $_POST['csrf'] ?? '';
    // Constant-time comparison avoids leaking how much of a submitted token matched.
    if (!hash_equals(csrf_token(), (string) $token)) {
        http_response_code(400);
        exit('Invalid request token.');
    }
}

function update_member_tier(mysqli $conn, int $userId): void
{
    $stmt = $conn->prepare('SELECT TotalPoints FROM User WHERE UserID = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $result->free();
    $stmt->close();
    $points = (int) ($row['TotalPoints'] ?? 0);

    // Choose the highest tier threshold reached by the member's lifetime points.
    $tierStmt = $conn->prepare('SELECT TierID FROM UserTier WHERE RequiredPoints <= ? ORDER BY RequiredPoints DESC LIMIT 1');
    $tierStmt->bind_param('i', $points);
    $tierStmt->execute();
    $tierResult = $tierStmt->get_result();
    $tier = $tierResult->fetch_assoc();
    $tierResult->free();
    $tierStmt->close();
    if (!$tier) {
        $lowestTierStmt = $conn->prepare('SELECT TierID FROM UserTier ORDER BY RequiredPoints ASC LIMIT 1');
        $lowestTierStmt->execute();
        $lowestTierResult = $lowestTierStmt->get_result();
        $tier = $lowestTierResult->fetch_assoc();
        $lowestTierResult->free();
        $lowestTierStmt->close();
    }
    if ($tier) {
        $tierId = (int) $tier['TierID'];
        $upd = $conn->prepare('UPDATE User SET TierID = ? WHERE UserID = ?');
        $upd->bind_param('ii', $tierId, $userId);
        $upd->execute();
    }
}
