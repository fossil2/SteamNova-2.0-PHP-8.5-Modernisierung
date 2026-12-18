<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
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
$pw = 'Local admin email override ' . $tag;
$hash = PasswordService::hashNew($pw);
$ids = [];
$create = static function (string $suffix, int $level, string $address) use ($db, $tag, $hash, &$ids): int {
    $name = 'E2b' . $suffix . $tag;
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
         VALUES (1,:name,:email,:perma,:hash,:level,0,0,:now)',
        [':name' => $name, ':email' => $address, ':perma' => $address, ':hash' => $hash, ':level' => $level, ':now' => time()]
    );
    $id = (int) $db->lastInsertId();
    if ($id > ROOT_USER) {
        $ids[$id] = $name;
    }
    return $id;
};
$sid = static function (int $id) use ($db): string {
    $s = 'test2e2b-' . bin2hex(random_bytes(16));
    $db->insert(
        'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid' => $s, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => time(), ':created' => time()]
    );
    return $s;
};

try {
    $admin = $create('Admin', 3, 'admin-' . $tag . '@example.test');
    $old = 'old-' . $tag . '@example.test';
    $target = $create('Target', AUTH_USR, $old);
    $duplicate = 'duplicate-' . $tag . '@example.test';
    $other = $create('Other', AUTH_USR, $duplicate);
    $new = 'new-' . $tag . '@example.test';
    ok(count($ids) === 3, 'Temporary admin and player identities created');
    $adminSid = $sid($admin);
    $targetSid = $sid($target);

    ok(EmailChangeService::adminReplace($admin, $target, 1, $new, 'wrong password', $adminSid)['status'] === 'denied', 'Wrong administrator password rejected');
    ok(EmailChangeService::adminReplace($admin, $target, 1, $new, $pw, $targetSid)['status'] === 'denied', 'Another account session rejected');
    ok(EmailChangeService::adminReplace($target, $other, 1, $new, $pw, $targetSid)['status'] === 'denied', 'Ordinary player cannot override');
    ok(EmailChangeService::adminReplace($admin, ROOT_USER, 1, $new, $pw, $adminSid)['status'] === 'denied', 'Root account cannot be overridden');
    ok(EmailChangeService::adminReplace($admin, $admin, 1, $new, $pw, $adminSid)['status'] === 'denied', 'Self override rejected');
    ok(EmailChangeService::adminReplace($admin, $target, 2, $new, $pw, $adminSid)['status'] === 'denied', 'Wrong universe rejected');
    ok(EmailChangeService::adminReplace($admin, $target, 1, ['invalid'], $pw, $adminSid)['status'] === 'denied', 'Invalid email field rejected');
    ok(EmailChangeService::adminReplace($admin, $target, 1, $duplicate, $pw, $adminSid)['status'] === 'unavailable', 'Duplicate address rejected');
    ok(EmailChangeService::adminReplace($admin, $target, 1, $old, $pw, $adminSid)['status'] === 'unchanged', 'Identical address not changed');
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id', [':id' => $target]);
    ok(EmailChangeService::adminReplace($admin, $target, 1, $new, $pw, $adminSid)['status'] === 'denied', 'Equal rank protected');
    $db->update('UPDATE %%USERS%% SET authlevel=0,is_bot=1 WHERE id=:id', [':id' => $target]);
    ok(EmailChangeService::adminReplace($admin, $target, 1, $new, $pw, $adminSid)['status'] === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $target]);
    ok(EmailChangeService::adminReplace($admin, $target, 1, $new, $pw, $adminSid)['status'] === 'denied', 'Alien NPC protected');
    $until = time() + 86400;
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0,urlaubs_modus=1,urlaubs_until=:until WHERE id=:id', [':id' => $target, ':until' => $until]);

    $pending = EmailChangeService::request($target, 1, $new, $pw, $targetSid);
    $remember = RememberService::issue($target, 1, $hash);
    $recovery = RecoveryService::issue(1, $ids[$target], $old);
    ok($pending['status'] === 'pending' && $remember !== null && $recovery !== null, 'Existing target authorizations created');

    $result = EmailChangeService::adminReplace($admin, $target, 1, $new, $pw, $adminSid);
    ok($result['status'] === 'confirmed' && $result['old_email'] === $old && $result['new_email'] === $new, 'Authorized support override completed');
    $row = $db->selectSingle('SELECT email,email_2,setmail,urlaubs_modus,urlaubs_until FROM %%USERS%% WHERE id=:id', [':id' => $target]);
    ok($row['email'] === $new && $row['email_2'] === $new && (int) $row['setmail'] === 0, 'Both address fields updated');
    ok((int) $row['urlaubs_modus'] === 1 && (int) $row['urlaubs_until'] === $until, 'Vacation state unchanged');
    ok(!$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $target])
        && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $target])
        && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $target])
        && !$db->selectSingle('SELECT user_id FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $target]),
        'Target sessions, remember tokens, recovery and email codes revoked');
    ok((bool) $db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid', [':sid' => $adminSid]), 'Administrator session retained');
    ok($db->selectSingle('SELECT email FROM %%USERS%% WHERE id=:id', [':id' => $other], 'email') === $duplicate, 'Unrelated player unchanged');
    ok(RecoveryService::issue(1, $ids[$target], $old) === null && RecoveryService::issue(1, $ids[$target], $new) !== null, 'Recovery addresses updated');
} finally {
    foreach ($ids as $id => $name) {
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND username=:name', [':id' => $id, ':name' => $name]);
    }
}

echo "TEST 2E2B ADMIN DATABASE PASSED\n";
