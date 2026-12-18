<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/security/AccountPasswordService.class.php';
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
ok((int) $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 17, 'Database version >= 17');
ok((bool) Config::get(1)->game_disable, 'Local universe open');

$tag = bin2hex(random_bytes(6));
$name = 'PassCheck' . $tag;
$address = 'pass-' . $tag . '@example.test';
$old = 'Local password change ' . $tag;
$new = ' New exact password ' . $tag . ' ';
$hash = PasswordService::hashNew($old);
$uid = 0;
$session = static function (int $id, int $when) use ($db): string {
    $sid = 'test2e3b-' . bin2hex(random_bytes(16));
    $db->insert(
        'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid' => $sid, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => $when, ':created' => $when]
    );
    return $sid;
};

try {
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
         VALUES (1,:name,:email,:perma,:hash,0,0,0,:now)',
        [':name' => $name, ':email' => $address, ':perma' => $address, ':hash' => $hash, ':now' => time()]
    );
    $uid = (int) $db->lastInsertId();
    ok($uid > ROOT_USER, 'Temporary player created');
    $sid = $session($uid, time());
    $expired = $session($uid, time() - SESSION_LIFETIME - 1);

    $change = static fn(mixed $current, mixed $next, string $s, int $uni = 1): string =>
        AccountPasswordService::changeCurrent($uid, $uni, $current, $next, $s);

    ok($change('wrong password', $new, $sid) === 'denied', 'Wrong current password rejected');
    ok($change($old, 'short', $sid) === 'invalid' && $change($old, ['invalid'], $sid) === 'invalid', 'Invalid new password rejected');
    ok($change(['wrong'], $new, $sid) === 'denied', 'Array current password rejected');
    ok($change($old, $new, 'invalid-session') === 'denied', 'Invalid session rejected');
    ok($change($old, $new, $expired) === 'denied', 'Expired session rejected');
    ok($change($old, $new, $sid, 2) === 'denied', 'Wrong universe rejected');

    $db->update('UPDATE %%USERS%% SET is_bot=1 WHERE id=:id', [':id' => $uid]);
    ok($change($old, $new, $sid) === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $uid]);
    ok($change($old, $new, $sid) === 'denied', 'Alien NPC protected');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0,bana=1 WHERE id=:id', [':id' => $uid]);
    ok($change($old, $new, $sid) === 'denied', 'Banned account rejected');
    $db->update('UPDATE %%USERS%% SET bana=0,urlaubs_modus=1 WHERE id=:id', [':id' => $uid]);
    ok($change($old, $new, $sid) === 'denied', 'Ordinary password change blocked during vacation as before');
    $db->update('UPDATE %%USERS%% SET urlaubs_modus=0 WHERE id=:id', [':id' => $uid]);
    ok($db->selectSingle('SELECT password FROM %%USERS%% WHERE id=:id', [':id' => $uid], 'password') === $hash, 'Rejected attempts leave credential unchanged');

    $pending = EmailChangeService::request($uid, 1, 'pending-' . $tag . '@example.test', $old, $sid);
    $remember = RememberService::issue($uid, 1, $hash);
    $recovery = RecoveryService::issue(1, $name, $address);
    ok($pending['status'] === 'pending' && $remember !== null && $recovery !== null, 'Existing authorizations created');

    $session($uid, time());
    ok($change($old, $new, $sid) === 'changed', 'Valid fresh password change completed');
    $row = $db->selectSingle('SELECT username,email,email_2,password,urlaubs_modus FROM %%USERS%% WHERE id=:id', [':id' => $uid]);
    ok(PasswordService::verify($new, $row['password']) && !PasswordService::verify($old, $row['password'])
        && !PasswordService::verify(trim($new), $row['password']), 'New Argon2id password verifies exactly; old and trimmed fail');
    ok($row['username'] === $name && $row['email'] === $address && $row['email_2'] === $address
        && (int) $row['urlaubs_modus'] === 0, 'Account settings unchanged');
    ok(!$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $uid])
        && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $uid])
        && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $uid])
        && !$db->selectSingle('SELECT user_id FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $uid]),
        'All previous sessions, remember tokens, recovery and email codes revoked');
    ok($change($new, $old, $sid) === 'denied', 'Revoked session cannot change password again');
    $sid = $session($uid, time());
    ok($change($old, $new, $sid) === 'denied', 'Old password no longer authorizes change');
} finally {
    if ($uid > ROOT_USER && $db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $address])) {
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $address]);
    }
}
echo "TEST 2E3B PASSWORD DATABASE PASSED\n";
