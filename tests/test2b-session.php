<?php
declare(strict_types=1);
// CLI-only isolated test, no SteamNova config or real database is read.
if (PHP_SAPI !== 'cli') { exit(1); }
error_reporting(E_ALL);
set_error_handler(static function ($n,$m,$f,$l) { throw new ErrorException($m,0,$n,$f,$l); });
$path = sys_get_temp_dir() . '/steamnova-session-test-' . bin2hex(random_bytes(8));
mkdir($path,0700); mkdir($path.'/sessions',0700);
define('AUTH_USR',0); define('CACHE_PATH',$path.'/'); define('SESSION_LIFETIME',7200); define('MODE','LOGIN'); define('HTTP_ROOT','/'); define('HTTPS',false); define('PREVENT_MULTISESSIONS',false);
class Database {
    private static ?self $db=null;
    public array $rows=[], $account=[];
    private int $affected=0;
    public static function get():self {return self::$db ??=new self();}
    public function transaction(callable $fn):mixed { $old=$this->rows; try{return $fn($this);}catch(Throwable $e){$this->rows=$old;throw $e;} }
    public function insert($sql,$p):bool { $this->rows[$p[':id']]=['uid'=>$p[':uid'],'created'=>$p[':created'],'seen'=>$p[':seen']]; return true; }
    public function delete($sql,$p):bool { unset($this->rows[$p[':id']]);return true; }
    public function selectSingle($sql,$p,$field=false):mixed { if(str_contains($sql,'%%USERS%%')){return $p[':uid']===42 && $p[':uni']===1 ? $this->account : false;} $r=$this->rows[$p[':id']]??null; return $r && $r['uid']===$p[':uid'] && $r['created']>$p[':created'] && $r['seen']>$p[':seen'] ? ['sessionID'=>$p[':id']] : false; }
    public function update($sql,$p):bool { $this->affected=0; if(isset($p[':new'],$this->rows[$p[':old']])){$this->rows[$p[':new']]=$this->rows[$p[':old']];unset($this->rows[$p[':old']]);$this->affected=1;} elseif(isset($p[':id'],$this->rows[$p[':id']])){$this->rows[$p[':id']]['seen']=$p[':seen'];$this->affected=1;} return true; }
    public function rowCount():int{return $this->affected;}
}
require 'includes/classes/Session.class.php';
require 'includes/classes/security/AuthGate.class.php';
$checks=[];
function ok(bool $pass,string $name):void {global $checks; if(!$pass){throw new RuntimeException('FAIL: '.$name);} $checks[]='OK: '.$name;}
try {
    $_SERVER['REMOTE_ADDR']='127.0.0.1'; $_SERVER['HTTP_X_FORWARDED_FOR']='1.2.3.4';
    $s=Session::load(); $guest=session_id();
    ok(Session::getClientIp()==='127.0.0.1','Untrusted forwarding ignored');
    ok(ini_get('session.use_strict_mode')==='1','Strict session mode');
    $cookie=session_get_cookie_params(); ok($cookie['httponly'] && $cookie['samesite']==='Lax','Cookie protections');
    $t=CsrfService::issue('login'); ok($t===CsrfService::issue('login'),'Stable form token');
    $_SERVER['REQUEST_METHOD']='POST'; $_POST=['csrfToken'=>$t];
    ok(CsrfService::checkPost('login'),'Correct scoped POST accepted');
    ok(!CsrfService::checkPost('admin'),'Wrong scope rejected');
    $_SERVER['REQUEST_METHOD']='GET'; ok(!CsrfService::checkPost('login'),'GET rejected');
    $_SERVER['REQUEST_METHOD']='POST'; $_POST=['csrfToken'=>[$t]]; ok(!CsrfService::checkPost('login'),'Array rejected');
    $_POST=['csrfToken'=>$t]; $_SESSION['csrf_v2']['login']['expires']=time()-1; ok(!CsrfService::checkPost('login'),'Expired CSRF rejected');
    $s->save(); ok(Database::get()->rows===[],'Guest has no DB authorization');
    $hash=PasswordService::hashNew('A long session password!');
    Database::get()->account=['password'=>$hash,'authlevel'=>0,'is_bot'=>0,'is_alien_npc'=>0,'bana'=>0];
    try { $s->authenticate(42,8,'stale hash',1,true); throw new LogicException('Expected stale authentication failure'); }
    catch(RuntimeException $e){ok($e->getMessage()==='Account changed before session registration.' && Database::get()->rows===[],'Stale password cannot create session');}
    Database::get()->account['authlevel']=3;
    try { $s->authenticate(42,8,$hash,1,true); throw new LogicException('Expected role rejection'); }
    catch(RuntimeException $e){ok($e->getMessage()==='Account changed before session registration.' && Database::get()->rows===[],'Remember restoration cannot authorize privileged account');}
    Database::get()->account['authlevel']=0;
    $s->authenticate(42,8,$hash,1,true); $id=session_id();
    ok($id!==$guest && $s->isValidSession() && $s->userId===42 && $s->planetId===8,'Login rotates ID and binds account');
    ok(!isset($_SESSION['csrf_v2']) && $s->adminAccess===0,'Login clears guest CSRF and admin rights');
    $s->elevateAdmin(); $adminId=session_id();
    ok($adminId!==$id && !isset(Database::get()->rows[$id]) && $s->adminAccess===1,'Admin elevation rotates and revokes old ID');
    $s->clearAdmin(); ok($s->adminAccess===0 && $s->isValidSession(),'Admin logout retains player session');
    $s->elevateAdmin(); $adminId=session_id(); unset(Database::get()->rows[$adminId]);
    ok(!$s->isValidSession(),'Revoked DB session denied');
    $s->save(); ok(Database::get()->rows===[] && session_status()===PHP_SESSION_NONE,'Save does not resurrect revoked session');
    $hash=PasswordService::hashNew('A long test password!');
    ok(AuthGate::verifyPassword('A long test password!',$hash),'Raw Argon2id verification');
    ok(!AuthGate::verifyPassword(' A long test password!',$hash),'Argon2id is not trimmed');
    $_GET=['password'=>'query password']; $_POST=['password'=>'  old & pass  '];
    ok(PasswordService::readPost('password')==='  old & pass  ','Password reader preserves POST input');
    $oldHash=password_hash('old &amp; pass',PASSWORD_BCRYPT,['cost'=>4]);
    ok(!AuthGate::verifyPassword('  old & pass  ',$oldHash),'Legacy password bridge removed');
    echo implode("\n",$checks),"\nTEST 2B SESSION PASSED\n";
} finally { foreach(glob($path.'/sessions/*') ?: [] as $f){unlink($f);} rmdir($path.'/sessions');rmdir($path); }
