<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM Showtime WHERE ShowtimeID = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Showtime deleted.';
        redirect('/admin/showtimes.php');
    }
    $movieId = (int) ($_POST['MovieID'] ?? 0);
    $hallId = (int) ($_POST['HallID'] ?? 0);
    $date = (string) ($_POST['ShowDate'] ?? '');
    $time = (string) ($_POST['StartTime'] ?? '');
    $price = (float) ($_POST['BasePrice'] ?? 0);
    if ($movieId && $hallId && $date && $time && $price >= 0) {
        $stmt = $conn->prepare('INSERT INTO Showtime (MovieID, HallID, ShowDate, StartTime, BasePrice) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('iissd', $movieId, $hallId, $date, $time, $price);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Showtime added.';
    } else {
        $_SESSION['flash_error'] = 'All showtime fields are required.';
    }
    redirect('/admin/showtimes.php');
}

$rows = $conn->query("
    SELECT s.*, m.MovieName, h.HallType
    FROM Showtime s
    JOIN Movie m ON m.MovieID = s.MovieID
    JOIN Hall h ON h.HallID = s.HallID
    ORDER BY s.ShowDate, s.StartTime
")->fetch_all(MYSQLI_ASSOC);
$movies = $conn->query('SELECT MovieID, MovieName FROM Movie ORDER BY MovieName')->fetch_all(MYSQLI_ASSOC);
$halls = $conn->query('SELECT HallID, HallType FROM Hall')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Showtimes';
$navActive = 'showtimes';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card" style="margin-bottom:18px">
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div>
            <label>Movie</label>
            <select name="MovieID">
                <?php foreach ($movies as $m): ?>
                    <option value="<?= (int) $m['MovieID'] ?>"><?= h($m['MovieName']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Hall</label>
            <select name="HallID">
                <?php foreach ($halls as $hrow): ?>
                    <option value="<?= (int) $hrow['HallID'] ?>"><?= h($hrow['HallType']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Date</label>
            <input type="date" name="ShowDate" required>
        </div>
        <div>
            <label>Start time</label>
            <input type="time" name="StartTime" required>
        </div>
        <div>
            <label>Base price</label>
            <input type="number" step="0.01" min="0" name="BasePrice" value="18.00">
        </div>
        <div class="form-actions" style="align-self:end">
            <button class="btn btn-primary" type="submit">Add showtime</button>
        </div>
    </form>
</div>
<div class="card">
    <table>
        <thead><tr><th>Movie</th><th>Hall</th><th>Date</th><th>Time</th><th>Price</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= h($row['MovieName']) ?></td>
                <td><?= h($row['HallType']) ?></td>
                <td><?= h($row['ShowDate']) ?></td>
                <td><?= h(substr((string) $row['StartTime'], 0, 5)) ?></td>
                <td><?= money_rm((float) $row['BasePrice']) ?></td>
                <td>
                    <form method="post" onsubmit="return confirm('Delete showtime?');">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $row['ShowtimeID'] ?>">
                        <button class="btn btn-danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
