<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/auth.php';

if (is_staff()) {
    redirect('/admin/movies.php');
}

// Only paid tickets count toward popularity; the left joins preserve movies with no sales.
$trending = $conn->query("
    SELECT m.MovieID, m.MovieName, COUNT(o.OrderID) AS tickets
    FROM Movie m
    LEFT JOIN Showtime s ON s.MovieID = m.MovieID
    LEFT JOIN Ticket t ON t.ShowtimeID = s.ShowtimeID
    LEFT JOIN `Order` o ON o.OrderID = t.OrderID AND o.PaymentStatus = 'Paid'
    GROUP BY m.MovieID, m.MovieName
    ORDER BY tickets DESC, m.MovieName ASC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

// Load the full catalog separately so ranking counts do not duplicate movie cards.
$movies = $conn->query("SELECT * FROM Movie ORDER BY Status DESC, MovieName")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Now Showing';
$navActive = 'home';
require __DIR__ . '/includes/header.php';
?>
<h2>Top 10 Trending Movies</h2>
<p class="muted">Ranked automatically from successfully paid ticket bookings.</p>
<div class="trending">
    <?php foreach ($trending as $i => $row): ?>
        <div class="trend-item">
            <span><strong>#<?= $i + 1 ?></strong> <?= h($row['MovieName']) ?></span>
            <span class="muted"><?= (int) $row['tickets'] ?> paid tickets</span>
        </div>
    <?php endforeach; ?>
</div>

<!-- The rest of the page shows all movies, including those not currently showing, so customers can see upcoming releases and book tickets in advance. -->
<div class="movie-grid">
    <?php foreach ($movies as $movie): ?>
        <article class="movie-card">
            <?php if (!empty($movie['PosterUrl'])): ?>
                <img class="poster" src="<?= h((string) $movie['PosterUrl']) ?>" alt="<?= h($movie['MovieName']) ?> poster">
            <?php else: ?>
                <div class="poster poster-placeholder"><?= h($movie['MovieName']) ?></div>
            <?php endif; ?>
            <div class="body">
                <?php if (!empty($movie['PosterUrl'])): ?>
                    <h3 class="movie-card-title"><?= h($movie['MovieName']) ?></h3>
                <?php endif; ?>
                <span class="badge <?= $movie['Status'] === 'Now Showing' ? 'badge-now' : 'badge-soon' ?>"><?= h($movie['Status']) ?></span>
                <p class="muted"><?= h($movie['MovieType']) ?> · <?= (int) $movie['MovieDuration'] ?> min · <?= h($movie['MovieLanguage']) ?></p>
                <p><?= h(mb_strimwidth($movie['Description'], 0, 90, '…')) ?></p>
                <a class="btn btn-primary" href="<?= h(APP_BASE) ?>/customer/showtimes.php?movie=<?= (int) $movie['MovieID'] ?>">Book tickets</a>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
