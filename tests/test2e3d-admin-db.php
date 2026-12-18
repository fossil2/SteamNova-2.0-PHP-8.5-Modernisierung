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
$adminPw = 'Local administrator password ' . $tag;
$oldPw = 'Local player password ' . $tag;
$newPw = ' New exact password ' . $tag . ' ';
$adminHash = PasswordService::hashNew($adminPw);
$oldHash = PasswordService::hashNew($oldPw);
$ids = [];
$create = static function (string $suffix, int $level, string $hash) use ($db, $tag, &$ids): int {
    $name = 'E3d' . $suffix . $tag;
    $email = strtolower($suffix) . '-' . $tag . '@example.test';
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
         VALUES (1,:name,:email,:perma,:hash,:level,0,0,:now)',
        [':name' => $name, ':email' => $email, ':perma' => $email, ':hash' => $hash, ':level' => $level, ':now' => time()]
    );
    $id = (int) $db->lastInsertId();
    if ($id <= ROOT_USER) {
        throw new RuntimeException('Invalid temporary identity');
    }
    $ids[$id] = ['name' => $name, 'email' => $email];
    return $id;
};
$session = static function (int $id, ?int $when = null) use ($db): string {
    $s = 'test2e3d-' . bin2hex(random_bytes(16));
    $when ??= time();
    $db->insert(
        'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid' => $s, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => $when, ':created' => $when]
    );
    return $s;
};

try {
    $admin = $create('Admin', 3, $adminHash);
    $target = $create('Target', AUTH_USR, $oldHash);
    $other = $create('Other', AUTH_USR, $oldHash);
    $adminSid = $session($admin);
    $targetSid = $session($target);
    $otherSid = $session($other);
    $expired = $session($admin, time() - SESSION_LIFETIME - 1);
    ok(count($ids) === 3, 'Temporary admin and player identities created');

    $change = static fn(mixed $current, mixed $next, string $s, int $uni = 1): string =>
        AccountPasswordService::adminReplace($admin, $target, $uni, $current, $next, $s);

    ok($change('wrong password', $newPw, $adminSid) === 'denied', 'Wrong administrator password rejected');
    ok($change(['wrong'], $newPw, $adminSid) === 'denied', 'Array administrator password rejected');
    ok($change($adminPw, $newPw, 'invalid-session') === 'denied', 'Invalid session rejected');
    ok($change($adminPw, $newPw, $targetSid) === 'denied', 'Another account session rejected');
    ok($change($adminPw, $newPw, $expired) === 'denied', 'Expired session rejected');
    ok($change($adminPw, $newPw, $adminSid, 2) === 'denied', 'Wrong universe rejected');
    ok($change($adminPw, 'short', $adminSid) === 'invalid'
        && $change($adminPw, ['invalid'], $adminSid) === 'invalid', 'Invalid new password rejected');
    ok(AccountPasswordService::adminReplace($target, $other, 1, $oldPw, $newPw, $targetSid) === 'denied', 'Ordinary player cannot override');
    ok(AccountPasswordService::adminReplace($admin, $admin, 1, $adminPw, $newPw, $adminSid) === 'denied', 'Self override rejected');
    ok(AccountPasswordService::adminReplace($admin, ROOT_USER, 1, $adminPw, $newPw, $adminSid) === 'denied', 'Root account protected');

    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id', [':id' => $target]);
    ok($change($adminPw, $newPw, $adminSid) === 'denied', 'Equal rank protected');
    $db->update('UPDATE %%USERS%% SET authlevel=2 WHERE id=:id', [':id' => $admin]);
    ok($change($adminPw, $newPw, $adminSid) === 'denied', 'Higher rank protected');
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id', [':id' => $admin]);

    $db->update('UPDATE %%USERS%% SET authlevel=0,is_bot=1 WHERE id=:id', [':id' => $target]);
    ok($change($adminPw, $newPw, $adminSid) === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $target]);
    ok($change($adminPw, $newPw, $adminSid) === 'denied', 'Alien NPC protected');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0 WHERE id=:id', [':id' => $target]);
    $db->update('UPDATE %%USERS%% SET bana=1 WHERE id=:id', [':id' => $admin]);
    ok($change($adminPw, $newPw, $adminSid) === 'denied', 'Banned administrator rejected');
    $db->update('UPDATE %%USERS%% SET bana=0 WHERE id=:id', [':id' => $admin]);
    ok($db->selectSingle('SELECT password FROM %%USERS%% WHERE id=:id', [':id' => $target], 'password') === $oldHash,
        'Rejected attempts leave credential unchanged');

    $until = time() + 86400;
    $db->update('UPDATE %%USERS%% SET urlaubs_modus=1,urlaubs_until=:until WHERE id=:id', [':id' => $target, ':until' => $until]);

    $pending = EmailChangeService::request($target, 1, 'pending-' . $tag . '@example.test', $oldPw, $targetSid);
    $remember = RememberService::issue($target, 1, $oldHash);
    $recovery = RecoveryService::issue(1, $ids[$target]['name'], $ids[$target]['email']);
    ok($pending['status'] === 'pending' && $remember !== null && $recovery !== null, 'Existing target authorizations created');

    $session($target);
    $before = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $target]);
    $adminBefore = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $admin]);
    $otherBefore = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $other]);
    ok($change($adminPw, $newPw, $adminSid) === 'changed', 'Authorized administrator password reset completed');

    $after = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $target]);
    ok(password_get_info($after['password'])['algoName'] === 'argon2id'
        && PasswordService::verify($newPw, $after['password'])
        && !PasswordService::verify($oldPw, $after['password'])
        && !PasswordService::verify(trim($newPw), $after['password']), 'New Argon2id password verifies exactly; old and trimmed fail');
    ok((int) $after['urlaubs_modus'] === 1 && (int) $after['urlaubs_until'] === $until, 'Vacation state and deadline unchanged');
    unset($before['password'], $after['password']);
    ok($before === $after, 'All non-password account settings unchanged');
    ok(!$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $target])
        && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $target])
        && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $target])
        && !$db->selectSingle('SELECT user_id FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $target]),
        'Target sessions, remember tokens, recovery and email codes revoked');
    ok($adminBefore === $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $admin])
        && (bool) $db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid', [':sid' => $adminSid]),
        'Administrator account and session unchanged');
    ok($otherBefore === $db->selectSingle('SELECT * FROM %%USERS%% WHERE id=:id', [':id' => $other])
        && (bool) $db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid', [':sid' => $otherSid]),
        'Unrelated player and session unchanged');
} finally {
    foreach ($ids as $id => $identity) {
        if (!$db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $id, ':email' => $identity['email']])) {
            continue;
        }
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $id, ':email' => $identity['email']]);
    }
}
echo "TEST 2E3D ADMIN DATABASE PASSED\n";
