<?php

declare(strict_types=1);

require_once __DIR__ . '/PasswordService.class.php';
require_once dirname(__DIR__) . '/PlayerUtil.class.php';

/** One serialized identity-change path for both players and administrators. */
final class NameChangeService
{
    private static function validName(mixed $name): bool
    {
        return is_string($name)
            && strlen($name) <= 128
            && $name === trim($name)
            && PlayerUtil::isNameValid($name);
    }

    private static function activeSession(Database $db, int $id, #[SensitiveParameter] string $sid): bool
    {
        if ($sid === '') {
            return false;
        }
        $cutoff = time() - SESSION_LIFETIME;
        return (bool) $db->selectSingle(
            'SELECT sessionID FROM %%SESSION%%
             WHERE sessionID = :sid AND userID = :id
               AND created > :created AND lastonline > :seen FOR UPDATE',
            [':sid' => $sid, ':id' => $id, ':created' => $cutoff, ':seen' => $cutoff]
        );
    }

    /** Caller holds the universe lock, shared with registration and activation. */
    private static function available(Database $db, int $id, int $uni, string $name): bool
    {
        return !$db->selectSingle(
            'SELECT id FROM %%USERS%% WHERE universe = :uni AND id <> :id AND username = :name LIMIT 1',
            [':uni' => $uni, ':id' => $id, ':name' => $name]
        ) && !$db->selectSingle(
            'SELECT validationID FROM %%USERS_VALID%%
             WHERE universe = :uni AND userName = :name AND date > :cutoff LIMIT 1',
            [':uni' => $uni, ':name' => $name, ':cutoff' => time() - 86400]
        );
    }

    /**
     * Password and session belong to actor, not target. The admin path is
     * only exposed from the authenticated, permission-checked admin controller.
     * Player changes retain the configured cooldown; support changes reset it.
     */
    public static function change(
        int $actorId,
        int $targetId,
        int $uni,
        mixed $name,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sid,
        bool $admin = false
    ): array {
        if ($actorId <= 0 || $targetId <= 0 || $uni <= 0
            || (!$admin && $actorId !== $targetId)
            || ($admin && ($actorId === $targetId || $targetId === ROOT_USER))) {
            return ['status' => 'denied'];
        }
        if (!self::validName($name)) {
            return ['status' => 'invalid'];
        }

        return Database::get()->transaction(
            static function (Database $db) use ($actorId, $targetId, $uni, $name, $password, $sid, $admin): array {
                if (!$db->selectSingle('SELECT uni FROM %%CONFIG%% WHERE uni = :uni FOR UPDATE', [':uni' => $uni])) {
                    return ['status' => 'denied'];
                }

                $target = $db->selectSingle(
                    'SELECT username, password, authlevel, is_bot, is_alien_npc, bana, uctime, urlaubs_modus
                     FROM %%USERS%% WHERE id = :id AND universe = :uni FOR UPDATE',
                    [':id' => $targetId, ':uni' => $uni]
                );

                if (!$target || (int) $target['is_bot'] !== 0 || (int) $target['is_alien_npc'] !== 0) {
                    return ['status' => 'denied'];
                }

                $actor = $admin
                    ? $db->selectSingle(
                        'SELECT password, authlevel, is_bot, is_alien_npc, bana
                         FROM %%USERS%% WHERE id = :id FOR UPDATE',
                        [':id' => $actorId]
                    )
                    : $target;

                if (!$actor || (int) $actor['is_bot'] !== 0 || (int) $actor['is_alien_npc'] !== 0
                    || (int) $actor['bana'] !== 0
                    || ($admin && ((int) $actor['authlevel'] <= AUTH_USR
                        || ($actorId !== ROOT_USER && (int) $actor['authlevel'] <= (int) $target['authlevel'])))
                    || (!$admin && (int) $target['urlaubs_modus'] !== 0)
                    || !self::activeSession($db, $actorId, $sid)
                    || !PasswordService::verify($password, $actor['password'])) {
                    return ['status' => 'denied'];
                }

                if ($target['username'] === $name) {
                    return ['status' => 'unchanged'];
                }

                $now = time();
                if (!$admin && (int) $target['uctime'] + USERNAME_CHANGETIME > $now) {
                    return ['status' => 'cooldown'];
                }

                if (!self::available($db, $targetId, $uni, $name)) {
                    return ['status' => 'unavailable'];
                }

                if (!$db->update(
                    'UPDATE %%USERS%% SET username = :name, uctime = :changed WHERE id = :id AND universe = :uni',
                    [':name' => $name, ':changed' => $now, ':id' => $targetId, ':uni' => $uni]
                ) || $db->rowCount() !== 1) {
                    throw new RuntimeException('Name update failed.');
                }
                if (!$db->update('UPDATE %%BANNED%% SET who=:name WHERE user_id=:id AND universe=:uni',
                    [':name'=>$name, ':id'=>$targetId, ':uni'=>$uni])) {
                    throw new RuntimeException('Suspension name snapshot update failed.');
                }
                if (!$db->delete('DELETE FROM %%SESSION%% WHERE userID = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID = :id', [':id' => $targetId])
                    || !$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $targetId])) {
                    throw new RuntimeException('Name change authorization revocation failed.');
                }

                return ['status' => 'changed', 'old_name' => $target['username'], 'new_name' => $name];
            }
        );
    }
}
