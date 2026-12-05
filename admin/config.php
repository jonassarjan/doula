<?php
// Admin login (admin/login.php). The password is stored only as a bcrypt hash;
// generate a new one with: php -r "echo password_hash('new-password', PASSWORD_DEFAULT), PHP_EOL;"
define('ADMIN_EMAIL',         'sacredcirclecic@gmail.com');
define('ADMIN_PASSWORD_HASH', '$2y$10$iFGvuBN//F3lysJe9ZsATOfIo6GjT9oujoEOeDKtkSxdIQIAW2BaW');

// Receives the "new doula registration" mail (register.php) and is the
// Reply-To on the "your profile is live" mail sent to approved doulas.
// Same as the admin login for now; set a separate address here if needed.
define('NOTIFY_EMAIL',        ADMIN_EMAIL);

// On a subdirectory install (Laragon): set APP_BASE_URL=/doula in the Apache vhost env.
// On the production domain root: omit it or set it to empty string.
define('BASE_URL',   rtrim(getenv('APP_BASE_URL') ?: '', '/'));
define('BASE_PATH',  dirname(__DIR__));
define('UPLOAD_DIR', BASE_PATH . '/uploads/');
define('UPLOAD_URL', BASE_URL  . '/uploads/');
