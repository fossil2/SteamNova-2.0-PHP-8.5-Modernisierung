<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/security/BanService.class.php';
require 'includes/classes/security/EmailChangeService.class.php';
require 'includes/classes/security/RecoveryService.class.php';
require 'includes/classes/security/RememberService.class.php';

define('AUTH_USR', 0);
define('ROOT_USER', 1);
define('SESSION_LIFETIME', 7200);

$db = Database::get();
$pdo = $db->getHandle();
function ok(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . "\n";
}

ok($pdo->query('SELECT DATABASE()')->fetchColumn() === 'steamnova_test2c', 'Local test database selected');
ok((int)$db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 18, 'Database version >= 18');
ok((int)$db->selectSingle('SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION<>:v', [':v'=>trim(file_get_contents('install/VERSION'))], 'n') === 0, 'Game version updated');
ok((bool)Config::get(1)->game_disable, 'Local universe open');

ok(BanService::duration(['days'=>'1','hour'=>'2','mins'=>'3','secs'=>'4']) === 93784, 'Positive duration parsed');
ok(BanService::duration(['ban_permanently'=>'1']) === null, 'Permanent duration parsed');
ok(BanService::duration(['days'=>'0']) === false
    && BanService::duration(['days'=>'-1']) === false
    && BanService::duration(['hour'=>['1']]) === false
    && BanService::duration(['days'=>'99999999']) === false
    && BanService::duration(['ban_permanently'=>['1']]) === false
    && BanService::duration(['days'=>'3650','secs'=>'1']) === false, 'Zero, negative, malformed and excessive durations rejected');
ok(!BanService::validReason('') && !BanService::validReason(['reason']) && !BanService::validReason(str_repeat('x',51))
    && !BanService::validReason("Bad\nreason") && BanService::validReason('Local test reason'), 'Reason input validated');

$tag = bin2hex(random_bytes(6));
$adminPw = 'Local moderation password ' . $tag;
$playerPw = 'Local player password ' . $tag;
$adminHash = PasswordService::hashNew($adminPw);
$playerHash = PasswordService::hashNew($playerPw);
$ids = [];
$create = static function (string $suffix, int $level, string $hash, int $uni = 1, ?string $name = null) use ($db,$tag,&$ids): int {
    $name ??= 'Ban' . $suffix . $tag;
    $email = strtolower($suffix) . '-' . $tag . '@example.test';
    $db->insert('INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
        VALUES (:uni,:name,:email,:perma,:hash,:level,0,0,:now)',
        [':uni'=>$uni, ':name'=>$name, ':email'=>$email, ':perma'=>$email, ':hash'=>$hash, ':level'=>$level, ':now'=>time()]);
    $id = (int)$db->lastInsertId();
    if ($id <= ROOT_USER) {
        throw new RuntimeException('Invalid temporary identity');
    }
    $ids[$id] = ['name'=>$name,'email'=>$email];
    return $id;
};
$session = static function (int $id, ?int $when = null) use ($db): string {
    $sid = 'test2e3e-' . bin2hex(random_bytes(16));
    $when ??= time();
    $db->insert('INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid'=>$sid, ':id'=>$id, ':ip'=>'127.0.0.1', ':seen'=>$when, ':created'=>$when]);
    return $sid;
};
$authRevoked = static fn(int $id): bool =>
    !$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id'=>$id])
    && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id'=>$id])
    && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id'=>$id])
    && !$db->selectSingle('SELECT user_id FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id'=>$id]);

