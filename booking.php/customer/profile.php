<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$userId = (int) current_user()['UserID'];
$stmt = $conn->prepare('SELECT * FROM User WHERE UserID = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? 'save');
    // If the user chooses to delete their account, anonymize their personal details and retain booking and reward history.
    if ($action === 'delete_account') {
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare('SELECT UserID, UserRole FROM User WHERE UserID = ? FOR UPDATE');
            $lock->bind_param('i', $userId);
            $lock->execute();
            $lockedUser = $lock->get_result()->fetch_assoc();
            if (!$lockedUser || (int) $lockedUser['UserRole'] !== 1) {
                throw new RuntimeException('Only customer accounts can be deleted here.');
            }

            $cancelOrders = $conn->prepare("UPDATE `Order` SET PaymentStatus = 'Cancelled' WHERE UserID = ? AND PaymentStatus = 'Pending'");
            $cancelOrders->bind_param('i', $userId);
            $cancelOrders->execute();

            $removeHolds = $conn->prepare('DELETE FROM SeatHold WHERE UserID = ?');
            $removeHolds->bind_param('i', $userId);
            $removeHolds->execute();

            $deletedName = 'Deleted Account #' . $userId;
            $deletedEmail = 'deleted-' . $userId . '@deleted.invalid';
            $phone = null;
            $gender = null;
            $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
            $zeroPoints = 0;
            $inactive = 'Inactive';
            $anonymize = $conn->prepare('UPDATE User SET UserName = ?, UserEmail = ?, UserPhone = ?, UserGender = ?, UserPassword = ?, PointsBalance = ?, TotalPoints = ?, MembershipStatus = ? WHERE UserID = ? AND UserRole = 1');
            $anonymize->bind_param('sssssiisi', $deletedName, $deletedEmail, $phone, $gender, $passwordHash, $zeroPoints, $zeroPoints, $inactive, $userId);
            $anonymize->execute();
            if ($anonymize->affected_rows !== 1) {
                throw new RuntimeException('Account could not be deleted.');
            }

            $conn->commit();
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash_success'] = 'Your account has been deleted. Booking and reward history has been retained without your personal details.';
            redirect('/login.php');
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    } else {
        $name = trim((string) ($_POST['UserName'] ?? ''));
        $email = trim((string) ($_POST['UserEmail'] ?? ''));
        $phone = trim((string) ($_POST['UserPhone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($name === '') {
            $errors[] = 'Full name cannot be empty.';
        }
        if (!str_contains($email, '@') || !str_contains($email, '.com')) {
            $errors[] = 'Email must contain @ and .com.';
        }
        if ($phone === '') {
            $errors[] = 'Phone number cannot be empty.';
        }

        if (!$errors) {
            // An empty password field means the existing password hash should remain unchanged.
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $upd = $conn->prepare('UPDATE User SET UserName=?, UserEmail=?, UserPhone=?, UserPassword=? WHERE UserID=?');
                $upd->bind_param('ssssi', $name, $email, $phone, $hash, $userId);
            } else {
                $upd = $conn->prepare('UPDATE User SET UserName=?, UserEmail=?, UserPhone=? WHERE UserID=?');
                $upd->bind_param('sssi', $name, $email, $phone, $userId);
            }
            $upd->execute();
            // Refresh the session after saving so the header reflects the changed account details.
            refresh_user_session($conn);
            $_SESSION['flash_success'] = 'Profile updated.';
            redirect('/customer/profile.php');
        }
        $profile['UserName'] = $name;
        $profile['UserEmail'] = $email;
        $profile['UserPhone'] = $phone;
    }
}

$pageTitle = 'My Profile';
$navActive = 'profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card auth-card">
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <!-- The profile form allows customers to update their name, email, phone number, and optionally change their password. If the password field is left blank, the existing password remains unchanged. -->
    <form id="profile-form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <label>Full Name</label>
        <input type="text" name="UserName" value="<?= h($profile['UserName']) ?>">
        <label style="margin-top:12px;display:block;">Email</label>
        <input type="email" name="UserEmail" value="<?= h($profile['UserEmail']) ?>">
        <label style="margin-top:12px;display:block;">Phone</label>
        <input type="text" name="UserPhone" value="<?= h((string) ($profile['UserPhone'] ?? '')) ?>">
        <label style="margin-top:12px;display:block;">New password (optional)</label>
        <input type="password" name="password" placeholder="Leave blank to keep current password">
    </form>
    <?php if ((int) $profile['UserRole'] === 1): ?>
        <form id="delete-account-form" method="post" onsubmit="return window.confirm('Delete your account? Your personal details will be anonymized, and booking and reward history will be retained.') &amp;&amp; window.confirm('This action cannot be undone. Continue with account deletion?');">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_account">
        </form>
    <?php endif; ?>
    <div class="form-actions" style="justify-content:space-between">
        <?php if ((int) $profile['UserRole'] === 1): ?>
            <button class="btn btn-danger" type="submit" form="delete-account-form">Delete account</button>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit" form="profile-form">Save</button>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
