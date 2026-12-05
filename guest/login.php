<?php
session_start();
require_once dirname(__DIR__) . '/Database.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GuestAuth.php';

if (GuestAuth::check()) {
    header('Location: ' . BASE_URL . '/guest/register.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (GuestAuth::attempt(trim($_POST['username'] ?? ''), $_POST['password'] ?? '')) {
        header('Location: ' . BASE_URL . '/guest/register.php');
        exit;
    }
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doula Registration — Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f5f6fa; display: flex; align-items: center; min-height: 100vh; }
        .card { border: none; box-shadow: 0 2px 16px rgba(0,0,0,.10); }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-9 col-md-6 col-lg-4">
            <div class="text-center mb-4">
                <i class="bi bi-heart-pulse text-dark" style="font-size:2.4rem;"></i>
                <h1 class="h4 mt-2 fw-semibold">Doula Registry</h1>
                <p class="text-muted small">Register your profile</p>
            </div>
            <div class="card rounded-4 p-4">
                <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="POST" novalidate>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Username</label>
                        <input type="text" name="username" class="form-control" autofocus autocomplete="username"
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-medium">Password</label>
                        <input type="password" name="password" class="form-control" autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-dark w-100">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Sign in
                    </button>
                </form>
            </div>
            <p class="text-center text-muted small mt-3">
                <a href="<?= BASE_URL ?>/" class="text-muted">← Back to registry</a>
            </p>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
