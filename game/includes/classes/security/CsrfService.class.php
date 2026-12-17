<?php
declare(strict_types=1);
require_once __DIR__ . '/TokenService.class.php';

final class CsrfService
{
    private const TTL = 3600;

    public static function issue(string $scope): string
    {
        Session::load();
        $entry = $_SESSION['csrf_v2'][$scope] ?? null;
        if (!self::validEntry($entry)) {
            $entry = ['token' => TokenService::generate(), 'expires' => time() + self::TTL];
            $_SESSION['csrf_v2'][$scope] = $entry;
        }
        return $entry['token'];
    }

    public static function checkPost(string $scope, string $field = 'csrfToken'): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        Session::load();
        $entry = $_SESSION['csrf_v2'][$scope] ?? null;
        $provided = $_POST[$field] ?? null;
        return self::validEntry($entry) && TokenService::isValid($provided)
            && hash_equals($entry['token'], $provided);
    }

    private static function validEntry(mixed $entry): bool
    {
        return is_array($entry) && TokenService::isValid($entry['token'] ?? null)
            && is_int($entry['expires'] ?? null) && $entry['expires'] > time();
    }
}
