<?php
declare(strict_types=1);
require_once __DIR__ . '/CsrfService.class.php';
require_once __DIR__ . '/RateLimiter.class.php';
require_once __DIR__ . '/PasswordService.class.php';

/** Temporary bridge while legacy password creation is replaced in the next stage. */
final class AuthGate
{
    public static function text(string $key): string
    {
        global $LNG;
        $de = $LNG->getLanguage() === 'de';
        return match ($key) {
            'csrf' => $de ? 'Ungültige Anfrage. Bitte Seite neu laden.' : 'Invalid request. Reload the page.',
            'limit' => $de ? 'Zu viele Versuche. Bitte später erneut versuchen.' : 'Too many attempts. Try again later.',
            'credentials' => $de ? 'Anmeldedaten ungültig.' : 'Invalid credentials.',
            'unavailable' => $de ? 'Diese Funktion wird derzeit erneuert.' : 'This feature is temporarily unavailable.',
            'server' => $de ? 'Anmeldung derzeit nicht möglich.' : 'Authentication currently unavailable.',
            default => throw new InvalidArgumentException('Unknown message.'),
        };
    }

    /** POST-only adapter for registration until its legacy field processing is replaced. */
    public static function legacyPost(string $field, string|int $default, bool $multibyte = false): string|int
    {
        $value = $_POST[$field] ?? null;
        if (!is_string($value)) { return $default; }
        if (is_int($default)) { return (int) $value; }
        $value = trim(htmlspecialchars(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value), ENT_QUOTES, 'UTF-8'));
        if ($multibyte) { return preg_match('/^./u', $value) === 1 ? $value : ''; }
        return preg_replace('/[\x80-\xFF]/', '?', $value);
    }

    public static function verifyPassword(#[SensitiveParameter] mixed $password, #[SensitiveParameter] mixed $hash): bool
    {
        if (!is_string($password) || !is_string($hash)) {
            return false;
        }
        if (password_get_info($hash)['algoName'] === 'argon2id') {
            return PasswordService::verify($password, $hash);
        }
        // Temporary Test 2B bridge: match historical _GP transformation only for existing bcrypt.
        if (password_get_info($hash)['algoName'] !== 'bcrypt') {
            return false;
        }
        $legacy = trim(htmlspecialchars(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $password), ENT_QUOTES, 'UTF-8'));
        return $legacy !== '' && preg_match('/^./u', $legacy) === 1 && password_verify($legacy, $hash);
    }
}
