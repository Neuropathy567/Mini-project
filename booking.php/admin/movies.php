<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_verify();
    $id = (int) ($_POST['movie_id'] ?? 0);
    $stmt = $conn->prepare('DELETE FROM Movie WHERE MovieID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $_SESSION['flash_success'] = 'Movie deleted.';
    redirect('/admin/movies.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$sql = 'SELECT * FROM Movie WHERE 1=1';
$types = '';
$params = [];
if ($q !== '') {
    $sql .= ' AND MovieName LIKE ?';
    $types .= 's';
    $like = '%' . $q . '%';
    $params[] = $like;
}
if (in_array($status, ['Now Showing', 'Coming Soon'], true)) {
    $sql .= ' AND Status = ?';
    $types .= 's';
    $params[] = $status;
}
$sql .= ' ORDER BY MovieID DESC';
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$movies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Movie List';
$navActive = 'movies';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="toolbar">
    <div></div>
    <a class="btn btn-primary" href="<?= h(APP_BASE) ?>/admin/movie_form.php">Add New Movie</a>
</div>
<form class="filter-bar" method="get">
    <div>
        <label>Search Movie</label>
        <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by movie title">
    </div>
    <div>
        <label>Status</label>
        <select name="status">
            <option value="">All Status</option>
            <option value="Now Showing" <?= $status === 'Now Showing' ? 'selected' : '' ?>>Now Showing</option>
            <option value="Coming Soon" <?= $status === 'Coming Soon' ? 'selected' : '' ?>>Coming Soon</option>
        </select>
    </div>
    <div></div>
    <button class="btn btn-primary" type="submit">Filter</button>
</form>
<div class="card">
    <table>
        <thead>
        <tr>
            <th>Movie</th>
            <th>Genre</th>
            <th>Duration</th>
            <th>Language</th>
            <th>Release Date</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($movies as $movie): ?>
            <tr>
                <td>
                    <?= h($movie['MovieName']) ?>
                </td>
                <td><?= h($movie['MovieType']) ?></td>
                <td><?= (int) $movie['MovieDuration'] ?> min</td>
                <td><?= h($movie['MovieLanguage']) ?></td>
                <td><?= h($movie['ReleaseDate']) ?></td>
                <td>
                    <span class="badge <?= $movie['Status'] === 'Now Showing' ? 'badge-now' : 'badge-soon' ?>">
                        <?= h($movie['Status']) ?>
                    </span>
                </td>
                <td>
                    <a class="btn btn-link" href="<?= h(APP_BASE) ?>/admin/movie_form.php?id=<?= (int) $movie['MovieID'] ?>">Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete this movie?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="movie_id" value="<?= (int) $movie['MovieID'] ?>">
                        <button class="btn btn-danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
