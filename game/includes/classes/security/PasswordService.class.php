<?php

declare(strict_types=1);

/** Central password primitives. No HTTP, database or session side effects. */
final class PasswordService
{
    public const MIN_LENGTH = 15;
    public const MAX_LENGTH = 128;
    public const MAX_BYTES = 1024;

    private const ARGON_OPTIONS = [
        'memory_cost' => 19456,
        'time_cost' => 2,
        'threads' => 1,
    ];

    public static function isSupported(): bool
    {
        return in_array('argon2id', password_algos(), true);
    }

    /** Read raw POST data only; never escape, trim or transform passwords. */
    public static function readPost(string $field): ?string
    {
        $value = $_POST[$field] ?? null;
        return self::isValidInput($value) ? $value : null;
    }

    private static function isValidInput(#[SensitiveParameter] mixed $value): bool
    {
        return is_string($value)
            && $value !== ''
            && strlen($value) <= self::MAX_BYTES
            && !str_contains($value, "\0")
            && preg_match('//u', $value) === 1;
    }

    /** Stable error keys; callers translate them into localized messages. */
    public static function validateNew(#[SensitiveParameter] mixed $password): ?string
    {
        if (!self::isValidInput($password)) {
            return 'invalid';
        }
        $length = preg_match_all('/./us', $password);
        if ($length === false) {
            return 'invalid';
        }
        if ($length < self::MIN_LENGTH) {
            return 'too_short';
        }
        if ($length > self::MAX_LENGTH) {
            return 'too_long';
        }
        return null;
    }

    public static function hashNew(#[SensitiveParameter] mixed $password): string
    {
        $error = self::validateNew($password);
        if ($error !== null) {
            throw new InvalidArgumentException('Invalid new password: ' . $error);
        }
        if (!self::isSupported()) {
            throw new RuntimeException('Argon2id support is required.');
        }
        return password_hash($password, PASSWORD_ARGON2ID, self::ARGON_OPTIONS);
    }

    /**
     * Compare the exact supplied input with a known hash. Legacy input
     * normalization (if needed) belongs in the migration/authentication flow,
     * never in this primitive. Do not silently migrate a legacy password.
     */
    public static function verify(#[SensitiveParameter] mixed $password, #[SensitiveParameter] mixed $hash): bool
    {
        if (!self::isValidInput($password) || !is_string($hash) || strlen($hash) > 255) {
            return false;
        }
        $algorithm = password_get_info($hash)['algoName'];
        if (!in_array($algorithm, ['bcrypt', 'argon2id'], true)) {
            return false;
        }
        return password_verify($password, $hash);
    }

    /** Only evaluate for a verified password. No database update here. */
    public static function needsRehash(#[SensitiveParameter] string $hash): bool
    {
        if (!self::isSupported()) {
            throw new RuntimeException('Argon2id support is required.');
        }
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, self::ARGON_OPTIONS);
    }
}
