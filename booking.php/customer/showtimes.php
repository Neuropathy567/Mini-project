<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$movieId = (int) ($_GET['movie'] ?? 0);
$stmt = $conn->prepare('SELECT * FROM Movie WHERE MovieID = ?');
$stmt->bind_param('i', $movieId);
$stmt->execute();
$movie = $stmt->get_result()->fetch_assoc();
if (!$movie) {
    $_SESSION['flash_error'] = 'Movie not found.';
    redirect('/index.php');
}

$stmt = $conn->prepare("
    SELECT s.*, h.HallType
    FROM Showtime s
    JOIN Hall h ON h.HallID = s.HallID
    WHERE s.MovieID = ? AND CONCAT(s.ShowDate, ' ', s.StartTime) >= NOW()
    ORDER BY s.ShowDate, s.StartTime
");
$stmt->bind_param('i', $movieId);
$stmt->execute();
$showtimes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = $movie['MovieName'];
$navActive = 'home';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <p><?= h($movie['Description']) ?></p>
    <p class="muted"><?= h($movie['MovieType']) ?> · <?= (int) $movie['MovieDuration'] ?> min · <?= h($movie['MovieLanguage']) ?> · <?= h($movie['Rating']) ?></p>
    <h3>Select a showtime</h3>
    <?php if (!$showtimes): ?>
        <p class="muted">No upcoming showtimes. Coming soon titles can be managed by staff first.</p>
    <?php endif; ?>
    <?php foreach ($showtimes as $s): ?>
        <p>
            <a class="btn btn-primary" href="<?= h(APP_BASE) ?>/customer/seats.php?showtime=<?= (int) $s['ShowtimeID'] ?>">
                <?= h($s['ShowDate']) ?> <?= h(substr((string) $s['StartTime'], 0, 5)) ?> · <?= h($s['HallType']) ?> · <?= money_rm((float) $s['BasePrice']) ?>
            </a>
        </p>
    <?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
