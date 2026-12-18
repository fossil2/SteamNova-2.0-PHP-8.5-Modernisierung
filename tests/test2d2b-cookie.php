<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { exit(1); }
error_reporting(E_ALL);
set_error_handler(static function($n,$m,$f,$l){throw new ErrorException($m,0,$n,$f,$l);});
require 'includes/classes/security/RememberService.class.php';
function ok(bool $pass,string $label): void {if(!$pass){throw new RuntimeException('FAIL: '.$label);}echo 'OK: '.$label."\n";}
define('HTTPS',false);
$_SERVER['SERVER_ADDR']='172.18.0.2';$_SERVER['REMOTE_ADDR']='172.18.0.1';
ok(!RememberService::enabled(),'HTTP disabled by default');
define('STEAMNOVA_LOCAL_REMEMBER_HTTP',true);
ok(RememberService::enabled(),'Explicit private Docker test allowed');
$_SERVER['REMOTE_ADDR']='8.8.8.8';
ok(!RememberService::enabled(),'Public client rejected on HTTP');
$_SERVER['REMOTE_ADDR']='172.18.0.1';$_SERVER['SERVER_ADDR']='8.8.8.8';
ok(!RememberService::enabled(),'Public server rejected on HTTP');
$_SERVER['SERVER_ADDR']='172.18.0.2';$_SERVER['REMOTE_ADDR']='invalid';
ok(!RememberService::enabled(),'Invalid remote address rejected');
echo "TEST 2D2B COOKIE POLICY PASSED\n";
