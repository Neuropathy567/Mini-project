<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/movie_helpers.php';

$movieId = (int) ($_GET['movie'] ?? 0);
$hallType = trim((string) ($_GET['hall_type'] ?? ''));
$stmt = $conn->prepare('SELECT * FROM Movie WHERE MovieID = ?');
$stmt->bind_param('i', $movieId);
$stmt->execute();
$movie = $stmt->get_result()->fetch_assoc();
if (!$movie) {
    $_SESSION['flash_error'] = 'Movie not found.';
    redirect('/index.php');
}
$trailerEmbedUrl = !empty($movie['TrailerUrl'])
    ? youtube_trailer_embed_url((string) $movie['TrailerUrl'])
    : null;

// An empty hall type shows all upcoming screenings; a selected type is matched exactly.
$stmt = $conn->prepare("
    SELECT s.*, h.HallType, c.Location
    FROM Showtime s
    JOIN Hall h ON h.HallID = s.HallID
    JOIN Cinema c ON c.CinemaID = h.CinemaID
    WHERE s.MovieID = ?
      AND CONCAT(s.ShowDate, ' ', s.StartTime) >= NOW()
      AND (? = '' OR h.HallType = ?)
    ORDER BY s.ShowDate, s.StartTime
");
$stmt->bind_param('iss', $movieId, $hallType, $hallType);
$stmt->execute();
$showtimes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$hallTypes = $conn->query('SELECT DISTINCT HallType FROM Hall ORDER BY HallType')->fetch_all(MYSQLI_ASSOC);

// Keep the selected filter in the query string so it survives form submission.
$pageTitle = $movie['MovieName'];
$navActive = 'home';
require dirname(__DIR__) . '/includes/header.php';
?>
<!-- The movie detail page shows the poster, description, and a filterable list of upcoming showtimes for this movie. -->
<div class="card">
    <?php if (!empty($movie['PosterUrl'])): ?>
        <img class="movie-detail-poster" src="<?= h((string) $movie['PosterUrl']) ?>" alt="<?= h($movie['MovieName']) ?> poster">
    <?php endif; ?>
    <?php if ($trailerEmbedUrl !== null): ?>
        <div class="movie-trailer">
            <iframe
                src="<?= h($trailerEmbedUrl) ?>"
                title="<?= h($movie['MovieName']) ?> trailer"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                referrerpolicy="strict-origin-when-cross-origin"
                allowfullscreen
            ></iframe>
        </div>
    <?php endif; ?>
    <p><?= h($movie['Description']) ?></p>
    <p class="muted"><?= h($movie['MovieType']) ?> · <?= (int) $movie['MovieDuration'] ?> min · <?= h($movie['MovieLanguage']) ?> · <?= h($movie['Rating']) ?></p>
    <h3>Select a showtime</h3>
    <form class="filter-bar" method="get">
        <input type="hidden" name="movie" value="<?= $movieId ?>">
        <div>
            <label for="showtime-hall-type">Hall type</label>
            <select id="showtime-hall-type" name="hall_type">
                <option value="">All hall types</option>
                <?php foreach ($hallTypes as $hallTypeRow): ?>
                    <option value="<?= h($hallTypeRow['HallType']) ?>" <?= $hallType === $hallTypeRow['HallType'] ? 'selected' : '' ?>><?= h($hallTypeRow['HallType']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div></div>
        <div></div>
        <button class="btn btn-primary" type="submit">Filter</button>
    </form>
    <div style="overflow-x:auto">
        <table>
            <thead>
                <tr><th>Location</th><th>Date</th><th>Time</th><th>Hall type</th><th>Price</th><th></th></tr>
            </thead>
            <tbody>
                <!-- Show a message if no showtimes match the selected hall type, otherwise list all matching showtimes with a "Select" button for each. -->
                <?php if (!$showtimes): ?>
                    <tr><td colspan="6" class="muted">No upcoming showtimes match this hall type.</td></tr>
                <?php else: ?>
                    <?php foreach ($showtimes as $s): ?>
                        <tr>
                            <td><?= h($s['Location']) ?></td>
                            <td><?= h($s['ShowDate']) ?></td>
                            <td><?= h(substr((string) $s['StartTime'], 0, 5)) ?></td>
                            <td><?= h($s['HallType']) ?></td>
                            <td><?= money_rm((float) $s['BasePrice']) ?></td>
                            <td><a class="btn btn-primary" href="<?= h(APP_BASE) ?>/customer/seats.php?showtime=<?= (int) $s['ShowtimeID'] ?>">Select</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
