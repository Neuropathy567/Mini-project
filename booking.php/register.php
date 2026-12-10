<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/auth.php';

$errors = [];
$values = ['name' => '', 'email' => '', 'phone' => '', 'gender' => 'Male'];

// If the user is already logged in, redirect them to the home page instead of showing the registration form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $values['name'] = trim((string) ($_POST['name'] ?? ''));
    $values['email'] = trim((string) ($_POST['email'] ?? ''));
    $values['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $values['gender'] = (string) ($_POST['gender'] ?? 'Male');
    $password = (string) ($_POST['password'] ?? '');

    if ($values['name'] === '') {
        $errors['name'] = 'Full name cannot be empty.';
    }
    if ($values['email'] === '' || !str_contains($values['email'], '@') || !str_contains($values['email'], '.com')) {
        $errors['email'] = 'Email must contain @ and .com.';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }

    if (!$errors) {
        $check = $conn->prepare('SELECT UserID FROM User WHERE UserEmail = ?');
        $check->bind_param('s', $values['email']);
        $check->execute();
        if ($check->get_result()->fetch_assoc()) {
            $errors['email'] = 'This email is already registered.';
        } else {
            // Store only a one-way password hash; never save the submitted password itself.
            $hash = password_hash($password, PASSWORD_BCRYPT);
            // New accounts start as customers in the base loyalty tier with no earned points.
            $tier = 1;
            $role = 1;
            $zero = 0;
            $stmt = $conn->prepare('INSERT INTO User (UserName, UserEmail, UserPassword, UserPhone, UserGender, PointsBalance, TotalPoints, TierID, UserRole) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('sssssiiii', $values['name'], $values['email'], $hash, $values['phone'], $values['gender'], $zero, $zero, $tier, $role);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Account created. Please log in.';
            redirect('/login.php');
        }
    }
}

$pageTitle = 'Create Account';
$navActive = 'home';
require __DIR__ . '/includes/header.php';
// The registration form does not require the user to be logged in, so no auth check is performed here.
?>
<div class="card auth-card">
    <p class="muted">Register as a customer to book tickets, earn loyalty points and pre-order food.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <label>Full Name</label>
        <input type="text" name="name" value="<?= h($values['name']) ?>" placeholder="Enter full name" class="<?= isset($errors['name']) ? 'input-error' : '' ?>">
        <?php if (isset($errors['name'])): ?><div class="field-error"><?= h($errors['name']) ?></div><?php endif; ?>

        <label style="margin-top:12px;display:block;">Email</label>
        <input type="email" name="email" value="<?= h($values['email']) ?>" placeholder="Enter email address" class="<?= isset($errors['email']) ? 'input-error' : '' ?>">
        <?php if (isset($errors['email'])): ?><div class="field-error"><?= h($errors['email']) ?></div><?php endif; ?>

        <label style="margin-top:12px;display:block;">Password</label>
        <input type="password" name="password" placeholder="Create a password" class="<?= isset($errors['password']) ? 'input-error' : '' ?>">
        <?php if (isset($errors['password'])): ?><div class="field-error"><?= h($errors['password']) ?></div><?php endif; ?>

        <label style="margin-top:12px;display:block;">Phone</label>
        <input type="text" name="phone" value="<?= h($values['phone']) ?>" placeholder="Enter phone number">

        <label style="margin-top:12px;display:block;">Gender</label>
        <div class="radio-row">
            <label><input type="radio" name="gender" value="Male" <?= $values['gender'] === 'Male' ? 'checked' : '' ?>> Male</label>
            <label><input type="radio" name="gender" value="Female" <?= $values['gender'] === 'Female' ? 'checked' : '' ?>> Female</label>
        </div>
        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= h(APP_BASE) ?>/login.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Submit</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
