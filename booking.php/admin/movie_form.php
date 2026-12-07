<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_staff();

$genres = ['Action', 'Horror', 'Fantasy', 'Comedy', 'Drama', 'Romance'];
$languages = ['English', 'Malay', 'Mandarin', 'Tamil', 'Japanese', 'Korean'];
$id = (int) ($_GET['id'] ?? 0);
$movie = [
    'MovieName' => '',
    'MovieType' => '',
    'MovieDuration' => '',
    'MovieLanguage' => '',
    'Rating' => 'PG13',
    'ReleaseDate' => '',
    'Description' => '',
    'Status' => 'Now Showing',
];
if ($id > 0) {
    $stmt = $conn->prepare('SELECT * FROM Movie WHERE MovieID = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    if ($found) {
        $movie = $found;
    } else {
        $id = 0;
    }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $movie['MovieName'] = trim((string) ($_POST['MovieName'] ?? ''));
    $movie['MovieType'] = (string) ($_POST['MovieType'] ?? '');
    $movie['MovieDuration'] = trim((string) ($_POST['MovieDuration'] ?? ''));
    $movie['MovieLanguage'] = (string) ($_POST['MovieLanguage'] ?? '');
    $movie['Rating'] = (string) ($_POST['Rating'] ?? 'PG13');
    $movie['ReleaseDate'] = (string) ($_POST['ReleaseDate'] ?? '');
    $movie['Description'] = trim((string) ($_POST['Description'] ?? ''));
    $movie['Status'] = (string) ($_POST['Status'] ?? 'Now Showing');

    if ($movie['MovieName'] === '') {
        $errors['MovieName'] = 'Movie title cannot be empty.';
    }
    if (!in_array($movie['MovieType'], $genres, true)) {
        $errors['MovieType'] = 'Please select a valid genre.';
    }
    if ($movie['MovieDuration'] === '') {
        $errors['MovieDuration'] = 'Duration cannot be empty.';
    } elseif (!ctype_digit($movie['MovieDuration']) || (int) $movie['MovieDuration'] <= 0) {
        $errors['MovieDuration'] = 'Duration must be a positive number.';
    }
    if (!in_array($movie['MovieLanguage'], $languages, true)) {
        $errors['MovieLanguage'] = 'Please select a language.';
    }
    if ($movie['Description'] === '') {
        $errors['Description'] = 'Description cannot be empty.';
    }

    if (!$errors) {
        $duration = (int) $movie['MovieDuration'];
        $release = $movie['ReleaseDate'] !== '' ? $movie['ReleaseDate'] : null;
        if ($id > 0) {
            $stmt = $conn->prepare('UPDATE Movie SET MovieName=?, MovieType=?, MovieDuration=?, MovieLanguage=?, Rating=?, ReleaseDate=?, Description=?, Status=? WHERE MovieID=?');
            $stmt->bind_param('ssisssssi', $movie['MovieName'], $movie['MovieType'], $duration, $movie['MovieLanguage'], $movie['Rating'], $release, $movie['Description'], $movie['Status'], $id);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Movie updated.';
        } else {
            $stmt = $conn->prepare('INSERT INTO Movie (MovieName, MovieType, MovieDuration, MovieLanguage, Rating, ReleaseDate, Description, Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('ssisssss', $movie['MovieName'], $movie['MovieType'], $duration, $movie['MovieLanguage'], $movie['Rating'], $release, $movie['Description'], $movie['Status']);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Movie added.';
        }
        redirect('/admin/movies.php');
    }
}

$pageTitle = $id ? 'Edit Movie' : 'Add Movie';
$navActive = 'movies';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="form-grid">
            <div>
                <label>Movie Title</label>
                <input type="text" name="MovieName" placeholder="Enter movie title" value="<?= h((string) $movie['MovieName']) ?>" class="<?= isset($errors['MovieName']) ? 'input-error' : '' ?>">
                <?php if (isset($errors['MovieName'])): ?><div class="field-error"><?= h($errors['MovieName']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Genre</label>
                <select name="MovieType" class="<?= isset($errors['MovieType']) ? 'input-error' : '' ?>">
                    <option value="">Select genre</option>
                    <?php foreach ($genres as $genre): ?>
                        <option value="<?= h($genre) ?>" <?= $movie['MovieType'] === $genre ? 'selected' : '' ?>><?= h($genre) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['MovieType'])): ?><div class="field-error"><?= h($errors['MovieType']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Duration</label>
                <input type="number" min="1" name="MovieDuration" placeholder="" value="<?= h((string) $movie['MovieDuration']) ?>" class="<?= isset($errors['MovieDuration']) ? 'input-error' : '' ?>">
                <?php if (isset($errors['MovieDuration'])): ?><div class="field-error"><?= h($errors['MovieDuration']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Language</label>
                <select name="MovieLanguage" class="<?= isset($errors['MovieLanguage']) ? 'input-error' : '' ?>">
                    <option value="">Select language</option>
                    <?php foreach ($languages as $lang): ?>
                        <option value="<?= h($lang) ?>" <?= $movie['MovieLanguage'] === $lang ? 'selected' : '' ?>><?= h($lang) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['MovieLanguage'])): ?><div class="field-error"><?= h($errors['MovieLanguage']) ?></div><?php endif; ?>
            </div>
            <div>
                <label>Release Date</label>
                <div class="date-wrap">
                    <input type="date" name="ReleaseDate" value="<?= h((string) $movie['ReleaseDate']) ?>" placeholder="Select release date">
                </div>
            </div>
            <div>
                <label>Rating</label>
                <select name="Rating">
                    <?php foreach (['U', 'PG', 'PG13', '18'] as $rating): ?>
                        <option value="<?= $rating ?>" <?= $movie['Rating'] === $rating ? 'selected' : '' ?>><?= $rating ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Status</label>
                <select name="Status">
                    <option value="Now Showing" <?= $movie['Status'] === 'Now Showing' ? 'selected' : '' ?>>Now Showing</option>
                    <option value="Coming Soon" <?= $movie['Status'] === 'Coming Soon' ? 'selected' : '' ?>>Coming Soon</option>
                </select>
            </div>
            <div style="grid-column:1/-1">
                <label>Description</label>
                <textarea name="Description" rows="4" placeholder="Enter movie synopsis"><?= h((string) $movie['Description']) ?></textarea>
                <?php if (isset($errors['Description'])): ?><div class="field-error"><?= h($errors['Description']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= h(APP_BASE) ?>/admin/movies.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Submit</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
