<?php
/*
 * Small mail helper used by register.php and the admin pages.
 * Uses PHP's mail(); locally Laragon routes it to Mailpit (http://localhost:8025).
 * Requires BASE_URL (admin/config.php) to be defined.
 */
class Mailer
{
    public const SITE_NAME = 'Death Doula Registry';

    /** Strip line breaks so user input can't inject mail headers. */
    public static function oneLine($s): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', (string)$s));
    }

    /** Absolute URL to a path on this site, e.g. siteUrl('/admin/'). */
    public static function siteUrl(string $path = '/'): string
    {
        $host   = preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        $scheme = ($_SERVER['HTTPS'] ?? '') === 'on' ? 'https' : 'http';
        return "$scheme://$host" . BASE_URL . $path;
    }

    /**
     * Send a plain-text UTF-8 email. Returns false (and logs) on failure;
     * callers should never let a failed mail block the user's action.
     */
    public static function send(string $to, string $subject, string $body, ?string $replyTo = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log("Mailer: invalid recipient '$to', mail not sent: $subject");
            return false;
        }

        $host    = preg_replace('/:\d+$/', '', preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
        $headers = [
            'From'         => self::SITE_NAME . " <noreply@$host>",
            'Content-Type' => 'text/plain; charset=UTF-8',
        ];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers['Reply-To'] = $replyTo;
        }

        $ok = @mail($to, mb_encode_mimeheader(self::oneLine($subject), 'UTF-8'), $body, $headers);
        if (!$ok) error_log("Mailer: failed to send '$subject' to $to");
        return $ok;
    }

    /** Tell the admin a new self-registered profile awaits review. */
    public static function notifyAdminOfRegistration(int $id, array $d): bool
    {
        if (!defined('NOTIFY_EMAIL')) return false;
        $l = [self::class, 'oneLine'];

        $body = "A new doula profile has been submitted and is waiting for review.\n\n"
              . "Name:    " . $l($d['name']) . "\n"
              . "City:    " . $l($d['city']) . ', ' . $l($d['country']) . "\n"
              . "Email:   " . ($l($d['email'])   ?: '—') . "\n"
              . "Phone:   " . ($l($d['phone'])   ?: '—') . "\n"
              . "Website: " . ($l($d['website']) ?: '—') . "\n\n"
              . "Review and approve it here:\n" . self::siteUrl("/admin/doulas/edit.php?id=$id") . "\n";

        return self::send(NOTIFY_EMAIL, 'New doula registration: ' . $l($d['name']), $body, $d['email'] ?? null);
    }

    /** Tell a doula their profile has been approved and is now live. */
    public static function notifyDoulaApproved(array $doula): bool
    {
        $name = self::oneLine($doula['name']);
        $body = "Dear $name,\n\n"
              . "Good news — your profile has been approved and is now active on the "
              . self::SITE_NAME . ".\n\n"
              . "People looking for a death doula can now find you on the map and in the search:\n"
              . self::siteUrl('/?name=' . rawurlencode($doula['name'])) . "\n\n"
              . "If any of your details need to change, just reply to this email.\n\n"
              . "Warm regards,\n"
              . self::SITE_NAME . "\n";

        return self::send((string)$doula['email'], 'Your profile is now live on the ' . self::SITE_NAME, $body,
                          defined('NOTIFY_EMAIL') ? NOTIFY_EMAIL : null);
    }
}
