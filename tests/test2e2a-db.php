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
require 'includes/classes/security/AccountPasswordService.class.php';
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
ok((int) $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 17, 'Database version >= 17');
ok((int) $db->selectSingle(
    'SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION <> :version',
    [':version' => trim(file_get_contents('install/VERSION'))], 'n'
) === 0, 'Game version updated');
ok((bool) Config::get(1)->game_disable, 'Local universe open');

$tag = bin2hex(random_bytes(6));
$name = 'EmailTest' . $tag;
$otherName = 'EmailOther' . $tag;
$old = 'old-' . $tag . '@example.test';
$new = 'new-' . $tag . '@example.test';
$other = 'other-' . $tag . '@example.test';
$registered = 'reg-' . $tag . '@example.test';
$pw = 'Local email test password ' . $tag;
$nextPw = 'Local changed email password ' . $tag;
$hash = PasswordService::hashNew($pw);
$id = 0;
$otherId = 0;
$validationId = 0;

try {
    $create = static function (string $username, string $email) use ($db, $hash): int {
        $db->insert(
            'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
             VALUES (1,:name,:email,:perma,:hash,0,0,0,:now)',
            [':name' => $username, ':email' => $email, ':perma' => $email, ':hash' => $hash, ':now' => time()]
        );
        return (int) $db->lastInsertId();
    };
    $id = $create($name, $old);
    $otherId = $create($otherName, $other);
    ok($id > ROOT_USER && $otherId > ROOT_USER && $id !== $otherId, 'Temporary identities created');

    $newSession = static function () use ($db, $id): string {
        $sid = 'test2e2a-' . bin2hex(random_bytes(16));
        $db->insert(
            'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
            [':sid' => $sid, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => time(), ':created' => time()]
        );
        return $sid;
    };
    $addresses = static function () use ($db, $id): array {
        return $db->selectSingle('SELECT email,email_2,setmail FROM %%USERS%% WHERE id=:id', [':id' => $id]);
    };
    $pending = static function () use ($db, $id): array|false {
        return $db->selectSingle('SELECT * FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $id]);
    };

    $sid = $newSession();
    ok(EmailChangeService::request($id, 1, $new, 'wrong password', $sid)['status'] === 'denied', 'Wrong password rejected');
    ok(EmailChangeService::request($id, 1, ['invalid'], $pw, $sid)['status'] === 'denied', 'Invalid email field rejected');
    ok(EmailChangeService::request($id, 1, $new, $pw, 'invalid-session')['status'] === 'denied', 'Invalid session rejected');
    ok(EmailChangeService::request($id, 2, $new, $pw, $sid)['status'] === 'denied', 'Wrong universe rejected');
    ok(EmailChangeService::request($id, 1, $old, $pw, $sid)['status'] === 'unchanged', 'Identical address not changed');
    ok(EmailChangeService::request($id, 1, $other, $pw, $sid)['status'] === 'unavailable', 'Existing account address rejected');

    // Reserve a different test address via a pending registration.
    $db->insert(
        'INSERT INTO %%USERS_VALID%% (userName,validationKey,password,email,date,ip,language,universe,referralID)
         VALUES (:name,:key,:hash,:email,:now,:ip,:lang,1,0)',
        [':name' => 'EmailReg' . $tag, ':key' => TokenService::digest(TokenService::generate()),
         ':hash' => $hash, ':email' => $registered, ':now' => time(), ':ip' => '127.0.0.1', ':lang' => 'de']
    );
    $validationId = (int) $db->lastInsertId();
    ok(EmailChangeService::request($id, 1, $registered, $pw, $sid)['status'] === 'unavailable', 'Active registration address rejected');

    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    ok($r['status'] === 'pending', 'Pending email change created');
    $row = $pending();
    ok($addresses()['email'] === $old && $addresses()['email_2'] === $old, 'Live addresses unchanged while pending');
    ok($r['old_code'] !== $r['new_code']
        && TokenService::verify($r['old_code'], $row['old_digest'])
        && TokenService::verify($r['new_code'], $row['new_digest'])
        && $row['old_digest'] !== $r['old_code'] && $row['new_digest'] !== $r['new_code']
        && (int) $row['expires_at'] <= time() + 1800, 'Distinct digest-only codes and 30-minute expiry');

    $visible = EmailChangeService::pending($id, 1);
    ok($visible && !array_key_exists('old_digest', $visible) && !array_key_exists('new_digest', $visible) && !array_key_exists('credential_digest', $visible), 'Only display-safe pending data returned');
    ok(EmailChangeService::confirm($id, 1, $r['new_code'], $r['old_code'], $pw, $sid) === 'invalid'
        && EmailChangeService::confirm($id, 1, $r['old_code'], TokenService::generate(), $pw, $sid) === 'invalid'
        && EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], 'wrong', $sid) === 'denied',
        'Both correct codes and current password required');
    ok(EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, 'revoked-session') === 'denied', 'Invalid session cannot confirm');

    $replacement = EmailChangeService::request($id, 1, $new, $pw, $sid);
    EmailChangeService::cancelFailedDelivery($id, 1, $r['request_id']);
    ok($pending()['request_id'] === $replacement['request_id']
        && EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'invalid',
        'New request invalidates earlier codes; stale mail failure cannot cancel');
    ok(EmailChangeService::cancel($id, 1, 'wrong', $sid) === 'denied', 'Cancellation requires correct password');
    ok(EmailChangeService::cancel($id, 1, $pw, $sid) === 'cancelled' && !$pending(), 'Cancellation removes pending request');

    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    EmailChangeService::cancelFailedDelivery($id, 1, $r['request_id']);
    ok(!$pending(), 'Current failed-delivery request removed');
    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    $db->update('UPDATE %%EMAIL_CHANGE%% SET expires_at=:now WHERE user_id=:id', [':now' => time() - 1, ':id' => $id]);
    ok(EmailChangeService::pending($id, 1) === null
        && EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'invalid',
        'Expired request not displayed or accepted');

    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    $db->update('UPDATE %%USERS%% SET is_bot=1 WHERE id=:id', [':id' => $id]);
    ok(EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'denied', 'Bot cannot confirm');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $id]);
    ok(EmailChangeService::request($id, 1, $new, $pw, $sid)['status'] === 'denied', 'Alien NPC cannot request');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0 WHERE id=:id', [':id' => $id]);

    AccountPasswordService::replace($id, 1, $nextPw, $hash);
    ok(!$pending(), 'Password change revokes pending email change');
    // replace() salts its own hash: fetch the actual current hash for remember issuance.
    $hash = $db->selectSingle('SELECT password FROM %%USERS%% WHERE id=:id', [':id' => $id], 'password');
    $pw = $nextPw;
    $sid = $newSession();
    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    $recovery = RecoveryService::issue(1, $name, $old);
    ok($r['status'] === 'pending' && $recovery !== null, 'Recovery still uses the established address');
    $resetPw = 'Local recovered email password ' . $tag;
    ok(RecoveryService::redeem(1, $recovery['code'], $resetPw) && !$pending(), 'Password recovery revokes pending email change');
    $pw = $resetPw;
    $hash = $db->selectSingle('SELECT password FROM %%USERS%% WHERE id=:id', [':id' => $id], 'password');
    $sid = $newSession();
    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    ok(AccountDeletionService::setPending($id, 1, true, $pw, $sid) === 'scheduled' && !$pending(), 'Account deletion request revokes pending email change');
    $sid = $newSession();
    ok(AccountDeletionService::setPending($id, 1, false, $pw, $sid) === 'cancelled', 'Temporary deletion request cleared');

    $sid = $newSession();
    $r = EmailChangeService::request($id, 1, $new, $pw, $sid);
    $db->update('UPDATE %%USERS%% SET email=:new,email_2=:perma WHERE id=:id', [':new' => $new, ':perma' => $new, ':id' => $otherId]);
    ok(EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'unavailable'
        && $addresses()['email_2'] === $old, 'Address collision rechecked at confirmation');
    $db->update('UPDATE %%USERS%% SET email=:email,email_2=:perma WHERE id=:id', [':email' => $other, ':perma' => $other, ':id' => $otherId]);

    $remember = RememberService::issue($id, 1, $hash);
    $recovery = RecoveryService::issue(1, $name, $old);
    ok($remember !== null && $recovery !== null, 'Existing remember and recovery tokens created');
    $newSession();
    ok(EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'confirmed', 'Both codes confirm the address change');
    $after = $addresses();
    ok($after['email'] === $new && $after['email_2'] === $new && (int) $after['setmail'] === 0, 'Both live addresses updated atomically');
    ok(!$pending() && !$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id', [':id' => $id])
        && !$db->selectSingle('SELECT selector FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $id])
        && !$db->selectSingle('SELECT userID FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $id]), 'Request, sessions, remember and recovery tokens revoked');
    $sid = $newSession();
    ok(EmailChangeService::confirm($id, 1, $r['old_code'], $r['new_code'], $pw, $sid) === 'invalid', 'Confirmed codes cannot be replayed');
    ok(RecoveryService::issue(1, $name, $old) === null && RecoveryService::issue(1, $name, $new) !== null, 'Recovery uses only the new confirmed address');
} finally {
    if ($validationId > 0) {
        $db->delete('DELETE FROM %%USERS_VALID%% WHERE validationID=:id', [':id' => $validationId]);
    }
    foreach ([$id => $name, $otherId => $otherName] as $uid => $username) {
        if ($uid > ROOT_USER) {
            $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $uid]);
            $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id', [':id' => $uid]);
            $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id', [':id' => $uid]);
            $db->delete('DELETE FROM %%EMAIL_CHANGE%% WHERE user_id=:id', [':id' => $uid]);
            $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND username=:name', [':id' => $uid, ':name' => $username]);
        }
    }
}

echo "TEST 2E2A DATABASE PASSED\n";
