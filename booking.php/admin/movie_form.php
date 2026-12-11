<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/db_connect.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/movie_helpers.php';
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
    'PosterUrl' => '',
    'TrailerUrl' => '',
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
$today = date('Y-m-d');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $movie['MovieName'] = trim((string) ($_POST['MovieName'] ?? ''));
    $movie['MovieType'] = (string) ($_POST['MovieType'] ?? '');
    $movie['MovieDuration'] = trim((string) ($_POST['MovieDuration'] ?? ''));
    $movie['MovieLanguage'] = (string) ($_POST['MovieLanguage'] ?? '');
    $movie['Rating'] = (string) ($_POST['Rating'] ?? 'PG13');
    $movie['ReleaseDate'] = (string) ($_POST['ReleaseDate'] ?? '');
    $movie['Description'] = trim((string) ($_POST['Description'] ?? ''));
    $posterUrl = trim((string) ($_POST['PosterUrl'] ?? ''));
    $trailerUrl = trim((string) ($_POST['TrailerUrl'] ?? ''));
    $movie['Status'] = (string) ($_POST['Status'] ?? 'Now Showing');

    // Validate the poster file upload if a file was submitted. Check for upload errors, validate the MIME type against allowed image types, and ensure the file size is within limits. If valid, move the uploaded file to the designated directory and generate a URL for it. If any validation fails, set an error message in the $errors array.
    if (isset($_FILES['PosterFile']) && ($_FILES['PosterFile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $upload = $_FILES['PosterFile'];
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        // Prefer the detected MIME type over the browser-provided upload header.
        $mimeType = (string) ($upload['type'] ?? '');
        if (isset($upload['tmp_name']) && is_uploaded_file($upload['tmp_name']) && class_exists('finfo')) {
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedType = $fileInfo->file($upload['tmp_name']);
            if (is_string($detectedType) && $detectedType !== '') {
                $mimeType = $detectedType;
            }
        }
        if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors['PosterFile'] = 'Poster upload failed.';
        } elseif (!isset($allowedTypes[$mimeType])) {
            $errors['PosterFile'] = 'Poster must be a JPG, PNG, GIF, or WebP image.';
        } elseif ((int) $upload['size'] > 5 * 1024 * 1024) {
            $errors['PosterFile'] = 'Poster image must be 5 MB or smaller.';
        } else {
            $uploadDir = dirname(__DIR__) . '/assets/uploads/posters';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
                $errors['PosterFile'] = 'Could not create the poster upload folder.';
            } else {
                $extension = $allowedTypes[$mimeType];
                // Random suffixes avoid collisions and do not trust user-supplied filenames.
                $filename = 'poster_' . ($id > 0 ? $id . '_' : '') . bin2hex(random_bytes(8)) . '.' . $extension;
                $target = $uploadDir . '/' . $filename;
                if (!move_uploaded_file($upload['tmp_name'], $target)) {
                    $errors['PosterFile'] = 'Could not save the poster image.';
                } else {
                    $posterUrl = APP_BASE . '/assets/uploads/posters/' . $filename;
                }
            }
        }
    }

    // Validate the poster URL if provided. Ensure that it is a valid URL or a relative path starting with a forward slash. If the validation fails, set an error message in the $errors array.
    if ($posterUrl !== '' && !filter_var($posterUrl, FILTER_VALIDATE_URL) && str_starts_with($posterUrl, '/') !== true) {
        $errors['PosterUrl'] = 'Enter a valid poster URL or keep this field empty.';
    }
    $movie['PosterUrl'] = $posterUrl;

    if ($trailerUrl !== '' && (strlen($trailerUrl) > 500 || youtube_trailer_embed_url($trailerUrl) === null)) {
        $errors['TrailerUrl'] = 'Enter a valid HTTPS YouTube trailer URL or keep this field empty.';
    }
    $movie['TrailerUrl'] = $trailerUrl;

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
    if ($movie['ReleaseDate'] !== '') {
        $releaseDate = DateTimeImmutable::createFromFormat('!Y-m-d', $movie['ReleaseDate']);
        if (!$releaseDate || $releaseDate->format('Y-m-d') !== $movie['ReleaseDate']) {
            $errors['ReleaseDate'] = 'Enter a valid release date.';
        } elseif ($movie['ReleaseDate'] < $today) {
            $errors['ReleaseDate'] = 'Release date cannot be in the past.';
        }
    }

    if (!$errors) {
        $duration = (int) $movie['MovieDuration'];
        // Keep the database nullable for movies that have no announced release date.
        $release = $movie['ReleaseDate'] !== '' ? $movie['ReleaseDate'] : null;
        if ($id > 0) {
            $trailer = $movie['TrailerUrl'] !== '' ? $movie['TrailerUrl'] : null;
            $stmt = $conn->prepare('UPDATE Movie SET MovieName=?, MovieType=?, MovieDuration=?, MovieLanguage=?, Rating=?, ReleaseDate=?, Description=?, PosterUrl=?, TrailerUrl=?, Status=? WHERE MovieID=?');
            $stmt->bind_param('ssisssssssi', $movie['MovieName'], $movie['MovieType'], $duration, $movie['MovieLanguage'], $movie['Rating'], $release, $movie['Description'], $movie['PosterUrl'], $trailer, $movie['Status'], $id);
            $stmt->execute();
            $_SESSION['flash_success'] = 'Movie updated.';
        } else {
            $trailer = $movie['TrailerUrl'] !== '' ? $movie['TrailerUrl'] : null;
            $stmt = $conn->prepare('INSERT INTO Movie (MovieName, MovieType, MovieDuration, MovieLanguage, Rating, ReleaseDate, Description, PosterUrl, TrailerUrl, Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('ssisssssss', $movie['MovieName'], $movie['MovieType'], $duration, $movie['MovieLanguage'], $movie['Rating'], $release, $movie['Description'], $movie['PosterUrl'], $trailer, $movie['Status']);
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
    <!-- The movie form allows staff to add or edit a movie in the system. It includes fields for the movie title, genre, duration, language, rating, release date, description, poster image (either uploaded or via URL), and status (Now Showing or Coming Soon). The form uses CSRF protection and displays validation errors for each field if any validation fails. When submitted, the form processes the input and either updates an existing movie or adds a new one to the database. -->
    <form method="post" enctype="multipart/form-data" novalidate>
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
                    <input type="date" name="ReleaseDate" min="<?= h($today) ?>" value="<?= h((string) $movie['ReleaseDate']) ?>" placeholder="Select release date">
                </div>
                <?php if (isset($errors['ReleaseDate'])): ?><div class="field-error"><?= h($errors['ReleaseDate']) ?></div><?php endif; ?>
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
                <label>Poster Image</label>
                <?php if (!empty($movie['PosterUrl'])): ?>
                    <img src="<?= h((string) $movie['PosterUrl']) ?>" alt="<?= h((string) $movie['MovieName']) ?> poster" class="poster-preview">
                <?php endif; ?>
                <input type="file" name="PosterFile" accept="image/jpeg,image/png,image/gif,image/webp">
                <?php if (isset($errors['PosterFile'])): ?><div class="field-error"><?= h($errors['PosterFile']) ?></div><?php endif; ?>
            </div>
            <div style="grid-column:1/-1">
                <label>Poster URL</label>
                <input type="text" name="PosterUrl" placeholder="https://example.com/movie-poster.jpg" value="<?= h((string) $movie['PosterUrl']) ?>">
                <?php if (isset($errors['PosterUrl'])): ?><div class="field-error"><?= h($errors['PosterUrl']) ?></div><?php endif; ?>
                <p class="muted">Upload an image or enter an image URL.</p>
            </div>
            <div style="grid-column:1/-1">
                <label>Trailer URL</label>
                <input type="text" name="TrailerUrl" placeholder="https://www.youtube.com/watch?v=..." value="<?= h((string) $movie['TrailerUrl']) ?>">
                <?php if (isset($errors['TrailerUrl'])): ?><div class="field-error"><?= h($errors['TrailerUrl']) ?></div><?php endif; ?>
                <p class="muted">Enter a YouTube trailer link. It will be embedded below the poster for customers.</p>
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
