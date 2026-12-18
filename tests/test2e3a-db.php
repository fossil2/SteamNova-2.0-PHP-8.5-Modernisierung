<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/security/NameChangeService.class.php';
require 'includes/classes/security/EmailChangeService.class.php';
require 'includes/classes/security/RecoveryService.class.php';
require 'includes/classes/security/RememberService.class.php';

define('AUTH_USR', 0);
define('ROOT_USER', 1);
define('UTF8_SUPPORT', true);
define('SESSION_LIFETIME', 7200);
define('USERNAME_CHANGETIME', 604800);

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
$pw = 'Local name change password ' . $tag;
$hash = PasswordService::hashNew($pw);
$ids = [];
$registrationId = 0;
$create = static function (string $suffix, int $level) use ($db, $tag, $hash, &$ids): int {
    $email = $suffix . '-' . $tag . '@example.test';
    $name = 'Name' . $suffix . $tag;
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
         VALUES (1,:name,:email,:perma,:hash,:level,0,0,:now)',
        [':name' => $name, ':email' => $email, ':perma' => $email, ':hash' => $hash, ':level' => $level, ':now' => time()]
    );
    $id = (int) $db->lastInsertId();
    if ($id > ROOT_USER) {
        $ids[$id] = ['name' => $name, 'email' => $email];
    }
    return $id;
};
$sid = static function (int $id) use ($db): string {
    $s = 'test2e3a-' . bin2hex(random_bytes(16));
    $db->insert(
        'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid' => $s, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => time(), ':created' => time()]
    );
    return $s;
};
$revoked = static function (int $id) use ($db): bool {
    return !$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $id])
        && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id])
        && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id])
        && !$db->selectSingle('SELECT user_id FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $id]);
};
try {
    $id = $create('Player', AUTH_USR);
    $other = $create('Other', AUTH_USR);
    $admin = $create('Admin', 3);
    ok(count($ids) === 3, 'Temporary identities created');
    $name = $ids[$id]['name'];
    $address = $ids[$id]['email'];
    $new = 'Neue-' . $tag;
    $adminNew = 'Support-' . $tag;
    $reserved = 'Reserved-' . $tag;
    $playerSid = $sid($id);
    $adminSid = $sid($admin);

    $change = static fn(mixed $n, mixed $p, string $s, int $u = 1): string =>
        NameChangeService::change($id, $id, $u, $n, $p, $s)['status'];
    $override = static fn(int $target, mixed $n, mixed $p, string $s, int $u = 1): string =>
        NameChangeService::change($admin, $target, $u, $n, $p, $s, true)['status'];

    ok($change($new, 'wrong password', $playerSid) === 'denied', 'Wrong password rejected');
    ok($change($new, $pw, $adminSid) === 'denied', 'Another session rejected');
    ok($change($new, $pw, $playerSid, 2) === 'denied', 'Wrong universe rejected');
    ok($change(['bad'], $pw, $playerSid) === 'invalid'
        && $change('<script>', $pw, $playerSid) === 'invalid'
        && $change(str_repeat('A', 33), $pw, $playerSid) === 'invalid'
        && $change(' ' . $new, $pw, $playerSid) === 'invalid', 'Invalid, overlong and array names rejected');
    ok($change($name, $pw, $playerSid) === 'unchanged', 'Identical name unchanged');
    ok($change($ids[$other]['name'], $pw, $playerSid) === 'unavailable', 'Existing player name rejected');
    ok(NameChangeService::change($id, $other, 1, $new, $pw, $playerSid)['status'] === 'denied', 'Cross-account player change rejected');

    $db->insert(
        'INSERT INTO %%USERS_VALID%% (userName,validationKey,password,email,date,ip,language,universe,referralID)
         VALUES (:name,:key,:hash,:email,:now,:ip,:lang,1,0)',
        [':name' => $reserved, ':key' => TokenService::digest(TokenService::generate()), ':hash' => $hash,
         ':email' => 'reserved-' . $tag . '@example.test', ':now' => time(), ':ip' => '127.0.0.1', ':lang' => 'de']
    );
    $registrationId = (int) $db->lastInsertId();
    ok($change($reserved, $pw, $playerSid) === 'unavailable', 'Active registration name reserved');
    $db->update('UPDATE %%USERS%% SET uctime=:now WHERE id=:id', [':now' => time(), ':id' => $id]);
    ok($change($new, $pw, $playerSid) === 'cooldown', 'Seven-day cooldown enforced');
    $db->update('UPDATE %%USERS%% SET uctime=0,urlaubs_modus=1 WHERE id=:id', [':id' => $id]);
    ok($change($new, $pw, $playerSid) === 'denied', 'Player name change blocked during vacation');
    $db->update('UPDATE %%USERS%% SET urlaubs_modus=0,is_bot=1 WHERE id=:id', [':id' => $id]);
    ok($change($new, $pw, $playerSid) === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $id]);
    ok($change($new, $pw, $playerSid) === 'denied', 'Alien NPC protected');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0,bana=1 WHERE id=:id', [':id' => $id]);
    ok($change($new, $pw, $playerSid) === 'denied', 'Banned account rejected');
    $db->update('UPDATE %%USERS%% SET bana=0 WHERE id=:id', [':id' => $id]);
    ok($db->selectSingle('SELECT username FROM %%USERS%% WHERE id=:id', [':id' => $id], 'username') === $name, 'Rejected attempts did not change username');

    $pending = EmailChangeService::request($id, 1, 'pending-' . $tag . '@example.test', $pw, $playerSid);
    $remember = RememberService::issue($id, 1, $hash);
    $recovery = RecoveryService::issue(1, $name, $address);
    ok($pending['status'] === 'pending' && $remember !== null && $recovery !== null, 'Existing authorizations created');
    $sid($id);
    ok($change($new, $pw, $playerSid) === 'changed', 'Valid player rename completed');
    $row = $db->selectSingle('SELECT username,uctime,email,email_2,password,urlaubs_modus FROM %%USERS%% WHERE id=:id', [':id' => $id]);
    ok($row['username'] === $new && (int) $row['uctime'] > time() - 10
        && $row['email'] === $address && $row['email_2'] === $address
        && $row['password'] === $hash && (int) $row['urlaubs_modus'] === 0, 'Only name and cooldown changed');
    ok($revoked($id), 'All target authorizations revoked');
    ok($change('Again-' . $tag, $pw, $playerSid) === 'denied', 'Revoked session rejected');
    $playerSid = $sid($id);
    ok($change('Again-' . $tag, $pw, $playerSid) === 'cooldown', 'Immediate second rename rejected');
    ok(RecoveryService::issue(1, $name, $address) === null && RecoveryService::issue(1, $new, $address) !== null, 'Recovery requires new player name');

    ok($override($id, $adminNew, 'bad password', $adminSid) === 'denied', 'Wrong admin password rejected');
    ok($override($id, $adminNew, $pw, $playerSid) === 'denied', 'Wrong admin session rejected');
    ok(NameChangeService::change($other, $id, 1, $adminNew, $pw, $sid($other), true)['status'] === 'denied', 'Ordinary player cannot use admin path');
    ok($override(ROOT_USER, $adminNew, $pw, $adminSid) === 'denied', 'Root account cannot be overridden');
    ok($override($admin, $adminNew, $pw, $adminSid) === 'denied', 'Admin cannot override itself');
    ok($override($id, $reserved, $pw, $adminSid) === 'unavailable', 'Admin cannot take reserved name');
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id', [':id' => $id]);
    ok($override($id, $adminNew, $pw, $adminSid) === 'denied', 'Equal rank protected');
    $until = time() + 86400;
    $db->update('UPDATE %%USERS%% SET authlevel=0,urlaubs_modus=1,urlaubs_until=:until WHERE id=:id', [':until' => $until, ':id' => $id]);
    ok($override($id, $adminNew, $pw, $adminSid) === 'changed', 'Authorized admin support rename overrides cooldown');
    $row = $db->selectSingle('SELECT username,urlaubs_modus,urlaubs_until,email FROM %%USERS%% WHERE id=:id', [':id' => $id]);
    ok($row['username'] === $adminNew && (int) $row['urlaubs_modus'] === 1 && (int) $row['urlaubs_until'] === $until
        && $row['email'] === $address, 'Admin rename preserves vacation and email');
    ok($revoked($id), 'Admin rename revokes player authorizations');
    ok((bool) $db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid', [':sid' => $adminSid]), 'Administrator session retained');
    ok($db->selectSingle('SELECT username FROM %%USERS%% WHERE id=:id', [':id' => $other], 'username') === $ids[$other]['name'], 'Other player unchanged');
} finally {
    if ($registrationId > 0) {
        $db->delete('DELETE FROM %%USERS_VALID%% WHERE validationID=:id', [':id' => $registrationId]);
    }
    foreach ($ids as $uid => $identity) {
        // Only remove rows created by this run, even after a successful rename.
        if (!$db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $identity['email']])) {
            continue;
        }
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $uid]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $identity['email']]);
    }
}
echo "TEST 2E3A DATABASE PASSED\n";
