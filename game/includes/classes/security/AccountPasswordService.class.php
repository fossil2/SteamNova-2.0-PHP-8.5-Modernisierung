<?php
declare(strict_types=1);
require_once __DIR__ . '/PasswordService.class.php';

final class AccountPasswordService
{
    /** Replace credential and revoke all authorizations in one transaction. */
    public static function replace(int $id,int $uni,#[SensitiveParameter] string $password,#[SensitiveParameter] ?string $expectedHash = null): void
    {
        $hash=PasswordService::hashNew($password);
        Database::get()->transaction(static function(Database $db) use ($id,$uni,$hash,$expectedHash): void {
            $row=$db->selectSingle('SELECT password,is_bot,is_alien_npc FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE',[':id'=>$id,':uni'=>$uni]);
            if (!$row || (int)$row['is_bot'] !== 0 || (int)$row['is_alien_npc'] !== 0 || ($expectedHash !== null && !hash_equals($expectedHash,$row['password']))) { throw new RuntimeException('Account unavailable or credential changed.'); }
            $db->update('UPDATE %%USERS%% SET password=:hash WHERE id=:id AND universe=:uni',[':hash'=>$hash,':id'=>$id,':uni'=>$uni]);
            $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id',[':id'=>$id]);
            $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id',[':id'=>$id]);
            $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id',[':id'=>$id]);
            $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id',[':id'=>$id]);
        });
    }
}
