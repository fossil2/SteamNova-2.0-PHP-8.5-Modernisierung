<?php
/**
 * SteamNova mail adapter. Based on 2Moons by Jan-Otto Kröpke (2009–2016)
 * and Koray Karakuş (1.8.x), MIT license; see project LICENSE.
 * PHPMailer is distributed with the project for FTP installations.
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class Mail
{
    public static function send(string $mailTarget, string $mailTargetName, string $mailSubject, #[SensitiveParameter] string $mailContent): void
    {
        self::deliver($mailTarget, $mailTargetName, $mailSubject, $mailContent, false);
    }

    public static function multiSend(array $mailTargets, string $mailSubject, #[SensitiveParameter] ?string $mailContent = null): void
    {
        foreach ($mailTargets as $address => $data) {
            self::deliver((string) $address, (string) $data['username'], $mailSubject, (string) ($data['body'] ?? $mailContent ?? ''), true);
        }
    }

    private static function deliver(string $address, string $name, string $subject, #[SensitiveParameter] string $body, bool $html): void
    {
        try {
            $mail = self::getMailObject();
            $mail->Subject = $subject;
            $mail->isHTML($html);
            $mail->Body = $body;
            if ($html) {
                // Do not use msgHTML(): no automatic local-file embedding.
                $mail->AltBody = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            if (!$mail->addAddress($address, $name) || !$mail->send()) {
                throw new RuntimeException('Message rejected.');
            }
        } catch (Throwable $e) {
            // Never disclose SMTP credentials, addresses, message bodies or activation codes.
            error_log('[Mail delivery] ' . get_class($e));
            throw new RuntimeException('Mail delivery failed.');
        }
    }

    private static function getMailObject(): PHPMailer
    {
        $config = Config::get();
        if ((int) $config->mail_active !== 1) {
            throw new RuntimeException('Mail is disabled.');
        }
        $library = ROOT_PATH . 'includes/libs/phpmailer/src/';
        foreach (['Exception', 'PHPMailer', 'SMTP'] as $class) {
            $file = $library . $class . '.php';
            if (!is_file($file)) {
                throw new RuntimeException('PHPMailer installation missing.');
            }
            require_once $file;
        }
        $mail = new PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 10;
        $mail->SMTPDebug = 0;
        $mail->setFrom((string) $config->smtp_sendmail, (string) $config->game_name);
        $mode = (int) $config->mail_use;
        if ($mode === 0) {
            $mail->isMail();
            return $mail;
        }
        if ($mode !== 2) {
            throw new RuntimeException('Unsupported mail transport.');
        }
        $host = (string) $config->smtp_host;
        $port = (int) $config->smtp_port;
        $security = (string) $config->smtp_ssl;
        $username = (string) $config->smtp_user;
        $password = (string) $config->smtp_pass;
        // Accept a single hostname/IP, never PHPMailer host-list or scheme syntax.
        if ($port < 1 || $port > 65535 || !preg_match('/\A[a-zA-Z0-9.-]+\z/D', $host)) {
            throw new RuntimeException('Invalid SMTP configuration.');
        }
        $local = $host === 'mailpit' && $port === 1025 && $username === '' && $password === '';
        if (!in_array($security, ['tls', 'ssl'], true) && !($security === '' && $local)) {
            throw new RuntimeException('SMTP requires TLS; only unauthenticated local Mailpit is exempt.');
        }
        if (($username === '') !== ($password === '')) {
            throw new RuntimeException('Incomplete SMTP credentials.');
        }
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPSecure = $security;
        $mail->SMTPAutoTLS = !($local && $security === '');
        $mail->SMTPAuth = $username !== '';
        $mail->Username = $username;
        $mail->Password = $password;
        return $mail;
    }
}
