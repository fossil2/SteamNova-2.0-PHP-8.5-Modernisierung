<?php

declare(strict_types=1);

require_once __DIR__ . '/PasswordService.class.php';
require_once __DIR__ . '/TokenService.class.php';

final class EmailChangeService
{
    public const TTL = 1800;

    public static function validEmail(mixed $value): bool
    {
        return is_string($value)
            && strlen($value) <= 64
            && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** The same universe lock used by registration and activation serializes address claims. */
    private static function lockUniverse(Database $db, int $uni): bool
    {
        return (bool) $db->selectSingle(
            'SELECT uni FROM %%CONFIG%% WHERE uni = :uni FOR UPDATE',
            [':uni' => $uni]
        );
    }

    private static function account(Database $db, int $id, int $uni): array|false
    {
        return $db->selectSingle(
            'SELECT username, password, email, email_2, authlevel, is_bot, is_alien_npc, bana
             FROM %%USERS%% WHERE id = :id AND universe = :uni FOR UPDATE',
            [':id' => $id, ':uni' => $uni]
        );
    }

    public static function eligible(array $row): bool
    {
        return (int) $row['is_bot'] === 0
            && (int) $row['is_alien_npc'] === 0
            && (int) $row['bana'] === 0
            && self::validEmail($row['email_2']);
    }

    private static function authorized(
        Database $db,
        int $id,
        array $row,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sessionId
    ): bool {
        return self::eligible($row)
            && self::activeSession($db, $id, $sessionId)
            && PasswordService::verify($password, $row['password']);
    }

    private static function activeSession(
        Database $db,
        int $id,
        #[SensitiveParameter] string $sessionId
    ): bool {
        if ($sessionId === '') {
            return false;
        }

        $cutoff = time() - SESSION_LIFETIME;
        return (bool) $db->selectSingle(
            'SELECT sessionID FROM %%SESSION%%
             WHERE sessionID = :sid AND userID = :id
               AND created > :created AND lastonline > :seen FOR UPDATE',
            [':sid' => $sessionId, ':id' => $id, ':created' => $cutoff, ':seen' => $cutoff]
        );
    }

    /** Only while holding the universe lock; repeat this check at confirmation. */
    private static function available(Database $db, int $id, int $uni, string $address): bool
    {
        return !$db->selectSingle(
            'SELECT id FROM %%USERS%% WHERE universe = :uni AND id <> :id
             AND (email = :email OR email_2 = :perma) LIMIT 1',
            [':uni' => $uni, ':id' => $id, ':email' => $address, ':perma' => $address]
        ) && !$db->selectSingle(
            'SELECT validationID FROM %%USERS_VALID%% WHERE universe = :uni
             AND email = :email AND date > :cutoff LIMIT 1',
            [':uni' => $uni, ':email' => $address, ':cutoff' => time() - 86400]
        );
    }

    /** Store a pending change; neither of the live email fields is modified. */
    public static function request(
        int $id,
        int $uni,
        mixed $newAddress,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sessionId
    ): array {
        if ($id <= 0 || $uni <= 0 || !self::validEmail($newAddress) || $sessionId === '') {
            return ['status' => 'denied'];
        }

        return Database::get()->transaction(
            static function (Database $db) use ($id, $uni, $newAddress, $password, $sessionId): array {
                if (!self::lockUniverse($db, $uni)) {
                    return ['status' => 'denied'];
                }

                $row = self::account($db, $id, $uni);
                if (!$row || !self::authorized($db, $id, $row, $password, $sessionId)) {
                    return ['status' => 'denied'];
                }

                // For legacy unsettled addresses, only email_2 is the established address.
                if (strcasecmp($newAddress, $row['email_2']) === 0) {
                    return ['status' => 'unchanged'];
                }

                if (!self::available($db, $id, $uni, $newAddress)) {
                    return ['status' => 'unavailable'];
                }

                $requestId = bin2hex(random_bytes(16));
                $oldCode = TokenService::generate();
                $newCode = TokenService::generate();
                $expires = time() + self::TTL;

                if (!$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $id])
                    || !$db->insert(
                        'INSERT INTO %%EMAIL_CHANGE%%
                         (user_id, universe, request_id, email_snapshot, old_email, new_email,
                          credential_digest, old_digest, new_digest, expires_at)
                         VALUES (:id, :uni, :request, :snapshot, :old_email, :new_email,
                                 :credential, :old_digest, :new_digest, :expires)',
                        [
                            ':id' => $id,
                            ':uni' => $uni,
                            ':request' => $requestId,
                            ':snapshot' => $row['email'],
                            ':old_email' => $row['email_2'],
                            ':new_email' => $newAddress,
                            ':credential' => hash('sha256', $row['password']),
                            ':old_digest' => TokenService::digest($oldCode),
                            ':new_digest' => TokenService::digest($newCode),
                            ':expires' => $expires,
                        ]
                    )) {
                    throw new RuntimeException('Email change request write failed.');
                }

                // Plaintext codes exist only in this result for mail delivery.
                return [
                    'status' => 'pending',
                    'request_id' => $requestId,
                    'name' => $row['username'],
                    'old_email' => $row['email_2'],
                    'new_email' => $newAddress,
                    'old_code' => $oldCode,
                    'new_code' => $newCode,
                    'expires_at' => $expires,
                ];
            }
        );
    }

    /** Safe to call for a failed delivery; cannot remove a newer request. */
    public static function cancelFailedDelivery(int $id, int $uni, string $requestId): void
    {
        Database::get()->delete(
            'DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id AND universe = :uni AND request_id = :request',
            [':id' => $id, ':uni' => $uni, ':request' => $requestId]
        );
    }

    /** Return display data only; never return token or credential digests to the template. */
    public static function pending(int $id, int $uni): ?array
    {
        $row = Database::get()->selectSingle(
            'SELECT old_email, new_email, expires_at FROM %%EMAIL_CHANGE%%
             WHERE user_id = :id AND universe = :uni AND expires_at > :now',
            [':id' => $id, ':uni' => $uni, ':now' => time()]
        );

        return $row ?: null;
    }

    /** A cancellation also requires a fresh password and active account session. */
    public static function cancel(
        int $id,
        int $uni,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sessionId
    ): string {
        if ($id <= 0 || $uni <= 0 || $sessionId === '') {
            return 'denied';
        }

        return Database::get()->transaction(
            static function (Database $db) use ($id, $uni, $password, $sessionId): string {
                $row = self::account($db, $id, $uni);
                if (!$row || !self::authorized($db, $id, $row, $password, $sessionId)) {
                    return 'denied';
                }

                if (!$db->delete(
                    'DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id AND universe = :uni',
                    [':id' => $id, ':uni' => $uni]
                )) {
                    throw new RuntimeException('Email change cancellation failed.');
                }

                return $db->rowCount() > 0 ? 'cancelled' : 'unchanged';
            }
        );
    }

    /** Consume both independent codes in the authenticated session, then revoke authorizations. */
    public static function confirm(
        int $id,
        int $uni,
        #[SensitiveParameter] mixed $oldCode,
        #[SensitiveParameter] mixed $newCode,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sessionId
    ): string {
        if ($id <= 0 || $uni <= 0 || $sessionId === ''
            || !TokenService::isValid($oldCode) || !TokenService::isValid($newCode)) {
            return 'invalid';
        }

        return Database::get()->transaction(
            static function (Database $db) use ($id, $uni, $oldCode, $newCode, $password, $sessionId): string {
                if (!self::lockUniverse($db, $uni)) {
                    return 'denied';
                }

                $row = self::account($db, $id, $uni);
                if (!$row || !self::authorized($db, $id, $row, $password, $sessionId)) {
                    return 'denied';
                }

                $pending = $db->selectSingle(
                    'SELECT * FROM %%EMAIL_CHANGE%% WHERE user_id = :id AND universe = :uni FOR UPDATE',
                    [':id' => $id, ':uni' => $uni]
                );

                if (!$pending || (int) $pending['expires_at'] <= time()
                    || $pending['email_snapshot'] !== $row['email']
                    || $pending['old_email'] !== $row['email_2']
                    || !hash_equals($pending['credential_digest'], hash('sha256', $row['password']))
                    || !TokenService::verify($oldCode, $pending['old_digest'])
                    || !TokenService::verify($newCode, $pending['new_digest'])) {
                    return 'invalid';
                }

                $address = $pending['new_email'];
                if (!self::validEmail($address) || !self::available($db, $id, $uni, $address)) {
                    return 'unavailable';
                }

                if (!$db->update(
                    'UPDATE %%USERS%% SET email = :email, email_2 = :perma, setmail = 0
                     WHERE id = :id AND universe = :uni',
                    [':email' => $address, ':perma' => $address, ':id' => $id, ':uni' => $uni]
                ) || $db->rowCount() !== 1) {
                    throw new RuntimeException('Email change update failed.');
                }

                if (!$db->delete('DELETE FROM %%SESSION%% WHERE userID = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $id])) {
                    throw new RuntimeException('Email change authorization revocation failed.');
                }

                return 'confirmed';
            }
        );
    }

    /**
     * Explicit support override, only called from the authenticated admin page.
     * Recheck actor credentials, hierarchy, target and uniqueness under DB locks.
     * A privileged account cannot use this to change its own or the root address.
     */
    public static function adminReplace(
        int $actorId,
        int $targetId,
        int $uni,
        mixed $address,
        #[SensitiveParameter] mixed $adminPassword,
        #[SensitiveParameter] string $adminSessionId
    ): array {
        if ($actorId <= 0 || $targetId <= 0 || $actorId === $targetId
            || $targetId === ROOT_USER || $uni <= 0 || !self::validEmail($address)) {
            return ['status' => 'denied'];
        }

        return Database::get()->transaction(
            static function (Database $db) use ($actorId, $targetId, $uni, $address, $adminPassword, $adminSessionId): array {
                if (!self::lockUniverse($db, $uni)) {
                    return ['status' => 'denied'];
                }

                $actor = $db->selectSingle(
                    'SELECT password, authlevel, is_bot, is_alien_npc, bana
                     FROM %%USERS%% WHERE id = :id FOR UPDATE',
                    [':id' => $actorId]
                );
                $target = self::account($db, $targetId, $uni);

                if (!$actor || !$target || (int) $actor['authlevel'] <= AUTH_USR
                    || (int) $actor['is_bot'] !== 0 || (int) $actor['is_alien_npc'] !== 0
                    || (int) $actor['bana'] !== 0
                    || (int) $target['is_bot'] !== 0 || (int) $target['is_alien_npc'] !== 0
                    || ($actorId !== ROOT_USER && (int) $actor['authlevel'] <= (int) $target['authlevel'])
                    || !self::activeSession($db, $actorId, $adminSessionId)
                    || !PasswordService::verify($adminPassword, $actor['password'])) {
                    return ['status' => 'denied'];
                }

                if ($target['email'] === $address && $target['email_2'] === $address) {
                    return ['status' => 'unchanged'];
                }

                if (!self::available($db, $targetId, $uni, $address)) {
                    return ['status' => 'unavailable'];
                }

                if (!$db->update(
                    'UPDATE %%USERS%% SET email = :email, email_2 = :perma, setmail = 0
                     WHERE id = :id AND universe = :uni',
                    [':email' => $address, ':perma' => $address, ':id' => $targetId, ':uni' => $uni]
                ) || $db->rowCount() !== 1) {
                    throw new RuntimeException('Admin email update failed.');
                }

                if (!$db->delete('DELETE FROM %%SESSION%% WHERE userID = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $targetId])) {
                    throw new RuntimeException('Admin email authorization revocation failed.');
                }

                return [
                    'status' => 'confirmed',
                    'old_email' => $target['email'],
                    'old_perma' => $target['email_2'],
                    'new_email' => $address,
                ];
            }
        );
    }
}
