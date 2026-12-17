<?php
declare(strict_types=1);
require_once __DIR__ . '/TokenService.class.php';
require_once __DIR__ . '/PasswordService.class.php';

final class RegistrationService
{
    public const TTL = 86400;

    public static function validEmail(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 64 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function lockUniverse(Database $db, int $uni): void
    {
        if (!$db->selectSingle('SELECT uni FROM %%CONFIG%% WHERE uni = :uni FOR UPDATE', [':uni'=>$uni])) {
            throw new RuntimeException('Universe missing.');
        }
        $db->delete('DELETE FROM %%USERS_VALID%% WHERE universe = :uni AND date <= :cutoff', [':uni'=>$uni, ':cutoff'=>time()-self::TTL]);
    }

    private static function available(Database $db, int $uni, string $name, string $email): bool
    {
        return !$db->selectSingle('SELECT id FROM %%USERS%% WHERE universe=:uni AND (username=:name OR email=:email OR email_2=:perma) LIMIT 1', [':uni'=>$uni,':name'=>$name,':email'=>$email,':perma'=>$email])
            && !$db->selectSingle('SELECT validationID FROM %%USERS_VALID%% WHERE universe=:uni AND (userName=:name OR email=:email) LIMIT 1', [':uni'=>$uni,':name'=>$name,':email'=>$email]);
    }

    private static function create(array $data): array
    {
        global $LNG;
        $db = Database::get();
        $uni = (int)$data['universe'];
        [$uid,$pid] = PlayerUtil::createPlayer($uni,$data['userName'],$data['password'],$data['email'],$data['language']);
        if ((int)$data['referralID'] > 0) {
            $ref = $db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND universe=:uni AND is_bot=0 AND is_alien_npc=0', [':id'=>(int)$data['referralID'], ':uni'=>$uni]);
            if ($ref) {
                $db->update('UPDATE %%USERS%% SET ref_id=:ref,ref_bonus=1 WHERE id=:id', [':ref'=>(int)$data['referralID'], ':id'=>$uid]);
            }
        }
        $config=Config::get($uni);
        PlayerUtil::sendMessage($uid,1,$LNG['registerWelcomePMSenderName'],1,$LNG['registerWelcomePMSubject'],sprintf($LNG['registerWelcomePMText'],$config->game_name,$uni),TIMESTAMP,null,1,$uni);
        return [(int)$uid,(int)$pid];
    }

    public static function register(int $uni, string $name, string $email, #[SensitiveParameter] string $password, string $lang, int $ref, bool $verify): array
    {
        $hash = PasswordService::hashNew($password);
        $code = $verify ? TokenService::generate() : null;
        return Database::get()->transaction(static function(Database $db) use ($uni,$name,$email,$hash,$lang,$ref,$code): array {
            self::lockUniverse($db,$uni);
            if (!self::available($db,$uni,$name,$email)) { return ['duplicate'=>true]; }
            $data=['universe'=>$uni,'userName'=>$name,'email'=>$email,'password'=>$hash,'language'=>$lang,'referralID'=>$ref];
            if ($code === null) { return ['account'=>self::create($data)]; }
            $db->insert('INSERT INTO %%USERS_VALID%% (userName,validationKey,password,email,date,ip,language,universe,referralID) VALUES (:name,:digest,:hash,:email,:date,:ip,:lang,:uni,:ref)', [':name'=>$name,':digest'=>TokenService::digest($code),':hash'=>$hash,':email'=>$email,':date'=>time(),':ip'=>Session::getClientIp(),':lang'=>$lang,':uni'=>$uni,':ref'=>$ref]);
            return ['code'=>$code,'id'=>(int)$db->lastInsertId()];
        });
    }

    public static function cancel(int $uni,int $id,#[SensitiveParameter] string $code): void
    {
        Database::get()->delete('DELETE FROM %%USERS_VALID%% WHERE universe=:uni AND validationID=:id AND validationKey=:digest', [':uni'=>$uni,':id'=>$id,':digest'=>TokenService::digest($code)]);
    }

    public static function activate(int $uni, #[SensitiveParameter] mixed $code): bool
    {
        if (!TokenService::isValid($code)) { return false; }
        return Database::get()->transaction(static function(Database $db) use ($uni,$code): array {
            self::lockUniverse($db,$uni);
            $data=$db->selectSingle('SELECT * FROM %%USERS_VALID%% WHERE universe=:uni AND validationKey=:digest AND date>:cutoff FOR UPDATE', [':uni'=>$uni,':digest'=>TokenService::digest($code),':cutoff'=>time()-self::TTL]);
            // transaction() treats false as a failure; return a result container instead.
            if (!$data || !TokenService::verify($code,$data['validationKey'])) { return ['ok'=>false]; }
            if ($db->selectSingle('SELECT id FROM %%USERS%% WHERE universe=:uni AND (username=:name OR email=:email OR email_2=:perma) LIMIT 1', [':uni'=>$uni,':name'=>$data['userName'],':email'=>$data['email'],':perma'=>$data['email']])) { return ['ok'=>false]; }
            self::create($data);
            $db->delete('DELETE FROM %%USERS_VALID%% WHERE validationID=:id AND validationKey=:digest', [':id'=>$data['validationID'],':digest'=>$data['validationKey']]);
            return ['ok'=>true];
        })['ok'];
    }
}
