<?php
declare(strict_types=1);
// Isolated service-flow tests using an in-memory database double. No live data or mail.
if (PHP_SAPI !== 'cli') { exit(1); }
error_reporting(E_ALL);
set_error_handler(static function($n,$m,$f,$l){throw new ErrorException($m,0,$n,$f,$l);});
define('TIMESTAMP',time());
final class Database {
    private static ?self $db=null;
    public array $users=[], $pending=[], $sessions=[], $remember=[], $reset=[], $emailChange=[];
    private int $affectedRows=0;
    public int $seq=0;
    public static function get():self {return self::$db ??=new self();}
    public function transaction(callable $fn):mixed {
        $old=[$this->users,$this->pending,$this->sessions,$this->remember,$this->reset,$this->emailChange,$this->seq];
        try { $res=$fn($this); if($res===false){throw new RuntimeException('false result');} return $res; }
        catch(Throwable $e){[$this->users,$this->pending,$this->sessions,$this->remember,$this->reset,$this->emailChange,$this->seq]=$old;throw $e;}
    }
    public function selectSingle(string $sql,array $p):mixed {
        if(str_contains($sql,'%%CONFIG%%')){return ['uni'=>$p[':uni']];}
        if(str_contains($sql,'%%USERS_VALID%%')){
            foreach($this->pending as $r){
                if($r['universe']!==$p[':uni']){continue;}
                if(isset($p[':digest'])){if($r['validationKey']===$p[':digest'] && $r['date']>$p[':cutoff']){return $r;}}
                elseif($r['userName']===$p[':name'] || $r['email']===$p[':email']){return $r;}
            }
            return false;
        }
        if(str_contains($sql,'%%USERS%%')){
            foreach($this->users as $r){
                if($r['universe']!==$p[':uni']){continue;}
                if(isset($p[':id'])){if($r['id']===$p[':id']){return $r;}}
                elseif($r['userName']===$p[':name'] || $r['email']===$p[':email']){return $r;}
            }
            return false;
        }
        throw new RuntimeException('Unexpected select');
    }
    public function insert(string $sql,array $p):bool {
        if(!str_contains($sql,'%%USERS_VALID%%')){throw new RuntimeException('Unexpected insert');}
        $id=++$this->seq;
        $this->pending[$id]=['validationID'=>$id,'validationKey'=>$p[':digest'],'password'=>$p[':hash'],'userName'=>$p[':name'],'email'=>$p[':email'],'date'=>$p[':date'],'universe'=>$p[':uni'],'language'=>$p[':lang'],'referralID'=>$p[':ref']];
        return true;
    }
    public function lastInsertId():int{return $this->seq;}
    public function delete(string $sql,array $p):bool {
        if(str_contains($sql,'%%USERS_VALID%%')){
            foreach($this->pending as $id=>$r){
                if(isset($p[':cutoff']) && $r['universe']===$p[':uni'] && $r['date']<=$p[':cutoff']){unset($this->pending[$id]);}
                elseif(isset($p[':digest'],$p[':id']) && $id===$p[':id'] && $r['validationKey']===$p[':digest'] && (!isset($p[':uni']) || $r['universe']===$p[':uni'])){unset($this->pending[$id]);}
            }
        } elseif(str_contains($sql,'%%SESSION%%')){unset($this->sessions[$p[':id']]);}
        elseif(str_contains($sql,'%%REMEMBER_ME%%')){unset($this->remember[$p[':id']]);}
        elseif(str_contains($sql,'%%LOSTPASSWORD%%')){unset($this->reset[$p[':id']]);}
        elseif(str_contains($sql,'%%EMAIL_CHANGE%%')){unset($this->emailChange[$p[':id']]);}
        else{throw new RuntimeException('Unexpected delete');}
        return true;
    }
    public function update(string $sql,array $p):bool {
        $this->affectedRows=0;
        if(isset($p[':hash'])){
            $id=$p[':id'];
            $row=$this->users[$id]??null;
            if($row && $row['universe']===$p[':uni'] && $row['password']!==$p[':hash']){
                $this->users[$id]['password']=$p[':hash'];
                $this->affectedRows=1;
            }
            return true;
        }
        if(isset($p[':ref'])){return true;}
        throw new RuntimeException('Unexpected update');
    }
    public function rowCount():int{return $this->affectedRows;}
}
final class Session {public static function getClientIp():string{return '127.0.0.1';}}
final class Config {public static function get(int $uni):object{return (object)['game_name'=>'Test'];}}
final class PlayerUtil {
    public static bool $fail=false;
    public static function createPlayer($uni,$name,$hash,$email,$lang):array {
        $db=Database::get();$id=++$db->seq;
        $db->users[$id]=['id'=>$id,'universe'=>$uni,'userName'=>$name,'email'=>$email,'password'=>$hash,'is_bot'=>0,'is_alien_npc'=>0];
        if(self::$fail){throw new RuntimeException('Simulated home planet failure');}
        return [$id,$id+100];
    }
    public static function sendMessage(...$args):void{}
}
$LNG=['registerWelcomePMSenderName'=>'System','registerWelcomePMSubject'=>'Welcome','registerWelcomePMText'=>'%s %d'];
require 'includes/classes/security/RegistrationService.class.php';
require 'includes/classes/security/AccountPasswordService.class.php';
function ok(bool $pass,string $label):void{if(!$pass){throw new RuntimeException('FAIL: '.$label);}echo 'OK: '.$label."\n";}
$db=Database::get();$pw='  New Unicode Ü & password!  ';
ok(RegistrationService::validEmail('tester@example.invalid') && !RegistrationService::validEmail('not an email') && !RegistrationService::validEmail([]),'Email input validated');
$direct=RegistrationService::register(1,'Direct','direct@example.invalid',$pw,'de',0,false);
$id=$direct['account'][0];
ok(count($db->users)===1 && $db->pending===[] && PasswordService::verify($pw,$db->users[$id]['password']),'Direct registration creates Argon2id account');
ok(isset(RegistrationService::register(1,'Direct','other@example.invalid',$pw,'de',0,false)['duplicate']),'Duplicate username rejected');
ok(isset(RegistrationService::register(1,'Other','direct@example.invalid',$pw,'de',0,false)['duplicate']),'Duplicate email rejected');
$pending=RegistrationService::register(1,'Pending','pending@example.invalid',$pw,'de',0,true);
$row=$db->pending[$pending['id']];
ok(count($db->users)===1 && TokenService::verify($pending['code'],$row['validationKey']) && $pending['code']!==$row['validationKey'],'Pending registration stores only digest');
ok(!RegistrationService::activate(2,$pending['code']) && !RegistrationService::activate(1,TokenService::generate()),'Wrong universe and wrong code rejected');
ok(RegistrationService::activate(1,$pending['code']) && count($db->users)===2 && $db->pending===[],'Activation creates account and consumes code');
ok(!RegistrationService::activate(1,$pending['code']),'Replay rejected');
$expired=RegistrationService::register(1,'Expired','expired@example.invalid',$pw,'de',0,true);$db->pending[$expired['id']]['date']=time()-RegistrationService::TTL;
ok(!RegistrationService::activate(1,$expired['code']) && $db->pending===[],'Expired code rejected and cleaned');
$cancel=RegistrationService::register(1,'Cancel','cancel@example.invalid',$pw,'de',0,true);RegistrationService::cancel(1,$cancel['id'],$cancel['code']);
ok($db->pending===[],'Mail failure cleanup removes matching pending entry');
$retry=RegistrationService::register(1,'Retry','retry@example.invalid',$pw,'de',0,true);PlayerUtil::$fail=true;
try {RegistrationService::activate(1,$retry['code']);throw new LogicException('Expected activation failure');}catch(RuntimeException $e){ok($e->getMessage()==='Simulated home planet failure' && count($db->users)===2 && isset($db->pending[$retry['id']]),'Activation failure rolls back account and retains pending code');}
PlayerUtil::$fail=false;
ok(RegistrationService::activate(1,$retry['code']),'Activation succeeds after rollback');
$db->sessions[$id]=true;$db->remember[$id]=true;$db->reset[$id]=true;$db->emailChange[$id]=true;$old=$db->users[$id]['password'];$new='A different test password!';
AccountPasswordService::replace($id,1,$new,$old);
ok(PasswordService::verify($new,$db->users[$id]['password']) && !PasswordService::verify($pw,$db->users[$id]['password']),'Password change uses Argon2id and invalidates previous password');
ok($db->sessions===[] && $db->remember===[] && $db->reset===[] && $db->emailChange===[],'Password change revokes sessions, remember tokens, recovery and pending email change');
try {AccountPasswordService::replace($id,1,$pw,$old);throw new LogicException('Expected concurrent hash rejection');}catch(RuntimeException $e){ok(PasswordService::verify($new,$db->users[$id]['password']),'Stale password change rejected');}
$db->users[$id]['is_bot']=1;
try {AccountPasswordService::replace($id,1,$pw);throw new LogicException('Expected bot rejection');}catch(RuntimeException $e){ok(PasswordService::verify($new,$db->users[$id]['password']),'System account cannot receive a password');}
echo "TEST 2C REGISTRATION PASSED (isolated service tests)\n";
