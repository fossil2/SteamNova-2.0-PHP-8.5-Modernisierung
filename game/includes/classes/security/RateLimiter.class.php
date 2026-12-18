<?php
declare(strict_types=1);

/** Fixed-window, database-backed attempt budget. No plaintext identifiers stored. */
final class RateLimiter
{
    public const WINDOW = 900;

    public static function allow(string $scope, string $identity, string $ip): bool
    {
        [$ipLimit, $identityLimit] = match ($scope) {
            'login' => [50, 10],
            'admin' => [30, 5],
            'register' => [10, 10],
            'recovery_request' => [15, 3],
            'recovery_redeem' => [20, 5],
            'remember' => [100, 10],
            'account_delete' => [30, 5],
            'email_change_request' => [15, 3],
            'email_change_confirm' => [20, 5],
            'email_change_cancel' => [30, 5],
            'admin_email_change' => [20, 5],
            'name_change' => [20, 5],
            'password_change' => [20, 5],
            'admin_name_change' => [20, 5],
            'admin_password_change' => [20, 5],
            'admin_ban' => [30, 10],
            default => throw new InvalidArgumentException('Unknown attempt scope.'),
        };
        $keys = [hash('sha256', $scope . ':ip:' . $ip) => $ipLimit];
        if ($identity !== '') {
            $keys[hash('sha256', $scope . ':account:' . $identity)] = $identityLimit;
        }
        ksort($keys, SORT_STRING); // consistent locking order
        $now = time();
        $cutoff = $now - self::WINDOW;
        return Database::get()->transaction(static function ($db) use ($keys, $now, $cutoff): array {
            $allowed = true;
            foreach ($keys as $key => $limit) {
                // The upsert takes an exclusive row lock until commit.
                if (!$db->insert('INSERT INTO %%AUTH_RATE_LIMIT%% (bucket_key, window_start, attempts)
                    VALUES (:key, :now, 1) ON DUPLICATE KEY UPDATE
                    attempts = IF(window_start <= :cutoff1, 1, LEAST(attempts + 1, 1000000)),
                    window_start = IF(window_start <= :cutoff2, VALUES(window_start), window_start)',
                    [':key' => $key, ':now' => $now, ':cutoff1' => $cutoff, ':cutoff2' => $cutoff])) { throw new RuntimeException('Attempt budget write failed.'); }
                $count = $db->selectSingle('SELECT attempts FROM %%AUTH_RATE_LIMIT%% WHERE bucket_key = :key FOR UPDATE', [':key' => $key], 'attempts');
                if ($count === false || $count === null) {
                    throw new RuntimeException('Attempt budget unavailable.');
                }
                $allowed = $allowed && (int) $count <= $limit;
            }
            // Database::transaction treats literal false as rollback. Return a result envelope.
            return ['allowed' => $allowed];
        })['allowed'];
    }
}
