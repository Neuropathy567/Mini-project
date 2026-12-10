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

$pageTitle = 'My Profile';
$navActive = 'profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card auth-card">
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    // The profile form allows customers to update their name, email, phone number, and optionally change their password. If the password field is left blank, the existing password remains unchanged.
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <label>Full Name</label>
        <input type="text" name="UserName" value="<?= h($profile['UserName']) ?>">
        <label style="margin-top:12px;display:block;">Email</label>
        <input type="email" name="UserEmail" value="<?= h($profile['UserEmail']) ?>">
        <label style="margin-top:12px;display:block;">Phone</label>
        <input type="text" name="UserPhone" value="<?= h((string) ($profile['UserPhone'] ?? '')) ?>">
        <label style="margin-top:12px;display:block;">New password (optional)</label>
        <input type="password" name="password" placeholder="Leave blank to keep current password">
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Save</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
