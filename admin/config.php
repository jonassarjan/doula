<?php
// Default password: doula2024  — change this immediately after first login
// Admin login email — also receives a notification mail when a doula self-registers (register.php)
define('ADMIN_EMAIL',         'jonas@poolside.se');
define('ADMIN_PASSWORD_HASH', '$2y$10$9jtWeo4yXUvYeLtO3mS54e1Y63jN/O67MCZrWIUWpDaOhdgIxIkxm');

// On a subdirectory install (Laragon): set APP_BASE_URL=/doula in the Apache vhost env.
// On the production domain root: omit it or set it to empty string.
define('BASE_URL',   rtrim(getenv('APP_BASE_URL') ?: '', '/'));
define('BASE_PATH',  dirname(__DIR__));
define('UPLOAD_DIR', BASE_PATH . '/uploads/');
define('UPLOAD_URL', BASE_URL  . '/uploads/');
