<?php
/*
 * Public self-registration for doulas, protected by HTTP Basic auth.
 * Submissions are saved as pending (is_pending = 1, is_active = 0) and
 * only appear on the public map once an admin approves them in /admin/.
 */
session_start();
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/admin/config.php';   // BASE_URL, UPLOAD_DIR, NOTIFY_EMAIL
require_once __DIR__ . '/Mailer.php';

const REGISTER_USER = 'doula';
const REGISTER_PASS = 'doula';

// --- HTTP Basic auth --------------------------------------------------
// PHP_AUTH_* is set under mod_php; under CGI/FPM fall back to the raw header.
$authUser = $_SERVER['PHP_AUTH_USER'] ?? null;
$authPass = $_SERVER['PHP_AUTH_PW']   ?? null;
if ($authUser === null) {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (stripos($header, 'basic ') === 0) {
        [$authUser, $authPass] = array_pad(explode(':', (string)base64_decode(substr($header, 6)), 2), 2, '');
    }
}
if (!is_string($authUser) || !hash_equals(REGISTER_USER, $authUser)
    || !is_string($authPass) || !hash_equals(REGISTER_PASS, $authPass)) {
    header('WWW-Authenticate: Basic realm="Doula registration", charset="UTF-8"');
    http_response_code(401);
    echo 'Authentication required.';
    exit;
}

$languages   = Database::query('SELECT id, name FROM languages ORDER BY name');
$categories  = Database::query('SELECT id, name FROM categories ORDER BY id');
$heritages   = Database::query('SELECT id, name FROM heritages ORDER BY sort_order, id');
$countryList = require BASE_PATH . '/countries.php';
$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old     = $_POST;
    $name    = trim($_POST['name']             ?? '');
    $bio     = trim($_POST['bio']              ?? '');
    $certs   = trim($_POST['certifications']   ?? '');
    $years   = ($_POST['years_experience'] ?? '') !== '' ? (int)$_POST['years_experience'] : null;
    $email   = trim($_POST['email']            ?? '');
    $phone   = trim($_POST['phone']            ?? '');
    $website = trim($_POST['website']          ?? '');
    $city    = trim($_POST['city']             ?? '');
    $country = trim($_POST['country']          ?? '');
    $lat     = trim($_POST['latitude']         ?? '');
    $lng     = trim($_POST['longitude']        ?? '');
    $lgbtq   = $_POST['lgbtq_affirming'] ?? 'not_specified';
    if (!in_array($lgbtq, ['yes', 'no', 'not_specified'], true)) $lgbtq = 'not_specified';
    $online  = isset($_POST['online_sessions']) ? 1 : 0;
    $heritageId = (int)($_POST['heritage_id'] ?? 0);
    if (!in_array($heritageId, array_map('intval', array_column($heritages, 'id')), true)) $heritageId = null;
    $langs   = array_map('intval', $_POST['languages']  ?? []);
    $cats    = array_map('intval', $_POST['categories'] ?? []);

    if (!$name)    $errors['name']      = 'Name is required.';
    if (!$city)    $errors['city']      = 'City is required.';
    if (!$country) $errors['country']   = 'Country is required.';
    if ($lat === '' || !is_numeric($lat) || $lat < -90  || $lat > 90)
                   $errors['latitude']  = 'Enter a valid latitude (−90 to 90).';
    if ($lng === '' || !is_numeric($lng) || $lng < -180 || $lng > 180)
                   $errors['longitude'] = 'Enter a valid longitude (−180 to 180).';
    if ($email === '')                                 $errors['email']   = 'Email is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email']   = 'Invalid email address.';
    if ($website && !filter_var($website, FILTER_VALIDATE_URL))   $errors['website'] = 'Invalid URL.';

    $photo = null;
    if (!empty($_FILES['photo']['name'])) {
        $file    = $_FILES['photo'];
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed)) {
            $errors['photo'] = 'Only JPG, PNG, GIF, or WebP images allowed.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $errors['photo'] = 'Image must be under 5 MB.';
        } else {
            $ext   = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $photo = uniqid('doula_', true) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $photo)) {
                $errors['photo'] = 'Failed to save image.';
                $photo = null;
            }
        }
    }

    if (!$errors) {
        $pdo = Database::connect();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('
                INSERT INTO doulas
                    (name, bio, photo, certifications, years_experience, email, phone, website,
                     city, country, latitude, longitude, lgbtq_affirming, online_sessions, heritage_id,
                     is_active, is_pending, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, NOW(), NOW())
            ')->execute([$name, $bio ?: null, $photo, $certs ?: null, $years, $email ?: null,
                         $phone ?: null, $website ?: null, $city, $country, $lat, $lng, $lgbtq, $online, $heritageId]);

            $id = (int)$pdo->lastInsertId();
            foreach ($langs as $lid) {
                $pdo->prepare('INSERT INTO doula_language (doula_id, language_id) VALUES (?, ?)')->execute([$id, $lid]);
            }
            foreach ($cats as $cid) {
                $pdo->prepare('INSERT INTO doula_category (doula_id, category_id) VALUES (?, ?)')->execute([$id, $cid]);
            }

            $pdo->commit();
            Mailer::notifyAdminOfRegistration($id, compact('name', 'city', 'country', 'email', 'phone', 'website'));
            $_SESSION['guest_flash'] = 'Thank you! Your profile has been submitted and is awaiting review. We\'ll make it live once approved.';
            header('Location: ' . BASE_URL . '/register.php');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            if ($photo && file_exists(UPLOAD_DIR . $photo)) unlink(UPLOAD_DIR . $photo);
            $errors['general'] = 'Could not save: ' . $e->getMessage();
        }
    }
}

