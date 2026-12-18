<?php

declare(strict_types=1);

require_once __DIR__ . '/TokenService.class.php';
require_once __DIR__ . '/PasswordService.class.php';
require_once __DIR__ . '/BanService.class.php';

/**
 * Password recovery for ordinary players
 * with a settled email address.
 */
final class RecoveryService
{
    public const TTL = 1800;

    private static function eligible(?array $row): bool
    {
        return $row !== null
            && (int) $row['authlevel'] === AUTH_USR
            && (int) $row['is_bot'] === 0
            && (int) $row['is_alien_npc'] === 0
            && (int) $row['bana'] === 0
            && $row['email'] === $row['email_2']
            && filter_var(
                $row['email'],
                FILTER_VALIDATE_EMAIL
            ) !== false
            && password_get_info(
                $row['password']
            )['algoName'] === 'argon2id';
    }

    /**
     * Generate a recovery code.
     * The caller sends it only to the stored email address.
     */
    public static function issue(
        int $uni,
        string $name,
        string $email
    ): ?array {
        return Database::get()->transaction(
            static function (Database $db)
                use ($uni, $name, $email): ?array {

                $rows = $db->select(
                    'SELECT id, username, email, email_2,
                            password, authlevel, is_bot,
                            is_alien_npc, bana
                     FROM %%USERS%%
                     WHERE universe = :uni
                       AND username = :name
                       AND email_2 = :email
                     LIMIT 2 FOR UPDATE',
                    [
                        ':uni'   => $uni,
                        ':name'  => $name,
                        ':email' => $email
                    ]
                );

                $row = count($rows) === 1
                    ? $rows[0]
                    : null;

                // A suspended account may recover only after its deadline has elapsed.
                // This is the same locked expiry path as login and CleanerCronjob.
                if ($row && (int)$row['bana'] !== 0
                    && BanService::expireInTransaction($db, (int)$row['id'], $uni)) {
                    $row['bana'] = 0;
                }

                if (!self::eligible($row)) {
                    return null;
                }

                $id = (int) $row['id'];
                $code = TokenService::generate();

                // Revoke previous recovery codes.
                $db->delete(
                    'DELETE FROM %%LOSTPASSWORD%%
                     WHERE userID = :id',
                    [
                        ':id' => $id
                    ]
                );

                // Store only the token digest.
                if (!$db->insert(
                    'INSERT INTO %%LOSTPASSWORD%%
                     (
                        userID,
                        universe,
                        token_digest,
                        email_snapshot,
                        expires_at
                     )
                     VALUES
                     (
                        :id,
                        :uni,
                        :digest,
                        :email,
                        :expires
                     )',
                    [
                        ':id'      => $id,
                        ':uni'     => $uni,
                        ':digest'  => TokenService::digest($code),
                        ':email'   => $row['email_2'],
                        ':expires' => time() + self::TTL
                    ]
                )) {
                    throw new RuntimeException(
                        'Recovery write failed.'
                    );
                }

                return [
                    'id'    => $id,
                    'email' => $row['email_2'],
                    'name'  => $row['username'],
                    'code'  => $code
                ];
            }
        );
    }

    /**
     * Cancel a recovery code after failed mail delivery.
     */
    public static function cancel(
        int $id,
        #[SensitiveParameter] string $code
    ): void {
        Database::get()->delete(
            'DELETE FROM %%LOSTPASSWORD%%
             WHERE userID = :id
               AND token_digest = :digest',
            [
                ':id'     => $id,
                ':digest' => TokenService::digest($code)
            ]
        );
    }

    /**
     * Redeem a valid recovery code exactly once.
     */
    public static function redeem(
        int $uni,
        #[SensitiveParameter] mixed $code,
        #[SensitiveParameter] mixed $password
    ): bool {
        if (
            !TokenService::isValid($code)
            || PasswordService::validateNew($password) !== null
        ) {
            return false;
        }

        $digest = TokenService::digest($code);
        $db = Database::get();

        $candidate = $db->selectSingle(
            'SELECT userID
             FROM %%LOSTPASSWORD%%
             WHERE token_digest = :digest
               AND universe = :uni
               AND expires_at > :now',
            [
                ':digest' => $digest,
                ':uni'    => $uni,
                ':now'    => time()
            ]
        );

        if (!$candidate) {
            return false;
        }

        $id = (int) $candidate['userID'];
        $hash = PasswordService::hashNew($password);

        return $db->transaction(
            static function (Database $db)
                use ($id, $uni, $digest, $hash): array {

                // Consistent lock order:
                // account first, then recovery token.
                $row = $db->selectSingle(
                    'SELECT password, email, email_2,
                            authlevel, is_bot,
                            is_alien_npc, bana
                     FROM %%USERS%%
                     WHERE id = :id
                       AND universe = :uni
                     FOR UPDATE',
                    [
                        ':id'  => $id,
                        ':uni' => $uni
                    ]
                );

                $token = $db->selectSingle(
                    'SELECT token_digest,
                            email_snapshot,
                            expires_at
                     FROM %%LOSTPASSWORD%%
                     WHERE userID = :id
                       AND universe = :uni
                     FOR UPDATE',
                    [
                        ':id'  => $id,
                        ':uni' => $uni
                    ]
                );

                // Recheck account and token after locking.
                if (
                    !self::eligible($row ?: null)
                    || !$token
                    || !hash_equals(
                        $token['token_digest'],
                        $digest
                    )
                    || (int) $token['expires_at'] <= time()
                    || $token['email_snapshot'] !== $row['email_2']
                ) {
                    return ['ok' => false];
                }

                // Store the new Argon2id password hash.
                if (!$db->update(
                    'UPDATE %%USERS%%
                     SET password = :hash
                     WHERE id = :id
                       AND universe = :uni',
                    [
                        ':hash' => $hash,
                        ':id'   => $id,
                        ':uni'  => $uni
                    ]
                )) {
                    throw new RuntimeException(
                        'Recovery update failed.'
                    );
                }

                // Revoke all existing sessions.
                $db->delete(
                    'DELETE FROM %%SESSION%%
                     WHERE userID = :id',
                    [
                        ':id' => $id
                    ]
                );

                // Revoke all persistent login tokens.
                $db->delete(
                    'DELETE FROM %%REMEMBER_ME%%
                     WHERE user_id = :id',
                    [
                        ':id' => $id
                    ]
                );

                // Consume recovery codes.
                $db->delete(
                    'DELETE FROM %%LOSTPASSWORD%%
                     WHERE userID = :id',
                    [
                        ':id' => $id
                    ]
                );

                $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $id]);

                return ['ok' => true];
            }
        )['ok'];
    }
}