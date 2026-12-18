<?php

declare(strict_types=1);

require_once __DIR__ . '/AdminAccountGuard.class.php';

/** Account suspensions; callers of admin methods must have elevated Ban-Panel access. */
final class BanService
{
    public const PERMANENT = 253402300799;
    public const MAX_DURATION = 3650 * 86400;

    public static function validReason(mixed $reason): bool
    {
        return is_string($reason) && $reason === trim($reason)
            && preg_match('/\A[^\p{C}]{1,50}\z/u', $reason) === 1;
    }

    /** Parse explicit positive duration, or null for a permanent suspension. */
    public static function duration(array $post): int|null|false
    {
        $permanent = $post['ban_permanently'] ?? '0';
        if (!is_string($permanent) || !in_array($permanent, ['0','1'], true)) {
            return false;
        }
        $parts = [];
        foreach (['days'=>3650, 'hour'=>23, 'mins'=>59, 'secs'=>59] as $field => $max) {
            $value = $post[$field] ?? '0';
            if (!is_string($value) || !ctype_digit($value) || strlen($value) > 4 || (int)$value > $max) {
                return false;
            }
            $parts[$field] = (int)$value;
        }
        if ($permanent === '1') {
            return null;
        }
        $seconds = $parts['days'] * 86400 + $parts['hour'] * 3600 + $parts['mins'] * 60 + $parts['secs'];
        return $seconds > 0 && $seconds <= self::MAX_DURATION ? $seconds : false;
    }

    private static function revoke(Database $db, int $id): void
    {
        foreach ([
            'DELETE FROM %%SESSION%% WHERE userID=:id',
            'DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id',
            'DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id',
            'DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id',
        ] as $sql) {
            if (!$db->delete($sql, [':id'=>$id])) {
                throw new RuntimeException('Suspension authorization revocation failed.');
            }
        }
    }

    private static function clearLocked(Database $db, int $id, int $uni): void
    {
        if (!$db->update('UPDATE %%USERS%% SET bana=0,banaday=0 WHERE id=:id AND universe=:uni',
                [':id'=>$id, ':uni'=>$uni])
            || !$db->delete('DELETE FROM %%BANNED%% WHERE user_id=:id AND universe=:uni',
                [':id'=>$id, ':uni'=>$uni])) {
            throw new RuntimeException('Suspension removal failed.');
        }
        self::revoke($db, $id);
    }

    private static function audit(Database $db, int $actor, int $id, int $uni, array $target, int $until): void
    {
        // Keep only numeric state in the legacy Admin-Log; no credentials or user-entered markup.
        $data = serialize([
            ['bana'=>(int)$target['bana'], 'banaday'=>(int)$target['banaday']],
            ['bana'=>$until > 0 ? 1 : 0, 'banaday'=>$until],
        ]);
        if (!$db->insert('INSERT INTO %%LOG%% (mode,admin,target,time,data,universe)
            VALUES (1,:actor,:id,:now,:data,:uni)',
            [':actor'=>$actor, ':id'=>$id, ':now'=>time(), ':data'=>$data, ':uni'=>$uni])) {
            throw new RuntimeException('Suspension audit failed.');
        }
    }

    /** A duration is newly measured from now, never added to an earlier deadline. */
    public static function set(
        int $actor, int $id, int $uni, mixed $reason, ?int $seconds,
        #[SensitiveParameter] mixed $password, #[SensitiveParameter] string $sid
    ): string {
        if (!self::validReason($reason) || ($seconds !== null && ($seconds <= 0 || $seconds > self::MAX_DURATION))) {
            return 'invalid';
        }
        return Database::get()->transaction(static function (Database $db) use ($actor,$id,$uni,$reason,$seconds,$password,$sid): array {
            $target = AdminAccountGuard::target($db, $actor, $id, $uni, $password, $sid);
            if (!$target) {
                return ['status'=>'denied'];
            }
            $author = $db->selectSingle('SELECT username FROM %%USERS%% WHERE id=:id', [':id'=>$actor], 'username');
            if (!is_string($author)) {
                throw new RuntimeException('Administrator unavailable.');
            }
            $now = time();
            $until = $seconds === null ? self::PERMANENT : $now + $seconds;
            if (!$db->update('UPDATE %%USERS%% SET bana=1,banaday=:until WHERE id=:id AND universe=:uni',
                    [':until'=>$until, ':id'=>$id, ':uni'=>$uni])
                || !$db->insert('INSERT INTO %%BANNED%% (user_id,who,theme,time,longer,author,email,universe)
                    VALUES (:id,:name,:reason,:now,:until,:author,\'\',:uni)
                    ON DUPLICATE KEY UPDATE who=VALUES(who),theme=VALUES(theme),time=VALUES(time),
                    longer=VALUES(longer),author=VALUES(author),email=VALUES(email),universe=VALUES(universe)',
                    [':id'=>$id, ':name'=>$target['username'], ':reason'=>$reason, ':now'=>$now,
                     ':until'=>$until, ':author'=>$author, ':uni'=>$uni])) {
                throw new RuntimeException('Suspension update failed.');
            }
            self::revoke($db, $id);
            self::audit($db, $actor, $id, $uni, $target, $until);
            return ['status'=>'changed'];
        })['status'];
    }

    public static function remove(
        int $actor, int $id, int $uni,
        #[SensitiveParameter] mixed $password, #[SensitiveParameter] string $sid
    ): string {
        return Database::get()->transaction(static function (Database $db) use ($actor,$id,$uni,$password,$sid): array {
            $target = AdminAccountGuard::target($db, $actor, $id, $uni, $password, $sid);
            if (!$target) {
                return ['status'=>'denied'];
            }
            if ((int)$target['bana'] === 0) {
                return ['status'=>'unchanged'];
            }
            self::clearLocked($db, $id, $uni);
            self::audit($db, $actor, $id, $uni, $target, 0);
            return ['status'=>'removed'];
        })['status'];
    }

    /** Release only an already-expired suspension; lock and recheck the current deadline. */
    public static function expire(int $id, int $uni): bool
    {
        return Database::get()->transaction(static fn(Database $db): array =>
            ['expired'=>self::expireInTransaction($db, $id, $uni)])['expired'];
    }

    /** For recovery, which already owns a DB transaction. Never release an active ban. */
    public static function expireInTransaction(Database $db, int $id, int $uni): bool
    {
        if (!$db->getHandle()->inTransaction() || $id <= 0 || $uni <= 0) {
            return false;
        }
        $row = $db->selectSingle('SELECT bana,banaday FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE',
            [':id'=>$id, ':uni'=>$uni]);
        if (!$row || (int)$row['bana'] === 0 || (int)$row['banaday'] <= 0
            || (int)$row['banaday'] >= self::PERMANENT || (int)$row['banaday'] > time()) {
            return false;
        }
        self::clearLocked($db, $id, $uni);
        return true;
    }

    /** Bounded cleanup, with individual row-lock rechecks against concurrent moderation. */
    public static function expireDue(): void
    {
        $rows = Database::get()->select('SELECT id,universe FROM %%USERS%%
            WHERE bana<>0 AND banaday>0 AND banaday<=:now ORDER BY banaday,id LIMIT 500', [':now'=>time()]);
        foreach ($rows as $row) {
            self::expire((int)$row['id'], (int)$row['universe']);
        }
    }
}
