<?php
declare(strict_types=1);

require_once __DIR__ . '/PasswordService.class.php';

/** Account deletion requests and the final eligibility check for the cleaner. */
final class AccountDeletionService
{
    private static function ordinary(int $id, array $row): bool
    {
        return $id > 0 && $id !== ROOT_USER
            && (int) $row['authlevel'] === AUTH_USR
            && (int) $row['is_bot'] === 0
            && (int) $row['is_alien_npc'] === 0;
    }

    public static function canRequest(int $id, array $row): bool
    {
        return self::ordinary($id, $row) && (int) $row['bana'] === 0;
    }

    /**
     * Change only the deletion request, using the current credential and DB session.
     * An already-pending request keeps its original timestamp.
     */
    public static function setPending(
        int $id,
        int $uni,
        bool $request,
        #[SensitiveParameter] mixed $password,
        #[SensitiveParameter] string $sessionId
    ): string {
        if ($id <= 0 || $uni <= 0 || $sessionId === '') {
            return 'denied';
        }

        return Database::get()->transaction(
            static function (Database $db) use ($id, $uni, $request, $password, $sessionId): string {
                $row = $db->selectSingle(
                    'SELECT password, authlevel, is_bot, is_alien_npc, bana, db_deaktjava
                    FROM %%USERS%% WHERE id = :id AND universe = :uni FOR UPDATE',
                    [':id' => $id, ':uni' => $uni]
                );

                if (!$row || !self::canRequest($id, $row)) {
                    return 'denied';
                }

                $cutoff = time() - SESSION_LIFETIME;
                $session = $db->selectSingle(
                    'SELECT sessionID FROM %%SESSION%%
                    WHERE sessionID = :sid AND userID = :id
                    AND created > :created AND lastonline > :seen FOR UPDATE',
                    [':sid' => $sessionId, ':id' => $id, ':created' => $cutoff, ':seen' => $cutoff]
                );

                if (!$session || !PasswordService::verify($password, $row['password'])) {
                    return 'denied';
                }

                $pending = (int) $row['db_deaktjava'] !== 0;
                if ($pending === $request) {
                    return 'unchanged';
                }

                if (!$db->update(
                    'UPDATE %%USERS%% SET db_deaktjava = :stamp WHERE id = :id AND universe = :uni',
                    [':stamp' => $request ? time() : 0, ':id' => $id, ':uni' => $uni]
                ) || $db->rowCount() !== 1) {
                    throw new RuntimeException('Account deletion request update failed.');
                }

                // Revoke existing authorizations atomically, on actual state changes only.
                if (!$db->delete('DELETE FROM %%SESSION%% WHERE userID = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID = :id', [':id' => $id])
                    || !$db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id = :id', [':id' => $id])) {
                    throw new RuntimeException('Account deletion authorization revocation failed.');
                }

                return $request ? 'scheduled' : 'cancelled';
            }
        );
    }

    /**
     * Recheck an earlier cleaner candidate while holding its user row lock.
     * A cancelled manual request must not be deleted on the strength of stale data.
     * Preserve the separate inactivity policy, including its disabled state.
     */
    public static function deleteIfDue(int $id, int $manualBefore, ?int $inactiveBefore): bool
    {
        if ($id <= 0 || $id === ROOT_USER) {
            return false;
        }

        $result = Database::get()->transaction(
            static function (Database $db) use ($id, $manualBefore, $inactiveBefore): array {
                $row = $db->selectSingle(
                    'SELECT authlevel, is_bot, is_alien_npc, db_deaktjava, onlinetime
                    FROM %%USERS%% WHERE id = :id FOR UPDATE',
                    [':id' => $id]
                );

                if (!$row || !self::ordinary($id, $row)) {
                    return ['deleted' => false];
                }

                $stamp = (int) $row['db_deaktjava'];
                $manual = $stamp !== 0 && $stamp < $manualBefore;
                $inactive = $inactiveBefore !== null && (int) $row['onlinetime'] < $inactiveBefore;
                if (!$manual && !$inactive) {
                    return ['deleted' => false];
                }

                if (PlayerUtil::deletePlayer($id) !== true) {
                    throw new RuntimeException('Account deletion failed.');
                }

                return ['deleted' => true];
            }
        );

        return $result['deleted'];
    }
}