try {
    $admin = $create('Admin', 3, $adminHash);
    $target = $create('Target', AUTH_USR, $playerHash);
    $other = $create('Other', AUTH_USR, $playerHash, 2, $ids[$target]['name']);
    $adminSid = $session($admin);
    $targetSid = $session($target);
    $otherSid = $session($other);
    $expiredSid = $session($admin, time()-SESSION_LIFETIME-1);
    ok(count($ids) === 3, 'Temporary identities created, including same name in another universe');

    $set = static fn(mixed $pw, string $sid, ?int $seconds = 3600, int $uni = 1, mixed $reason = 'Test suspension'): string =>
        BanService::set($admin,$target,$uni,$reason,$seconds,$pw,$sid);

    ok($set('wrong',$adminSid) === 'denied', 'Wrong administrator password rejected');
    ok($set(['wrong'],$adminSid) === 'denied', 'Malformed administrator password rejected');
    ok($set($adminPw,$targetSid) === 'denied' && $set($adminPw,$expiredSid) === 'denied', 'Foreign and expired sessions rejected');
    ok($set($adminPw,$adminSid,3600,2) === 'denied', 'Wrong universe rejected');
    ok($set($adminPw,$adminSid,0) === 'invalid' && $set($adminPw,$adminSid,-1) === 'invalid'
        && $set($adminPw,$adminSid,3600,1,'') === 'invalid', 'Invalid service input rejected');
    ok(BanService::set($admin,ROOT_USER,1,'Test',3600,$adminPw,$adminSid) === 'denied'
        && BanService::set($admin,$admin,1,'Test',3600,$adminPw,$adminSid) === 'denied', 'Root and self protected');
    ok(BanService::set($target,$other,2,'Test',3600,$playerPw,$targetSid) === 'denied', 'Ordinary player denied');
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id',[':id'=>$target]);
    ok($set($adminPw,$adminSid) === 'denied', 'Equal rank protected');
    $db->update('UPDATE %%USERS%% SET authlevel=2 WHERE id=:id',[':id'=>$admin]);
    ok($set($adminPw,$adminSid) === 'denied', 'Higher rank protected');
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id',[':id'=>$admin]);
    $db->update('UPDATE %%USERS%% SET authlevel=0,is_bot=1 WHERE id=:id',[':id'=>$target]);
    ok($set($adminPw,$adminSid) === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id',[':id'=>$target]);
    ok($set($adminPw,$adminSid) === 'denied', 'Alien NPC protected');
    $vacation = time()+86400;
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0,urlaubs_modus=1,urlaubs_until=:until WHERE id=:id',
        [':id'=>$target, ':until'=>$vacation]);
    $db->update('UPDATE %%USERS%% SET bana=1 WHERE id=:id',[':id'=>$admin]);
    ok($set($adminPw,$adminSid) === 'denied', 'Banned administrator denied');
    $db->update('UPDATE %%USERS%% SET bana=0 WHERE id=:id',[':id'=>$admin]);
    ok(!$db->selectSingle('SELECT id FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target]),'Rejected actions create no ban record');

    $pending = EmailChangeService::request($target,1,'pending-'.$tag.'@example.test',$playerPw,$targetSid);
    $remember = RememberService::issue($target,1,$playerHash);
    $recovery = RecoveryService::issue(1,$ids[$target]['name'],$ids[$target]['email']);
    ok($pending['status'] === 'pending' && $remember !== null && $recovery !== null, 'Existing target authorizations created');

    $before = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id',[':id'=>$target]);
    $otherBefore = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id',[':id'=>$other]);
    $start = time();
    ok($set($adminPw,$adminSid) === 'changed', 'Valid suspension created');
    $row = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id',[':id'=>$target]);
    $ban = $db->selectSingle('SELECT * FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target]);
    ok((int)$row['bana'] === 1 && (int)$row['banaday'] >= $start+3600
        && (int)$row['banaday'] <= time()+3600 && (int)$ban['longer'] === (int)$row['banaday']
        && (int)$ban['universe'] === 1 && $ban['who'] === $ids[$target]['name']
        && $ban['theme'] === 'Test suspension' && $ban['email'] === '', 'Player-ID ban and deadline match; no private admin email copied');
    unset($before['bana'],$before['banaday'],$row['bana'],$row['banaday']);
    ok($before === $row && (int)$row['urlaubs_modus'] === 1 && (int)$row['urlaubs_until'] === $vacation, 'Vacation and all other player settings unchanged');
    ok($authRevoked($target), 'All existing target authorizations revoked');
    ok($otherBefore === $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id',[':id'=>$other])
        && (bool)$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid',[':sid'=>$otherSid])
        && (bool)$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid',[':sid'=>$adminSid]),
        'Same-name player in another universe and administrator unaffected');
    ok(RememberService::issue($target,1,$playerHash) === null
        && RecoveryService::issue(1,$ids[$target]['name'],$ids[$target]['email']) === null, 'Banned account cannot receive remember or recovery authorization');
    ok(!BanService::expire($target,1), 'Active suspension not released early');

    ok($set($adminPw,$adminSid,60) === 'changed', 'Suspension deadline can be replaced');
    $second = $db->selectSingle('SELECT id,longer FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target]);
    ok((int)$second['id'] === (int)$ban['id'] && (int)$second['longer'] <= time()+60
        && (int)$second['longer'] >= time()+55, 'Same ban record updated; duration is not added');
    ok($set($adminPw,$adminSid,null) === 'changed', 'Permanent suspension accepted');
    ok((int)$db->selectSingle('SELECT banaday FROM %%USERS%% WHERE id=:id',[':id'=>$target],'banaday') === BanService::PERMANENT
        && !BanService::expire($target,1), 'Permanent suspension does not expire');

    ok(BanService::remove($admin,$target,1,'wrong',$adminSid) === 'denied'
        && BanService::remove($admin,$target,2,$adminPw,$adminSid) === 'denied'
        && BanService::remove($target,$other,2,$playerPw,$targetSid) === 'denied', 'Unauthorized removal denied');
    ok(BanService::remove($admin,$target,1,$adminPw,$adminSid) === 'removed', 'Authorized removal completed');
    ok((int)$db->selectSingle('SELECT bana FROM %%USERS%% WHERE id=:id',[':id'=>$target],'bana') === 0
        && (int)$db->selectSingle('SELECT banaday FROM %%USERS%% WHERE id=:id',[':id'=>$target],'banaday') === 0
        && !$db->selectSingle('SELECT id FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target])
        && $authRevoked($target), 'Both flags cleared, ban removed, old sessions still revoked');

    ok($set($adminPw,$adminSid,3600) === 'changed', 'New suspension created');
    // Simulate time passing only on the temporary test identity.
    $past = time()-1;
    $db->update('UPDATE %%USERS%% SET banaday=:past WHERE id=:id',[':past'=>$past,':id'=>$target]);
    $db->update('UPDATE %%BANNED%% SET longer=:past WHERE user_id=:id',[':past'=>$past,':id'=>$target]);
    ok(!BanService::expire($target,2) && BanService::expire($target,1), 'Expired suspension released only in correct universe');
    ok(!$db->selectSingle('SELECT id FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target])
        && $authRevoked($target)
        && (int)$db->selectSingle('SELECT urlaubs_until FROM %%USERS%% WHERE id=:id',[':id'=>$target],'urlaubs_until') === $vacation,
        'Automatic release removes record without restoring authorizations or changing vacation');
    ok((int)$db->selectSingle('SELECT COUNT(*) AS n FROM %%LOG%% WHERE admin=:admin AND target=:target AND mode=1',
        [':admin'=>$admin,':target'=>$target],'n') === 5, 'All five administrative changes audited atomically');

    ok($set($adminPw,$adminSid,3600) === 'changed', 'New suspension for recovery expiry test');
    $db->update('UPDATE %%USERS%% SET banaday=:past WHERE id=:id',[':past'=>$past,':id'=>$target]);
    $db->update('UPDATE %%BANNED%% SET longer=:past WHERE user_id=:id',[':past'=>$past,':id'=>$target]);
    ok(RecoveryService::issue(1,$ids[$target]['name'],$ids[$target]['email']) !== null
        && (int)$db->selectSingle('SELECT bana FROM %%USERS%% WHERE id=:id',[':id'=>$target],'bana') === 0
        && !$db->selectSingle('SELECT id FROM %%BANNED%% WHERE user_id=:id',[':id'=>$target]),
        'Password recovery releases an expired suspension before issuing a new code');
} finally {
    foreach ($ids as $id=>$identity) {
        if (!$db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND email=:email',[':id'=>$id,':email'=>$identity['email']])) {
            continue;
        }
        $db->delete('DELETE FROM %%BANNED%% WHERE user_id=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%LOG%% WHERE admin=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND email=:email',[':id'=>$id,':email'=>$identity['email']]);
    }
}
echo "TEST 2E3E BAN DATABASE PASSED\n";
