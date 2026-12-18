<?php

declare(strict_types=1);

require_once __DIR__ . '/PasswordService.class.php';
require_once __DIR__ . '/AdminAccountGuard.class.php';

final class AccountPasswordService
{
    /** Only while holding the account row lock. Revoke every authorization atomically. */
    private static function replaceLocked(
        Database $db,
        int $id,
        int $uni,
        #[SensitiveParameter] string $hash
    ): void {
        if (!$db->update(
            'UPDATE %%USERS%% SET password=:hash WHERE id=:id AND universe=:uni',
            [':hash' => $hash, ':id' => $id, ':uni' => $uni]
        ) || $db->rowCount() !== 1) {
            throw new RuntimeException('Password update failed.');
        }

        if (!$db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $id])
            || !$db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id])
            || !$db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id])
            || !$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $id])) {
            throw new RuntimeException('Password authorization revocation failed.');
        }
    }

    /** Existing privileged/reset callers retain the expected-hash guard. */
    public static function replace(
        int $id,
        int $uni,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $expectedHash = null
    ): void {
        $hash = PasswordService::hashNew($password);
        Database::get()->transaction(static function (Database $db) use ($id, $uni, $hash, $expectedHash): void {
            $row = $db->selectSingle(
                'SELECT password,is_bot,is_alien_npc FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE',
                [':id' => $id, ':uni' => $uni]
            );
            if (!$row || (int) $row['is_bot'] !== 0 || (int) $row['is_alien_npc'] !== 0
                || ($expectedHash !== null && !hash_equals($expectedHash, $row['password']))) {
                throw new RuntimeException('Account unavailable or credential changed.');
            }
            self::replaceLocked($db, $id, $uni, $hash);
        });
    }

    /** A player's password change requires fresh credentials and a live DB session. */
    public static function changeCurrent(
        int $id,
        int $uni,
        #[SensitiveParameter] mixed $current,
        #[SensitiveParameter] mixed $new,
        #[SensitiveParameter] string $sid
    ): string {
        if ($id <= 0 || $uni <= 0 || $sid === '') {
            return 'denied';
        }
        if (PasswordService::validateNew($new) !== null) {
            return 'invalid';
        }

        return Database::get()->transaction(static function (Database $db) use ($id, $uni, $current, $new, $sid): array {
            $row = $db->selectSingle(
                'SELECT password,is_bot,is_alien_npc,bana,urlaubs_modus
                 FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE',
                [':id' => $id, ':uni' => $uni]
            );
            if (!$row || (int) $row['is_bot'] !== 0 || (int) $row['is_alien_npc'] !== 0
                || (int) $row['bana'] !== 0 || (int) $row['urlaubs_modus'] !== 0) {
                return ['status' => 'denied'];
            }
            $cutoff = time() - SESSION_LIFETIME;
            if (!$db->selectSingle(
                'SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid AND userID=:id
                 AND created>:created AND lastonline>:seen FOR UPDATE',
                [':sid' => $sid, ':id' => $id, ':created' => $cutoff, ':seen' => $cutoff]
            ) || !PasswordService::verify($current, $row['password'])) {
                return ['status' => 'denied'];
            }

            self::replaceLocked($db, $id, $uni, PasswordService::hashNew($new));
            return ['status' => 'changed'];
        })['status'];
    }

    /** Administrative support reset; only the target's credential and authorizations change. */
    public static function adminReplace(
        int $actorId,
        int $targetId,
        int $uni,
        #[SensitiveParameter] mixed $adminPassword,
        #[SensitiveParameter] mixed $new,
        #[SensitiveParameter] string $sid
    ): string {
        if (PasswordService::validateNew($new) !== null) {
            return 'invalid';
        }
        return Database::get()->transaction(
            static function (Database $db) use ($actorId, $targetId, $uni, $adminPassword, $new, $sid): array {
                if (!AdminAccountGuard::target($db, $actorId, $targetId, $uni, $adminPassword, $sid)) {
                    return ['status' => 'denied'];
                }

                self::replaceLocked($db, $targetId, $uni, PasswordService::hashNew($new));
                return ['status' => 'changed'];
            }
        )['status'];
    }
}
