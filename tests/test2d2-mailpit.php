<?php
declare(strict_types=1);
// Real SMTP smoke test, deliberately fixed to the local Mailpit service.
if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_MAIL') !== '1') { throw new RuntimeException('Local mail test not enabled.'); }
define('ROOT_PATH',getcwd().'/');
final class Config {
    public static function get(): object {
        return (object)['mail_active'=>1,'mail_use'=>2,'smtp_host'=>'mailpit','smtp_port'=>1025,'smtp_ssl'=>'','smtp_user'=>'','smtp_pass'=>'','smtp_sendmail'=>'steamnova@example.test','game_name'=>'SteamNova Test'];
    }
}
require ROOT_PATH.'includes/classes/Mail.class.php';
Mail::send('test@example.test','SteamNova Test','SteamNova 2D2 SMTP-Test','Lokaler Mailpit-Test – keine echten Zugangsdaten.');
echo 'PHPMailer '.\PHPMailer\PHPMailer\PHPMailer::VERSION.PHP_EOL;
echo "TEST 2D2 MAILPIT SENT – check local inbox\n";