$flash = $_SESSION['guest_flash'] ?? null;
unset($_SESSION['guest_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register as a Doula</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <style>
        .ts-wrapper.is-invalid .ts-control { border-color: #dc3545; padding-right: 2.25rem; }
        .ts-wrapper.is-invalid ~ .invalid-feedback { display: block; }
        body { background: #f5f6fa; }
        .card { border: none; box-shadow: 0 1px 4px rgba(0,0,0,.07); }
        .card-header { background: #fff; border-bottom: 1px solid #f0f0f0; font-weight: 600; }
        .lang-scroll { max-height: 190px; overflow-y: auto;
            border: 1px solid #dee2e6; border-radius: .375rem; padding: .75rem; background: #fff; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container">
        <span class="navbar-brand fw-semibold">
            <i class="bi bi-heart-pulse me-1"></i> Death Doula Registry
        </span>
        <a href="<?= BASE_URL ?>/" class="btn btn-sm btn-outline-light">
            <i class="bi bi-map me-1"></i> View registry
        </a>
    </div>
</nav>

<main class="container py-4" style="max-width:760px;">

    <?php if ($flash): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-1"></i> <?= htmlspecialchars($flash) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="mb-4">
        <h1 class="h4 fw-semibold mb-1">Submit your doula profile</h1>
        <p class="text-muted small mb-0">Your listing will be reviewed before it appears on the public registry.</p>
    </div>

    <?php if (!empty($errors['general'])): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" novalidate>

        <div class="card mb-3">
            <div class="card-header py-3">Basic Information</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                           value="<?= htmlspecialchars($old['name'] ?? '') ?>">
                    <?php if (isset($errors['name'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['name']) ?></div>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="form-label fw-medium">Bio</label>
                    <textarea name="bio" class="form-control" rows="5"><?= htmlspecialchars($old['bio'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Professional</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Certifications</label>
                    <textarea name="certifications" class="form-control" rows="3"
                              placeholder="e.g. Certified by INELDA 2022"><?= htmlspecialchars($old['certifications'] ?? '') ?></textarea>
                </div>
                <div>
                    <label class="form-label fw-medium">Years of Experience</label>
                    <input type="number" name="years_experience" class="form-control" style="max-width:120px;"
                           min="0" max="99" value="<?= htmlspecialchars($old['years_experience'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Contact</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" required class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               value="<?= htmlspecialchars($old['email'] ?? '') ?>">
                        <?php if (isset($errors['email'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Phone</label>
                        <input type="tel" name="phone" class="form-control"
                               value="<?= htmlspecialchars($old['phone'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Website</label>
                        <input type="url" name="website" class="form-control <?= isset($errors['website']) ? 'is-invalid' : '' ?>"
                               placeholder="https://" value="<?= htmlspecialchars($old['website'] ?? '') ?>">
                        <?php if (isset($errors['website'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['website']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Location</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">City <span class="text-danger">*</span></label>
                        <input type="text" name="city" class="form-control <?= isset($errors['city']) ? 'is-invalid' : '' ?>"
                               value="<?= htmlspecialchars($old['city'] ?? '') ?>">
                        <?php if (isset($errors['city'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['city']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Country <span class="text-danger">*</span></label>
                        <select name="country" id="country" class="form-select <?= isset($errors['country']) ? 'is-invalid' : '' ?>">
                            <option value="">Select a country…</option>
                            <?php foreach ($countryList as $c): ?>
                            <option value="<?= htmlspecialchars($c) ?>" <?= ($old['country'] ?? '') === $c ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['country'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['country']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Latitude <span class="text-danger">*</span></label>
                        <input type="text" name="latitude" inputmode="decimal"
                               class="form-control <?= isset($errors['latitude']) ? 'is-invalid' : '' ?>"
                               placeholder="e.g. 59.3293" value="<?= htmlspecialchars($old['latitude'] ?? '') ?>">
                        <?php if (isset($errors['latitude'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['latitude']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Longitude <span class="text-danger">*</span></label>
                        <input type="text" name="longitude" inputmode="decimal"
                               class="form-control <?= isset($errors['longitude']) ? 'is-invalid' : '' ?>"
                               placeholder="e.g. 18.0686" value="<?= htmlspecialchars($old['longitude'] ?? '') ?>">
                        <?php if (isset($errors['longitude'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['longitude']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="form-text mt-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Right-click any location on <a href="https://maps.google.com" target="_blank" rel="noreferrer">Google Maps</a>
                    and select "What's here?" to copy your coordinates.
                </p>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Photo</div>
            <div class="card-body">
                <input type="file" name="photo" id="photo" accept="image/*"
                       class="form-control <?= isset($errors['photo']) ? 'is-invalid' : '' ?>"
                       onchange="previewPhoto(this)">
                <?php if (isset($errors['photo'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['photo']) ?></div>
                <?php endif; ?>
                <div id="photoPreview" class="mt-2"></div>
                <p class="form-text">JPG, PNG, WebP or GIF — max 5 MB.</p>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Background &amp; services</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-medium" for="lgbtq_affirming">LGBTQIA+ affirming</label>
                    <select name="lgbtq_affirming" id="lgbtq_affirming" class="form-select" style="max-width:220px;">
                        <?php foreach (['yes' => 'Yes', 'no' => 'No', 'not_specified' => 'Not specified'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= ($old['lgbtq_affirming'] ?? 'not_specified') === $val ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium" for="heritage_id">Shared heritage / cultural background</label>
                    <select name="heritage_id" id="heritage_id" class="form-select" style="max-width:320px;">
                        <option value="">— Select —</option>
                        <?php foreach ($heritages as $h): ?>
                        <option value="<?= $h['id'] ?>" <?= (string)($old['heritage_id'] ?? '') === (string)$h['id'] ? 'selected' : '' ?>><?= htmlspecialchars($h['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-check form-switch mb-0">
                    <input type="checkbox" class="form-check-input" role="switch"
                           name="online_sessions" id="online_sessions" value="1"
                           <?= !empty($old['online_sessions']) ? 'checked' : '' ?>>
                    <label class="form-check-label fw-medium" for="online_sessions">Online sessions available</label>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header py-3">Type of doula</div>
            <div class="card-body">
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($categories as $cat): ?>
                    <div class="form-check">
                        <input type="radio" class="form-check-input" name="categories[]"
                               value="<?= $cat['id'] ?>" id="cat_<?= $cat['id'] ?>"
                               <?= in_array($cat['id'], array_map('intval', $old['categories'] ?? [])) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="cat_<?= $cat['id'] ?>">
                            <?= htmlspecialchars($cat['name']) ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header py-3">Languages</div>
            <div class="card-body">
                <div class="lang-scroll">
                    <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 g-1">
                        <?php foreach ($languages as $l): ?>
                        <div class="col">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" name="languages[]"
                                       value="<?= $l['id'] ?>" id="lang_<?= $l['id'] ?>"
                                       <?= in_array($l['id'], array_map('intval', $old['languages'] ?? [])) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="lang_<?= $l['id'] ?>">
                                    <?= htmlspecialchars($l['name']) ?>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mb-5">
            <button type="submit" class="btn btn-dark px-4">
                <i class="bi bi-send me-1"></i> Submit Profile
            </button>
        </div>

    </form>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
new TomSelect('#country', { create: false, maxOptions: 300 });

function previewPhoto(input) {
    const preview = document.getElementById('photoPreview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            preview.innerHTML = '<img src="' + e.target.result + '" style="max-height:120px;" class="img-thumbnail rounded-3">';
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>
</body>
</html>
