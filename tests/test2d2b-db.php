<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') { exit(1); }
error_reporting(E_ALL);
require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/security/RecoveryService.class.php';
require 'includes/classes/security/RememberService.class.php';
require 'includes/classes/security/AccountPasswordService.class.php';
define('AUTH_USR',0);
$db=Database::get(); $pdo=$db->getHandle();
function ok(bool $pass,string $label): void { if (!$pass) { throw new RuntimeException('FAIL: '.$label); } echo 'OK: '.$label."\n"; }
ok($pdo->query('SELECT DATABASE()')->fetchColumn()==='steamnova_test2c','Local test database selected');
ok((int)$db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%',[],'dbVersion')>=16,'Database version >= 16');
ok((int)$db->selectSingle('SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION <> :version',[':version'=>trim(file_get_contents('install/VERSION'))],'n')===0,'Game version updated');
// Initializes all universe IDs for RememberService. Run against an open local universe 1.
ok((bool)Config::get(1)->game_disable,'Local universe open');
$tag=bin2hex(random_bytes(6));$name='AuthTest'.$tag;$mail=$tag.'@example.test';$pw='Local test password '.$tag;$next='New local password '.$tag;$hash=PasswordService::hashNew($pw);
$id=0;
try {
    $db->insert('INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc) VALUES (1,:name,:email,:email2,:hash,0,0,0)', [':name'=>$name,':email'=>$mail,':email2'=>$mail,':hash'=>$hash]);
    $id=(int)$db->lastInsertId();
    ok($id>0,'Temporary test identity created');
    ok(RecoveryService::issue(1,$name,'wrong@example.test')===null && RecoveryService::issue(2,$name,$mail)===null,'Wrong address and universe rejected');
    $r=RecoveryService::issue(1,$name,$mail); $row=$db->selectSingle('SELECT * FROM %%LOSTPASSWORD%% WHERE userID=:id',[':id'=>$id]);
    ok($r!==null && $r['email']===$mail && TokenService::verify($r['code'],$row['token_digest']) && $r['code']!==$row['token_digest'] && (int)$row['expires_at']<=time()+1800,'Recovery digest and 30-minute expiry');
    $r2=RecoveryService::issue(1,$name,$mail); RecoveryService::cancel($id,$r['code']);
    ok(!RecoveryService::redeem(1,$r['code'],$next) && !RecoveryService::redeem(2,$r2['code'],$next),'Old code and wrong universe rejected; stale cancellation harmless');
    ok($db->selectSingle('SELECT token_digest FROM %%LOSTPASSWORD%% WHERE userID=:id',[':id'=>$id],'token_digest')===TokenService::digest($r2['code']),'Newer recovery survives stale mail cancellation');
    $db->update('UPDATE %%LOSTPASSWORD%% SET expires_at=:time WHERE userID=:id',[':time'=>time()-1,':id'=>$id]);
    ok(!RecoveryService::redeem(1,$r2['code'],$next),'Expired code rejected');
    $r=RecoveryService::issue(1,$name,$mail);
    $db->update('UPDATE %%USERS%% SET email=:mail WHERE id=:id',[':mail'=>'pending@example.test',':id'=>$id]);
    ok(!RecoveryService::redeem(1,$r['code'],$next) && RecoveryService::issue(1,$name,$mail)===null,'Pending email change blocks recovery');
    $db->update('UPDATE %%USERS%% SET email=:mail,authlevel=3 WHERE id=:id',[':mail'=>$mail,':id'=>$id]);
    ok(!RecoveryService::redeem(1,$r['code'],$next) && RecoveryService::issue(1,$name,$mail)===null && RememberService::issue($id,1,$hash)===null,'Privileged accounts excluded');
    $db->update('UPDATE %%USERS%% SET authlevel=0,is_bot=1 WHERE id=:id',[':id'=>$id]);
    ok(RecoveryService::issue(1,$name,$mail)===null && RememberService::issue($id,1,$hash)===null,'Bots excluded');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id',[':id'=>$id]);
    ok(RecoveryService::issue(1,$name,$mail)===null && RememberService::issue($id,1,$hash)===null,'Alien NPCs excluded');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0 WHERE id=:id',[':id'=>$id]);
    $m=RememberService::issue($id,1,$hash); [$selector,$validator]=explode('.',$m['token']);
    $stored=$db->selectSingle('SELECT * FROM %%REMEMBER_ME%% WHERE selector=:selector',[':selector'=>$selector]);
    ok(TokenService::verify($validator,$stored['token_digest']) && $stored['token_digest']!==$validator,'Remember validator stored only as digest');
    $rotated=RememberService::rotate($m['token']);
    ok($rotated!==null && $rotated['id']===$id && $rotated['token']!==$m['token'] && $rotated['expires']===$m['expires'],'Remember rotates without extending expiry');
    ok(RememberService::rotate($m['token'])===null && RememberService::rotate($rotated['token'])===null,'Replay revokes browser token family');
    $m=RememberService::issue($id,1,$hash);
    $db->update('UPDATE %%USERS%% SET authlevel=3 WHERE id=:id',[':id'=>$id]);
    ok(RememberService::rotate($m['token'])===null,'Remember token cannot restore promoted account');
    $db->update('UPDATE %%USERS%% SET authlevel=0 WHERE id=:id',[':id'=>$id]);
    ok(RememberService::rotate($m['token'])===null,'Promoted account token remains revoked');
    $m=RememberService::issue($id,1,$hash); RememberService::revoke($m['token']);
    ok(RememberService::rotate($m['token'])===null,'Logout revokes remember token');
    $m=RememberService::issue($id,1,$hash); [$selector]=explode('.',$m['token']);
    $db->update('UPDATE %%REMEMBER_ME%% SET expires_at=:time WHERE selector=:selector',[':time'=>time()-1,':selector'=>$selector]);
    ok(RememberService::rotate($m['token'])===null,'Expired remember token rejected');
    $m=RememberService::issue($id,1,$hash); $r=RecoveryService::issue(1,$name,$mail);
    $db->insert('INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)', [':sid'=>'test-'.$tag,':id'=>$id,':ip'=>'127.0.0.1',':seen'=>time(),':created'=>time()]);
    ok(RecoveryService::redeem(1,$r['code'],$next),'Recovery changes password');
    $newHash=$db->selectSingle('SELECT password FROM %%USERS%% WHERE id=:id',[':id'=>$id],'password');
    ok(PasswordService::verify($next,$newHash) && !PasswordService::verify($pw,$newHash),'New password valid, old password invalid');
    ok(!RecoveryService::redeem(1,$r['code'],$pw) && RememberService::rotate($m['token'])===null && !$db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE userID=:id',[':id'=>$id]),'Recovery consumes code and revokes sessions and remember tokens');
    ok(RememberService::issue($id,1,$hash)===null,'Stale password cannot issue remember authorization');
    $m=RememberService::issue($id,1,$newHash); $r=RecoveryService::issue(1,$name,$mail);
    AccountPasswordService::replace($id,1,$pw,$newHash);
    ok(RememberService::rotate($m['token'])===null && !RecoveryService::redeem(1,$r['code'],$next),'Ordinary password change revokes recovery and remember tokens');
} finally {
    if ($id>0) {
        $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%REMEMBER_ME%% WHERE user_id=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%LOSTPASSWORD%% WHERE userID=:id',[':id'=>$id]);
        $db->delete('DELETE FROM %%USERS%% WHERE id=:id',[':id'=>$id]);
    }
}
echo "TEST 2D2B DATABASE PASSED\n";
