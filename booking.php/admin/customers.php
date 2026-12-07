<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'delete') {
        $id = (int) ($_POST['user_id'] ?? 0);
        if ($id !== (int) current_user()['UserID']) {
            $stmt = $conn->prepare('UPDATE User SET MembershipStatus = ? WHERE UserID = ?');
            $status = 'Inactive';
            $stmt->bind_param('si', $status, $id);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Membership deactivated.';
        }
        redirect('/admin/customers.php');
    }
    if ($action === 'save') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $name = trim((string) ($_POST['UserName'] ?? ''));
        $email = trim((string) ($_POST['UserEmail'] ?? ''));
        $phone = trim((string) ($_POST['UserPhone'] ?? ''));
        $tier = (int) ($_POST['TierID'] ?? 1);
        $points = max(0, (int) ($_POST['PointsBalance'] ?? 0));
        $total = max(0, (int) ($_POST['TotalPoints'] ?? 0));
        if ($name !== '' && str_contains($email, '@') && str_contains($email, '.com')) {
            if ($id > 0) {
                $stmt = $conn->prepare('UPDATE User SET UserName=?, UserEmail=?, UserPhone=?, TierID=?, PointsBalance=?, TotalPoints=? WHERE UserID=? AND UserRole=1');
                $stmt->bind_param('sssiiii', $name, $email, $phone, $tier, $points, $total, $id);
                $stmt->execute();
                update_member_tier($conn, $id);
                $_SESSION['flash_success'] = 'Customer updated.';
            } else {
                $hash = password_hash('customer123', PASSWORD_BCRYPT);
                $gender = 'Male';
                $role = 1;
                $stmt = $conn->prepare('INSERT INTO User (UserName, UserEmail, UserPassword, UserPhone, UserGender, PointsBalance, TotalPoints, TierID, UserRole) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('sssssiiii', $name, $email, $hash, $phone, $gender, $points, $total, $tier, $role);
                $stmt->execute();
                $_SESSION['flash_success'] = 'Customer created. Default password: customer123';
            }
        } else {
            $_SESSION['flash_error'] = 'Name and a valid email (@ and .com) are required.';
        }
        redirect('/admin/customers.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT u.*, t.TierName FROM User u JOIN UserTier t ON t.TierID = u.TierID WHERE u.UserRole = 1";
$types = '';
$params = [];
if ($q !== '') {
    $sql .= ' AND (u.UserName LIKE ? OR u.UserEmail LIKE ? OR u.UserPhone LIKE ?)';
    $types = 'sss';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}
$sql .= ' ORDER BY u.UserID DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$tiers = $conn->query('SELECT * FROM UserTier ORDER BY RequiredPoints')->fetch_all(MYSQLI_ASSOC);
$editId = (int) ($_GET['edit'] ?? 0);
$editUser = null;
foreach ($users as $u) {
    if ((int) $u['UserID'] === $editId) {
        $editUser = $u;
        break;
    }
}

$pageTitle = 'Member List';
$navActive = 'members';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="toolbar">
    <form method="get" class="filter-bar" style="flex:1;margin:0">
        <div>
            <label>Search Member</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by name, email, or phone">
        </div>
        <div></div>
        <div></div>
        <button class="btn btn-primary" type="submit">Filter</button>
    </form>
</div>
<div class="card" style="margin-bottom:18px">
    <h3><?= $editUser ? 'Update member' : 'Add new member' ?></h3>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="user_id" value="<?= $editUser ? (int) $editUser['UserID'] : 0 ?>">
        <div>
            <label>Full Name</label>
            <input type="text" name="UserName" value="<?= h($editUser['UserName'] ?? '') ?>" placeholder="Enter full name">
        </div>
        <div>
            <label>Email</label>
            <input type="email" name="UserEmail" value="<?= h($editUser['UserEmail'] ?? '') ?>" placeholder="Enter email address">
        </div>
        <div>
            <label>Phone</label>
            <input type="text" name="UserPhone" value="<?= h($editUser['UserPhone'] ?? '') ?>">
        </div>
        <div>
            <label>Membership tier</label>
            <select name="TierID">
                <?php foreach ($tiers as $tier): ?>
                    <option value="<?= (int) $tier['TierID'] ?>" <?= (int) ($editUser['TierID'] ?? 1) === (int) $tier['TierID'] ? 'selected' : '' ?>><?= h($tier['TierName']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Point balance</label>
            <input type="number" min="0" name="PointsBalance" value="<?= h((string) ($editUser['PointsBalance'] ?? 0)) ?>">
        </div>
        <div>
            <label>Total points earned</label>
            <input type="number" min="0" name="TotalPoints" value="<?= h((string) ($editUser['TotalPoints'] ?? 0)) ?>">
        </div>
        <div class="form-actions" style="grid-column:1/-1">
            <button class="btn btn-primary" type="submit"><?= $editUser ? 'Update' : 'Add new member' ?></button>
        </div>
    </form>
</div>
<div class="card">
    <table>
        <thead>
        <tr><th>Name</th><th>Email</th><th>Phone</th><th>Tier</th><th>Points</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= h($u['UserName']) ?></td>
                <td><?= h($u['UserEmail']) ?></td>
                <td><?= h($u['UserPhone']) ?></td>
                <td><?= h($u['TierName']) ?></td>
                <td><?= (int) $u['PointsBalance'] ?> / <?= (int) $u['TotalPoints'] ?></td>
                <td><?= h($u['MembershipStatus']) ?></td>
                <td>
                    <a class="btn btn-link" href="?edit=<?= (int) $u['UserID'] ?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Deactivate this membership?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" value="<?= (int) $u['UserID'] ?>">
                        <button class="btn btn-danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
