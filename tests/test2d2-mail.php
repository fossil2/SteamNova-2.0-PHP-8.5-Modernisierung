<?php
declare(strict_types=1);
// Isolated adapter tests. No real network, database or credentials.
namespace PHPMailer\PHPMailer {
    final class PHPMailer {
        public static array $sent = [];
        public static bool $fail = false;
        public string $CharSet='', $Subject='', $Body='', $AltBody='', $Host='', $SMTPSecure='', $Username='', $Password='', $transport='', $from='', $address='';
        public int $Timeout=0, $SMTPDebug=0, $Port=0;
        public bool $SMTPAutoTLS=true, $SMTPAuth=false, $html=false;
        public function __construct(bool $exceptions) {}
        public function setFrom(string $address, string $name): bool { $this->from=$address; return true; }
        public function isMail(): void { $this->transport='mail'; }
        public function isSMTP(): void { $this->transport='smtp'; }
        public function isHTML(bool $value): void { $this->html=$value; }
        public function addAddress(string $address, string $name): bool { $this->address=$address; return true; }
        public function send(): bool { if(self::$fail){return false;} self::$sent[]=clone $this; return true; }
    }
}
namespace {
    use PHPMailer\PHPMailer\PHPMailer;
    final class Config {
        public static object $values;
        public static function get(): object { return self::$values; }
    }
    function ok(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
        echo 'OK: ' . $message . PHP_EOL;
    }
    function rejects(): bool {
        try { Mail::send('recipient@example.test','Tester','Test','body'); }
        catch (RuntimeException $e) { return $e->getMessage()==='Mail delivery failed.'; }
        return false;
    }
    $root = sys_get_temp_dir() . '/steamnova-mail-test-' . bin2hex(random_bytes(8));
    $library = $root . '/includes/libs/phpmailer/src';
    mkdir($library, 0700, true);
    foreach (['Exception','PHPMailer','SMTP'] as $name) { file_put_contents($library.'/'.$name.'.php', '<?php'); }
    define('ROOT_PATH',$root.'/');
    // Run from /var/www/html in Docker or from the game directory.
    require getcwd().'/includes/classes/Mail.class.php';
    Config::$values=(object)['mail_active'=>1,'mail_use'=>2,'smtp_host'=>'mailpit','smtp_port'=>1025,'smtp_ssl'=>'','smtp_user'=>'','smtp_pass'=>'','smtp_sendmail'=>'steamnova@example.test','game_name'=>'SteamNova'];
    try {
        Mail::send('recipient@example.test','Tester','Aktivierung','Code äöü');
        $mail=PHPMailer::$sent[0];
        ok($mail->transport==='smtp' && $mail->Host==='mailpit' && $mail->Port===1025,'Local Mailpit transport');
        ok(!$mail->SMTPAuth && !$mail->SMTPAutoTLS,'Local Mailpit has no credentials or TLS negotiation');
        ok(!$mail->html && $mail->Body==='Code äöü' && $mail->CharSet==='UTF-8','Activation mail is UTF-8 plain text');
        ok($mail->Timeout===10 && $mail->SMTPDebug===0,'Bounded timeout and SMTP debugging disabled');
        Config::$values->smtp_host='smtp.example.test';
        ok(rejects(),'Remote SMTP without TLS rejected');
        Config::$values->smtp_ssl='tls'; Config::$values->smtp_port=587; Config::$values->smtp_user='test'; Config::$values->smtp_pass='fake-test-password';
        Mail::send('recipient@example.test','Tester','Test','body');
        $mail=PHPMailer::$sent[1];
        ok($mail->SMTPSecure==='tls' && $mail->SMTPAuth && $mail->SMTPAutoTLS,'Remote SMTP requires TLS and uses configured auth');
        Config::$values->smtp_pass=''; ok(rejects(),'Incomplete credentials rejected');
        Config::$values->smtp_pass='fake-test-password'; Config::$values->smtp_host='smtp.example.test;other.example.test'; ok(rejects(),'SMTP host lists rejected');
        Config::$values->mail_active=0; ok(rejects(),'Disabled mail rejected');
        Config::$values->mail_active=1; Config::$values->mail_use=1; ok(rejects(),'Legacy sendmail transport rejected');
        Config::$values->mail_use=0;
        Mail::multiSend(['a@example.test'=>['username'=>'A','body'=>'<b>A</b>'],'b@example.test'=>['username'=>'B','body'=>'<b>B</b>']],'News');
        [$a,$b]=array_slice(PHPMailer::$sent,-2);
        ok($a->transport==='mail' && $a->html && $a->AltBody==='A','PHP mail HTML and text alternative preserved');
        ok($a->address==='a@example.test' && $b->address==='b@example.test' && $b->AltBody==='B','Recipient isolation');
        PHPMailer::$fail=true; ok(rejects(),'Transport error returned as generic failure');
        echo "TEST 2D2 MAIL ADAPTER PASSED (isolated)\n";
    } finally {
        foreach (glob($library.'/*.php') as $file) { unlink($file); }
        foreach ([$library,dirname($library),dirname(dirname($library)),$root.'/includes',$root] as $dir) { rmdir($dir); }
    }
}
