<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/PlayerUtil.class.php';
require 'includes/classes/security/AccountDeletionService.class.php';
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
ok((int) $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 16, 'Database version >= 16');
ok((bool) Config::get(1)->game_disable, 'Local universe open');

$tag = bin2hex(random_bytes(6));
$name = 'DelTest' . $tag;
$mail = $tag . '@example.test';
$pw = 'Local deletion test ' . $tag;
$hash = PasswordService::hashNew($pw);
$id = 0;

try {
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
        VALUES (1,:name,:mail,:mail2,:hash,0,0,0,:now)',
        [':name' => $name, ':mail' => $mail, ':mail2' => $mail, ':hash' => $hash, ':now' => time()]
    );
    $id = (int) $db->lastInsertId();
    ok($id > ROOT_USER, 'Temporary test identity created');

    $newSession = static function () use ($db, $id): string {
        $sid = 'test2e1-' . bin2hex(random_bytes(16));
        $db->insert(
            'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
            [':sid' => $sid, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => time(), ':created' => time()]
        );
        return $sid;
    };
    $stamp = static function () use ($db, $id): int {
        return (int) $db->selectSingle('SELECT db_deaktjava FROM %%USERS%% WHERE id=:id', [':id' => $id], 'db_deaktjava');
    };
    $revoked = static function () use ($db, $id): bool {
        return !$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $id])
            && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id])
            && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id]);
    };

    $sid = $newSession();
    ok($stamp() === 0, 'No deletion initially pending');
    ok(AccountDeletionService::setPending($id, 1, true, 'wrong password', $sid) === 'denied', 'Wrong password rejected');
    ok(AccountDeletionService::setPending($id, 1, true, ['invalid'], $sid) === 'denied', 'Invalid password field rejected');
    ok(AccountDeletionService::setPending($id, 1, true, $pw, 'invalid-session') === 'denied', 'Invalid session rejected');
    ok(AccountDeletionService::setPending($id, 2, true, $pw, $sid) === 'denied' && $stamp() === 0, 'Wrong universe rejected');

    // Confirm authorization fixtures actually exist before testing their revocation.
    $newSession();
    $remember = RememberService::issue($id, 1, $hash);
    $recovery = RecoveryService::issue(1, $name, $mail);
    ok($remember !== null && $recovery !== null, 'Remember and recovery authorizations created');

    ok(AccountDeletionService::setPending($id, 1, true, $pw, $sid) === 'scheduled', 'Deletion requested');
    $original = $stamp();
    ok($original > 0 && $original <= time(), 'Request timestamp recorded');
    ok($revoked(), 'Request revokes all session, remember and recovery authorizations');
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'denied', 'Revoked session cannot cancel');

    $sid = $newSession();
    // Five seconds in the past, well within the ordinary configured deletion delay.
    // Prove repeated requests cannot move the timestamp even if time has passed.
    $original = time() - 5;
    $db->update('UPDATE %%USERS%% SET db_deaktjava=:stamp WHERE id=:id', [':stamp' => $original, ':id' => $id]);
    ok(AccountDeletionService::setPending($id, 1, true, $pw, $sid) === 'unchanged' && $stamp() === $original, 'Repeated request preserves original timestamp');
    ok(AccountDeletionService::setPending($id, 1, false, 'wrong password', $sid) === 'denied' && $stamp() === $original, 'Cancellation requires correct password');

    $remember = RememberService::issue($id, 1, $hash);
    $recovery = RecoveryService::issue(1, $name, $mail);
    ok($remember !== null && $recovery !== null, 'New authorizations created after sign-in');
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'cancelled' && $stamp() === 0, 'Deletion request cancelled');
    ok($revoked(), 'Cancellation revokes existing authorizations');
    ok(!AccountDeletionService::deleteIfDue($id, time() + 1, null), 'Cleaner refuses a stale cancelled request');

    $sid = $newSession();
    ok(AccountDeletionService::setPending($id, 1, true, $pw, $sid) === 'scheduled', 'New deletion request allowed');
    ok(!AccountDeletionService::deleteIfDue($id, time() - 60, null), 'Cleaner preserves accounts before deletion deadline');

    $sid = $newSession();
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id', [':id' => $id]);
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'denied'
        && !AccountDeletionService::deleteIfDue($id, time() + 1, null), 'Privileged accounts protected');
    $db->update('UPDATE %%USERS%% SET authlevel=0,is_bot=1 WHERE id=:id', [':id' => $id]);
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'denied'
        && !AccountDeletionService::deleteIfDue($id, time() + 1, null), 'Bots protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $id]);
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'denied'
        && !AccountDeletionService::deleteIfDue($id, time() + 1, null), 'Alien NPCs protected');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0 WHERE id=:id', [':id' => $id]);
    ok(!AccountDeletionService::deleteIfDue(ROOT_USER, time() + 1, time() + 1), 'Root account protected');

    // Final deletion touches only our unique temporary test identity.
    ok(AccountDeletionService::deleteIfDue($id, time() + 1, null), 'Cleaner deletes due temporary test identity');
    ok(!$db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id', [':id' => $id]), 'Temporary identity removed');
    ok($revoked(), 'No authorizations remain after final deletion');
} finally {
    if ($id > ROOT_USER) {
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND username=:name', [':id' => $id, ':name' => $name]);
    }
}

echo "TEST 2E1 DATABASE PASSED\n";
