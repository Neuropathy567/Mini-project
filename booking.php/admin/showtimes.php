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
    $location = trim((string) ($_POST['Location'] ?? ''));
    $date = (string) ($_POST['ShowDate'] ?? '');
    $time = (string) ($_POST['StartTime'] ?? '');
    $price = (float) ($_POST['BasePrice'] ?? 0);
    $today = date('Y-m-d');
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    // Browser time inputs normally post HH:MM; normalize that to seconds for strict parsing.
    $normalizedTime = preg_match('/^\d{2}:\d{2}(?::\d{2})?$/', $time)
        ? (strlen($time) === 5 ? $time . ':00' : $time)
        : '';
    $dateTimeInput = $date . ' ' . $normalizedTime;
    $timeValue = $normalizedTime !== ''
        ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dateTimeInput)
        : false;
    $validDate = $dateValue && $dateValue->format('Y-m-d') === $date;
    $validTime = $timeValue && $timeValue->format('Y-m-d H:i:s') === $dateTimeInput;
    $validHall = false;
    // The browser filters halls for convenience; validate the location/hall pairing on submission too.
    if ($hallId > 0 && $location !== '') {
        $hallLocationStmt = $conn->prepare('SELECT c.Location FROM Hall h JOIN Cinema c ON c.CinemaID = h.CinemaID WHERE h.HallID = ?');
        $hallLocationStmt->bind_param('i', $hallId);
        $hallLocationStmt->execute();
        $hallLocation = $hallLocationStmt->get_result()->fetch_assoc();
        $validHall = $hallLocation && (string) $hallLocation['Location'] === $location;
    }
    // Validate all required fields and ensure the showtime is in the future. If any validation fails, set an error message in the session. If all validations pass, insert the new showtime into the database and set a success message in the session. Finally, redirect back to the showtimes page.
    if (!$movieId || !$hallId || $location === '' || !$validDate || !$validTime || $price < 0) {
        $_SESSION['flash_error'] = 'Please enter valid values for all showtime fields.';
    } elseif (!$validHall) {
        $_SESSION['flash_error'] = 'Selected hall does not belong to the selected location.';
    } elseif ($date < $today) {
        $_SESSION['flash_error'] = 'Showtime date cannot be in the past.';
    } elseif ($timeValue <= new DateTimeImmutable()) {
        $_SESSION['flash_error'] = 'Showtime must be in the future.';
    } else {
        $stmt = $conn->prepare('INSERT INTO Showtime (MovieID, HallID, ShowDate, StartTime, BasePrice) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('iissd', $movieId, $hallId, $date, $time, $price);
        $stmt->execute();
        $_SESSION['flash_success'] = 'Showtime added.';
    }
    redirect('/admin/showtimes.php');
}

