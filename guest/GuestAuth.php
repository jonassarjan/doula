<?php
class GuestAuth
{
    public static function check(): bool
    {
        return !empty($_SESSION['guest_logged_in']);
    }

    public static function require(): void
    {
        if (!self::check()) {
            header('Location: ' . BASE_URL . '/guest/login.php');
            exit;
        }
    }

    public static function attempt(string $username, string $password): bool
    {
        if ($username === GUEST_USERNAME && $password === GUEST_PASSWORD) {
            session_regenerate_id(true);
            $_SESSION['guest_logged_in'] = true;
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        unset($_SESSION['guest_logged_in']);
    }
}
