<?php
declare(strict_types=1);
// Read-only checks on the explicitly named local test DB.
if(PHP_SAPI!=='cli'||getenv('STEAMNOVA_TEST_DB')!=='1'){exit(1);}
error_reporting(E_ALL);
require 'includes/classes/Database.class.php';
$db=Database::get();$pdo=$db->getHandle();
function ok(bool $pass,string $label):void{if(!$pass){throw new RuntimeException('FAIL: '.$label);}echo 'OK: '.$label."\n";}
ok(in_array($pdo->query('SELECT DATABASE()')->fetchColumn(),['steamnova_test2c','steamnova_test1'],true),'Local test database selected');
ok((int)$db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%',[],'dbVersion')>=14,'Database version >= 14');
$prefix=$db->getDbTableNames();$map=array_combine($prefix['keys'],$prefix['names']);$users=$map['%%USERS%%'];$pending=$map['%%USERS_VALID%%'];$config=$map['%%CONFIG%%'];
$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?) AND COLUMN_NAME IN (\'user_secret_question_id\',\'user_secret_question_answer\',\'recover_password_with_secret_question\',\'password_recover_type\')');$q->execute([$users,$pending,$config]);ok((int)$q->fetchColumn()===0,'Old security-question columns removed');
$q=$pdo->prepare('SELECT CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=\'validationKey\'');$q->execute([$pending]);$r=$q->fetch(PDO::FETCH_ASSOC);ok($r && (int)$r['CHARACTER_MAXIMUM_LENGTH']===64 && $r['COLLATION_NAME']==='ascii_bin','Activation digest width and binary comparison');
$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=\'activation_digest\' AND NON_UNIQUE=0');$q->execute([$pending]);ok((int)$q->fetchColumn()===1,'Activation digest uniquely indexed');
$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?) AND COLUMN_NAME=\'password\' AND CHARACTER_MAXIMUM_LENGTH>=255');$q->execute([$users,$pending]);ok((int)$q->fetchColumn()===2,'Password hash columns ready');
$all=$db->selectSingle('SELECT COUNT(*) AS n FROM %%USERS%% WHERE is_bot=0 AND is_alien_npc=0',[],'n');
$argon=$db->selectSingle('SELECT COUNT(*) AS n FROM %%USERS%% WHERE is_bot=0 AND is_alien_npc=0 AND password LIKE :prefix',[':prefix'=>'$argon2id$%'],'n');
ok((int)$all>0 && (int)$all===(int)$argon,'All interactive accounts use Argon2id');
$sys=$db->selectSingle("SELECT COUNT(*) AS n FROM %%USERS%% WHERE (is_bot=1 OR is_alien_npc=1) AND password<>''",[],'n');ok((int)$sys===0,'System accounts have no usable password');
$engine=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB'")->fetchColumn();ok((int)$engine===0,'All test tables use InnoDB');
echo "TEST 2C DATABASE PASSED\n";