// The showtimes page displays a form for adding new showtimes, including fields for selecting a movie, location, hall, date, time, and base price. It also shows a filterable table of existing showtimes with options to delete them. The form and table are populated with data from the database, and JavaScript is used to dynamically filter hall options based on the selected location and to enforce minimum start times based on the selected date.
$filterMovieId = max(0, (int) ($_GET['movie_id'] ?? 0));
$movies = $conn->query('SELECT MovieID, MovieName FROM Movie ORDER BY MovieName')->fetch_all(MYSQLI_ASSOC);
$rowsStmt = $conn->prepare("
    SELECT s.*, m.MovieName, h.HallType, c.Location
    FROM Showtime s
    JOIN Movie m ON m.MovieID = s.MovieID
    JOIN Hall h ON h.HallID = s.HallID
    JOIN Cinema c ON c.CinemaID = h.CinemaID
    WHERE (? = 0 OR s.MovieID = ?)
    ORDER BY s.ShowDate, s.StartTime
");
$rowsStmt->bind_param('ii', $filterMovieId, $filterMovieId);
$rowsStmt->execute();
$rows = $rowsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$locations = $conn->query('SELECT DISTINCT Location FROM Cinema ORDER BY Location')->fetch_all(MYSQLI_ASSOC);
$halls = $conn->query('SELECT h.HallID, h.HallType, c.Location FROM Hall h JOIN Cinema c ON c.CinemaID = h.CinemaID ORDER BY c.Location, h.HallType')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Showtimes';
$navActive = 'showtimes';
require dirname(__DIR__) . '/includes/header.php';
?>
<!-- The showtimes page displays a form for adding new showtimes, including fields for selecting a movie, location, hall, date, time, and base price. It also shows a filterable table of existing showtimes with options to delete them. The form and table are populated with data from the database, and JavaScript is used to dynamically filter hall options based on the selected location and to enforce minimum start times based on the selected date. -->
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
            <label>Location</label>
            <select name="Location" id="showtime-location" required>
                <option value="">Select a location</option>
                <?php foreach ($locations as $locationRow): ?>
                    <option value="<?= h($locationRow['Location']) ?>"><?= h($locationRow['Location']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Hall</label>
            <select name="HallID" id="showtime-hall" required disabled>
                <option value="">Select a location first</option>
                <?php foreach ($halls as $hrow): ?>
                    <option value="<?= (int) $hrow['HallID'] ?>" data-location="<?= h($hrow['Location']) ?>" disabled hidden><?= h($hrow['HallType']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Date</label>
            <input type="date" name="ShowDate" min="<?= h(date('Y-m-d')) ?>" required>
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
<script>
const showtimeLocationInput = document.querySelector('#showtime-location');
const showtimeHallInput = document.querySelector('#showtime-hall');
function updateHallOptions() {
    // A location change invalidates the previous hall selection before filtering the list.
    const location = showtimeLocationInput.value;
    let hasHalls = false;
    for (const option of showtimeHallInput.options) {
        if (!option.value) continue;
        const matchesLocation = location !== '' && option.dataset.location === location;
        option.hidden = !matchesLocation;
        option.disabled = !matchesLocation;
        hasHalls = hasHalls || matchesLocation;
    }
    showtimeHallInput.options[0].textContent = location
        ? (hasHalls ? 'Select a hall type' : 'No halls available at this location')
        : 'Select a location first';
    showtimeHallInput.value = '';
    showtimeHallInput.disabled = !hasHalls;
}
// The JavaScript code dynamically filters the hall options based on the selected location. When a location is selected, it enables the hall dropdown and shows only the halls that belong to that location. If no halls are available for the selected location, it displays a message indicating that. Additionally, it updates the minimum start time for the showtime based on whether the selected date is today or a future date.
showtimeLocationInput.addEventListener('change', updateHallOptions);
updateHallOptions();
const showDateInput = document.querySelector('[name="ShowDate"]');
const showTimeInput = document.querySelector('[name="StartTime"]');
const showtimeToday = showDateInput.min;
const currentTime = <?= json_encode(date('H:i')) ?>;
function updateStartTimeMinimum() {
    showTimeInput.min = showDateInput.value === showtimeToday ? currentTime : '';
}
showDateInput.addEventListener('change', updateStartTimeMinimum);
updateStartTimeMinimum();
</script>
<div class="card">
    <!-- The showtimes page displays a form for adding new showtimes, including fields for selecting a movie, location, hall, date, time, and base price. It also shows a filterable table of existing showtimes with options to delete them. The form and table are populated with data from the database, and JavaScript is used to dynamically filter hall options based on the selected location and to enforce minimum start times based on the selected date. -->
    <form class="filter-bar" method="get">
        <div>
            <label for="showtime-movie-filter">Filter by movie</label>
            <select id="showtime-movie-filter" name="movie_id">
                <option value="0">All movies</option>
                <?php foreach ($movies as $movie): ?>
                    <option value="<?= (int) $movie['MovieID'] ?>" <?= $filterMovieId === (int) $movie['MovieID'] ? 'selected' : '' ?>><?= h($movie['MovieName']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div></div>
        <div></div>
        <button class="btn btn-primary" type="submit">Filter</button>
    </form>
    <table>
        <thead><tr><th>Movie</th><th>Location</th><th>Hall</th><th>Date</th><th>Time</th><th>Price</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="7" class="muted">No showtimes found for this movie.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= h($row['MovieName']) ?></td>
                    <td><?= h($row['Location']) ?></td>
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
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
