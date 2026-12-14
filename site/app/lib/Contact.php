<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Contact form: validation, spam protection, rate limiting and sending.
 *
 * Spam protection without CAPTCHAs or cookies:
 *  - "website" honeypot field, hidden from people;
 *  - signed timestamp token: rejects forms posted in under MIN_SECONDS, or
 *    without a token from our own page;
 *  - per-IP limit (pseudonymised) of MAX_PER_HOUR messages.
 */
final class Contact
{
    private const MIN_SECONDS = 3;
    private const MAX_AGE = 86400;
    private const MAX_PER_HOUR = 5;

    /** Token embedded in the form: "<unix time>.<hmac>". */
    public static function token(?int $time = null): string
    {
        $time = $time ?? time();
        return $time . '.' . substr(hash_hmac('sha256', "contact|$time", Privacy::secret()), 0, 32);
    }

    /** Read the submitted fields from a form post or a JSON body. */
    public static function input(): array
    {
        $type = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (stripos($type, 'application/json') !== false) {
            $data = json_decode((string) file_get_contents('php://input'), true);
            $data = is_array($data) ? $data : [];
        } else {
            $data = $_POST;
        }
        $out = [];
        foreach (['name', 'email', 'message', 'website', 'token'] as $key) {
            $out[$key] = isset($data[$key]) && is_scalar($data[$key]) ? trim((string) $data[$key]) : '';
        }
        return $out;
    }

    /**
     * @return array{ok:bool,status:int,event:string,message:string,errors:array<string,string>}
     */
    public static function handle(array $in, ?callable $send = null): array
    {
        // Bots that fill the honeypot get a fake success, so they don't adapt.
        if ($in['website'] !== '') {
            return self::result(true, 200, 'spam-honeypot', 'Thank you, your message has been sent.');
        }
        $tokenError = self::checkToken($in['token']);
        if ($tokenError !== null) {
            return self::result(false, 400, 'rejected-token', $tokenError);
        }

        $errors = self::validate($in);
        if ($errors) {
            return self::result(false, 422, 'invalid', 'Please correct the highlighted fields.', $errors);
        }

        if (!RateLimiter::hit('contact', Privacy::ipKey(), self::MAX_PER_HOUR, 3600)) {
            return self::result(false, 429, 'rate-limited', 'Too many messages from your connection. Please try again in an hour.');
        }

        try {
            ($send ?? [self::class, 'send'])($in['name'], $in['email'], $in['message']);
        } catch (Throwable $e) {
            error_log('Contact form mail failed: ' . $e->getMessage());
            return self::result(false, 500, 'mail-error', 'Sorry, your message could not be sent right now. Please try again later or write to the email address above.');
        }
        return self::result(true, 200, 'sent', 'Thank you, your message has been sent. I will get back to you as soon as possible.');
    }

    /** @return array<string,string> field => error */
    public static function validate(array $in): array
    {
        $errors = [];
        $len = static function (string $s): int {
            return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
        };
        if ($in['name'] === '') {
            $errors['name'] = 'Please enter your name.';
        } elseif ($len($in['name']) > 100 || preg_match('/[\r\n]/', $in['name'])) {
            $errors['name'] = 'Please enter a shorter name (100 characters at most, on one line).';
        }
        if ($in['email'] === '' || !filter_var($in['email'], FILTER_VALIDATE_EMAIL) || $len($in['email']) > 254) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($len($in['message']) < 10) {
            $errors['message'] = 'Please write a message of at least 10 characters.';
        } elseif ($len($in['message']) > 5000) {
            $errors['message'] = 'Please keep the message under 5000 characters.';
        }
        return $errors;
    }

    public static function send(string $name, string $email, string $message): void
    {
        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer is not installed: run "composer install --no-dev" in site/ and upload vendor/.');
        }
        $from = Env::get('MAIL_FROM_ADDRESS');
        $to = Env::get('MAIL_TO_ADDRESS') ?: field(Content::get('profile'), 'email');
        if (!$from || !$to) {
            throw new RuntimeException('MAIL_FROM_ADDRESS and MAIL_TO_ADDRESS must be set in private/.env');
        }

        $mail = new PHPMailer(true);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $host = Env::get('MAIL_HOST');
        if ($host) {
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = (int) Env::get('MAIL_PORT', '587');
            $mail->SMTPAuth = Env::get('MAIL_USERNAME') !== null;
            $mail->Username = (string) Env::get('MAIL_USERNAME', '');
            $mail->Password = (string) Env::get('MAIL_PASSWORD', '');
            $enc = strtolower((string) Env::get('MAIL_ENCRYPTION', 'tls'));
            $mail->SMTPSecure = $enc === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($enc === 'none' ? '' : PHPMailer::ENCRYPTION_STARTTLS);
        } else {
            $mail->isMail(); // the host's own mail() transport
        }
        $mail->setFrom($from, (string) Env::get('MAIL_FROM_NAME', 'Portfolio contact form'));
        $mail->addAddress($to);
        $mail->addReplyTo($email, $name);
        $mail->isHTML(false);
        $mail->Subject = 'Portfolio message from ' . $name;
        $mail->Body = "Name: $name\nEmail: $email\nSent: " . gmdate('Y-m-d H:i') . " UTC\n\n" . $message . "\n";
        $mail->send();
    }

    private static function checkToken(string $token): ?string
    {
        $expired = 'This form has expired. Please reload the page and send your message again.';
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{32})$/', $token, $m)) {
            return 'Please send your message using the form on the contact page.';
        }
        if (!hash_equals(self::token((int) $m[1]), $token)) {
            return $expired;
        }
        $age = time() - (int) $m[1];
        if ($age < self::MIN_SECONDS) {
            return 'That was quick! Please wait a few seconds and send again.';
        }
        if ($age > self::MAX_AGE) {
            return $expired;
        }
        return null;
    }

    private static function result(bool $ok, int $status, string $event, string $message, array $errors = []): array
    {
        return ['ok' => $ok, 'status' => $status, 'event' => $event, 'message' => $message, 'errors' => $errors];
    }
}
