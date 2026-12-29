<?php
/**
 * Outgoing mail for verification codes.
 *
 * No mail service is configured in this project. When MAIL_ENABLED is off,
 * a message is not sent over the internet: the text is written to
 * storage/mail.log instead. That lets the development demo show and test
 * the whole flow. On a public site, set MAIL_ENABLED=1 in the environment
 * and configure PHP's mail() transport (or replace send_system_email with
 * a real provider) so codes reach the real inbox.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** Is real delivery switched on? */
function mail_delivery_enabled(): bool
{
    return config_env('MAIL_ENABLED', '0') === '1';
}

function mail_from_address(): string
{
    return config_env('MAIL_FROM', 'no-reply@subscription-manager.local');
}

/**
 * Send one message. Returns ['sent' => bool, 'logged' => bool].
 * "logged" means the message went to storage/mail.log (development mode).
 */
function send_system_email(string $to, string $subject, string $body): array
{
    $headers = "From: " . mail_from_address() . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";

    if (mail_delivery_enabled()) {
        $ok = @mail($to, $subject, $body, $headers);
        if ($ok) {
            @file_put_contents(sms_storage_dir() . '/mail.log', sms_mail_entry($to, $subject, $body, 'sent'), FILE_APPEND);
        }
        return ['sent' => (bool) $ok, 'logged' => false];
    }

    @file_put_contents(sms_storage_dir() . '/mail.log', sms_mail_entry($to, $subject, $body, 'dev-log'), FILE_APPEND);
    return ['sent' => true, 'logged' => is_file(sms_storage_dir() . '/mail.log')];
}

function sms_storage_dir(): string
{
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function sms_mail_entry(string $to, string $subject, string $body, string $mode): string
{
    return '[' . date('Y-m-d H:i:s') . '] (' . $mode . ") To: {$to}\nSubject: {$subject}\n{$body}\n"
        . str_repeat('-', 60) . "\n";
}

/** A short human hint shown under the form after a code was created. */
function mail_delivery_hint(): string
{
    if (mail_delivery_enabled()) {
        return 'The code expires in 15 minutes.';
    }
    return 'Email delivery is not configured on this server, so the code was written to storage/mail.log instead (development mode).';
}
