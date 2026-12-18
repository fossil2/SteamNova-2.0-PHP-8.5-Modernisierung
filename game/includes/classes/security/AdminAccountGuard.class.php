<?php

declare(strict_types=1);

require_once __DIR__ . '/PasswordService.class.php';

/** Fresh authorization for sensitive account-support operations inside a transaction. */
final class AdminAccountGuard
{
    /** Return the locked target row only after verifying the actor's current credentials. */
    public static function target(
        Database $db,
        int $actorId,
        int $targetId,
        int $uni,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sid
    ): array|false {
        if ($actorId <= 0 || $targetId <= 0 || $uni <= 0 || $sid === ''
            || $actorId === $targetId || $targetId === ROOT_USER) {
            return false;
        }

        // Lock both account rows in a consistent primary-key order.
        $rows = $db->select(
            'SELECT id,universe,username,authlevel,is_bot,is_alien_npc,bana,banaday,password FROM %%USERS%%
             WHERE id IN (:actor,:target) ORDER BY id FOR UPDATE',
            [':actor' => $actorId, ':target' => $targetId]
        );
        $accounts = [];
        foreach ($rows as $row) {
            $accounts[(int) $row['id']] = $row;
        }
        $actor = $accounts[$actorId] ?? null;
        $target = $accounts[$targetId] ?? null;
        if (!$actor || !$target || (int) $target['universe'] !== $uni
            || (int) $actor['authlevel'] <= AUTH_USR
            || (int) $actor['is_bot'] !== 0 || (int) $actor['is_alien_npc'] !== 0 || (int) $actor['bana'] !== 0
            || (int) $target['is_bot'] !== 0 || (int) $target['is_alien_npc'] !== 0
            || ($actorId !== ROOT_USER && (int) $actor['authlevel'] <= (int) $target['authlevel'])) {
            return false;
        }

        $cutoff = time() - SESSION_LIFETIME;
        if (!$db->selectSingle(
            'SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid AND userID=:id
             AND created>:created AND lastonline>:seen FOR UPDATE',
            [':sid' => $sid, ':id' => $actorId, ':created' => $cutoff, ':seen' => $cutoff]
        ) || !PasswordService::verify($password, $actor['password'])) {
            return false;
        }

        return $target;
    }
}
