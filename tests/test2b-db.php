<?php
declare(strict_types=1);
// CLI only, use random isolated limiter buckets in the explicit test DB.
if(PHP_SAPI!=='cli' || getenv('STEAMNOVA_TEST_DB')!=='1'){exit(1);}
error_reporting(E_ALL);
require 'includes/classes/Database.class.php';
require 'includes/classes/security/RateLimiter.class.php';
$db=Database::get();
if(!in_array($db->getHandle()->query('SELECT DATABASE()')->fetchColumn(),['steamnova_test1','steamnova_test2c'],true)){throw new RuntimeException('Wrong database; no test writes made.');}
if((int)$db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%',[],'dbVersion')<13){throw new RuntimeException('Migration 13 required.');}
echo "OK: Correct test database and version 13 or later\n";
$unique=bin2hex(random_bytes(16)); $identity='test-'.$unique; $ip='test-ip-'.$unique;
$keys=[]; foreach(['admin','login'] as $scope){$keys[]=hash('sha256',$scope.':ip:'.$ip);$keys[]=hash('sha256',$scope.':account:'.$identity);}
function verifyTest(bool $condition,string $message):void{if(!$condition){throw new RuntimeException('FAIL: '.$message);} echo "OK: $message\n";}
try {
    for($i=1;$i<=5;$i++){verifyTest(RateLimiter::allow('admin',$identity,$ip),'Admin attempt '.$i.' permitted');}
    verifyTest(!RateLimiter::allow('admin',$identity,$ip),'Sixth admin attempt blocked');
    verifyTest(!RateLimiter::allow('admin',$identity,$ip),'Blocked attempt remains blocked');
    $key=hash('sha256','admin:account:'.$identity);
    verifyTest((int)$db->selectSingle('SELECT attempts FROM %%AUTH_RATE_LIMIT%% WHERE bucket_key=:key',[':key'=>$key],'attempts')===7,'Blocked attempts committed');
    verifyTest(RateLimiter::allow('login',$identity,$ip),'Login budget separate from admin');
    foreach($keys as $k){$db->update('UPDATE %%AUTH_RATE_LIMIT%% SET window_start=:old WHERE bucket_key=:key',[':old'=>time()-RateLimiter::WINDOW-1,':key'=>$k]);}
    verifyTest(RateLimiter::allow('admin',$identity,$ip),'Expired window resets');
    verifyTest((int)$db->selectSingle('SELECT attempts FROM %%AUTH_RATE_LIMIT%% WHERE bucket_key=:key',[':key'=>$key],'attempts')===1,'Reset attempt count is one');
} finally {foreach($keys as $k){$db->delete('DELETE FROM %%AUTH_RATE_LIMIT%% WHERE bucket_key=:key',[':key'=>$k]);}}
echo "TEST 2B DATABASE PASSED\n";
