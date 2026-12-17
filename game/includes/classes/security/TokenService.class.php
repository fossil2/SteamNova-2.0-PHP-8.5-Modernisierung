<?php

declare(strict_types=1);

/** Random bearer-token primitives; expiry, purpose and use are caller duties. */
final class TokenService
{
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function isValid(#[SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && preg_match('/\A[0-9a-f]{64}\z/D', $token) === 1;
    }

    public static function digest(#[SensitiveParameter] string $token): string
    {
        if (!self::isValid($token)) {
            throw new InvalidArgumentException('Invalid token format.');
        }
        return hash('sha256', $token);
    }

    public static function verify(#[SensitiveParameter] mixed $token, #[SensitiveParameter] mixed $digest): bool
    {
        return self::isValid($token)
            && self::isValid($digest)
            && hash_equals($digest, self::digest($token));
    }
}
