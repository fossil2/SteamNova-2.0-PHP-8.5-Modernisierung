<?php
declare(strict_types=1);
require_once __DIR__ . '/CsrfService.class.php';
require_once __DIR__ . '/RateLimiter.class.php';
require_once __DIR__ . '/PasswordService.class.php';

/** Shared authentication messages and verification. */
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

    public static function verifyPassword(#[SensitiveParameter] mixed $password, #[SensitiveParameter] mixed $hash): bool
    {
        return PasswordService::verify($password, $hash);
    }

    public static function passwordPolicy(): string
    {
        global $LNG;
        return $LNG->getLanguage() === 'de'
            ? 'Das Passwort muss 15 bis 128 Zeichen lang sein.'
            : 'The password must contain 15 to 128 characters.';
    }
}
