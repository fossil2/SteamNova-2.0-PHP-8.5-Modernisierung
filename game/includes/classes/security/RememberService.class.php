<?php
declare(strict_types=1);
require_once __DIR__ . '/TokenService.class.php';

/** Persistent player authorization. No raw bearer tokens in the database. */
final class RememberService
{
    public const COOKIE = 'SteamNovaRemember';
    public const TTL = 2592000; // 30 days, absolute, not extended by rotation.

    public static function enabled(): bool
    {
        // Explicit opt-in for the private Docker HTTP test only. Never set in production.
        return HTTPS || (defined('STEAMNOVA_LOCAL_REMEMBER_HTTP') && STEAMNOVA_LOCAL_REMEMBER_HTTP === true
            && self::privateIpv4($_SERVER['SERVER_ADDR'] ?? '') && self::privateIpv4($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    private static function privateIpv4(mixed $ip): bool
    {
        return is_string($ip) && filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false
            && preg_match('/\A(?:127\.|10\.|192\.168\.|172\.(?:1[6-9]|2[0-9]|3[01])\.)/',$ip)===1;
    }

    private static function parse(#[SensitiveParameter] mixed $cookie): ?array
    {
        return is_string($cookie) && preg_match('/\A([0-9a-f]{32})\.([0-9a-f]{64})\z/D',$cookie,$m)===1 ? [$m[1],$m[2]] : null;
    }

    private static function eligible(?array $row, int $uni): bool
    {
        return $row !== null && (int)$row['authlevel'] === AUTH_USR && (int)$row['is_bot'] === 0
            && (int)$row['is_alien_npc'] === 0 && (int)$row['bana'] === 0
            && password_get_info($row['password'])['algoName'] === 'argon2id'
            && (bool)Config::get($uni)->game_disable;
    }

    public static function issue(int $id,int $uni,#[SensitiveParameter] string $expectedHash): ?array
    {
        return Database::get()->transaction(static function(Database $db) use ($id,$uni,$expectedHash): ?array {
            $row=$db->selectSingle('SELECT password,authlevel,is_bot,is_alien_npc,bana FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE', [':id'=>$id,':uni'=>$uni]);
            if (!self::eligible($row ?: null,$uni) || !hash_equals($expectedHash,$row['password'])) { return null; }
            $selector=bin2hex(random_bytes(16)); $token=TokenService::generate(); $expires=time()+self::TTL;
            $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id AND expires_at<=:now', [':id'=>$id,':now'=>time()]);
            if (!$db->insert('INSERT INTO %%REMEMBER_ME%% (selector,token_digest,user_id,universe,expires_at) VALUES (:selector,:digest,:id,:uni,:expires)', [':selector'=>$selector,':digest'=>TokenService::digest($token),':id'=>$id,':uni'=>$uni,':expires'=>$expires])) { throw new RuntimeException('Remember write failed.'); }
            return ['token'=>$selector.'.'.$token,'expires'=>$expires];
        });
    }

    /** Consume a valid token once and atomically replace it; old tokens cannot be reused. */
    public static function rotate(#[SensitiveParameter] mixed $token): ?array
    {
        if (($parts=self::parse($token))===null) { return null; }
        [$selector,$validator]=$parts; $digest=TokenService::digest($validator); $db=Database::get();
        $candidate=$db->selectSingle('SELECT user_id,universe FROM %%REMEMBER_ME%% WHERE selector=:selector AND expires_at>:now', [':selector'=>$selector,':now'=>time()]);
        if (!$candidate) { return null; }
        $id=(int)$candidate['user_id']; $uni=(int)$candidate['universe'];
        if (!Universe::exists($uni)) { return null; }
        return $db->transaction(static function(Database $db) use ($id,$uni,$selector,$digest): ?array {
            $row=$db->selectSingle('SELECT password,id_planet,authlevel,is_bot,is_alien_npc,bana FROM %%USERS%% WHERE id=:id AND universe=:uni FOR UPDATE', [':id'=>$id,':uni'=>$uni]);
            $old=$db->selectSingle('SELECT token_digest,expires_at FROM %%REMEMBER_ME%% WHERE selector=:selector AND user_id=:id AND universe=:uni FOR UPDATE', [':selector'=>$selector,':id'=>$id,':uni'=>$uni]);
            if (!$old) { return null; }
            // Replaying an old validator revokes the whole browser authorization.
            if ((int)$old['expires_at']<=time() || !self::eligible($row ?: null,$uni) || !hash_equals($old['token_digest'],$digest)) {
                $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE selector=:selector', [':selector'=>$selector]);
                return null;
            }
            $next=TokenService::generate();
            $db->update('UPDATE %%REMEMBER_ME%% SET token_digest=:next WHERE selector=:selector', [':next'=>TokenService::digest($next),':selector'=>$selector]);
            if ($db->rowCount()!==1) { throw new RuntimeException('Remember rotation failed.'); }
            return ['id'=>$id,'uni'=>$uni,'planet'=>(int)$row['id_planet'],'hash'=>$row['password'],'token'=>$selector.'.'.$next,'expires'=>(int)$old['expires_at']];
        });
    }

    private static function cookie(#[SensitiveParameter] string $value,int $expires): void
    {
        if (!setcookie(self::COOKIE,$value,['expires'=>$expires,'path'=>rtrim(HTTP_ROOT,'/').'/','secure'=>HTTPS,'httponly'=>true,'samesite'=>'Lax'])) { throw new RuntimeException('Cannot write remember cookie.'); }
    }

    public static function setCookie(#[SensitiveParameter] array $authorization): void
    {
        if (!self::enabled()) { throw new LogicException('Remember requires HTTPS.'); }
        self::cookie($authorization['token'],$authorization['expires']);
    }

    public static function revoke(#[SensitiveParameter] mixed $token): void
    {
        if (($parts=self::parse($token))!==null) { Database::get()->delete('DELETE FROM %%REMEMBER_ME%% WHERE selector=:selector', [':selector'=>$parts[0]]); }
    }

    public static function forgetBrowser(): void
    {
        try { self::revoke($_COOKIE[self::COOKIE] ?? null); }
        finally { self::cookie('',time()-3600); unset($_COOKIE[self::COOKIE]); }
    }
}
