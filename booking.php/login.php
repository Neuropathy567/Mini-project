<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(is_staff() ? '/admin/movies.php' : '/index.php');
}

$errors = [];
$email = '';

// The login form does not require the user to be logged in, so no auth check is performed here.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !str_contains($email, '@') || !str_contains($email, '.com')) {
        $errors[] = 'Enter a valid email that contains @ and .com.';
    }
    if ($password === '') {
        $errors[] = 'Password cannot be empty.';
    }

    if (!$errors) {
        $stmt = $conn->prepare("SELECT * FROM User WHERE UserEmail = ? AND MembershipStatus = 'Active'");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        // Verify the stored password hash rather than comparing plaintext credentials.
        if ($user && password_verify($password, $user['UserPassword'])) {
            login_user($user);
            redirect((int) $user['UserRole'] === 0 ? '/admin/movies.php' : '/index.php');
        }
        $errors[] = 'Incorrect email or password.';
    }
}

$pageTitle = 'Login';
$navActive = 'home';
require __DIR__ . '/includes/header.php';
// The login form does not require the user to be logged in, so no auth check is performed here.
?>
<div class="card auth-card">
    <h2>Welcome back</h2>
    <p class="muted">Staff: admin@cinema.com / admin123<br>Customer: alex@cinema.com / customer123</p>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <label>Email</label>
        <input type="email" name="email" value="<?= h($email) ?>" placeholder="Enter email address">
        <label style="margin-top:12px;display:block;">Password</label>
        <input type="password" name="password" placeholder="Enter password">
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Login</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
