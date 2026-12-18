<?php

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information,
 * please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke
 * @licence MIT
 * @version 1.8.x Koray Karakuş <koraykarakus@yahoo.com>
 * @link https://github.com/jkroepke/2Moons
 */

require_once ROOT_PATH .
    'includes/classes/security/AuthGate.class.php';

require_once ROOT_PATH .
    'includes/classes/security/RecoveryService.class.php';

class ShowLostPasswordPage extends AbstractLoginPage
{
    public static $requireModule = 0;

    public function __construct()
    {
        parent::__construct();

        $this->setWindow('light');
        $this->initTemplate();
    }

    private function de(): bool
    {
        global $LNG;

        return $LNG->getLanguage() === 'de';
    }

    private function back(): array
    {
        return [
            [
                'label' => $this->de() ? 'Zurück' : 'Back',
                'url' => 'index.php?page=lostPassword&uni='
                    . (int) Universe::current()
            ]
        ];
    }

    private function universe(): int|false
    {
        $uni = filter_var(
            $_POST['uni'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        return $uni !== false && Universe::exists($uni)
            ? $uni
            : false;
    }

    public function show(): void
    {
        $this->assign([
            'requestCsrf' => CsrfService::issue('recovery_request'),
            'redeemCsrf' => CsrfService::issue('recovery_redeem')
        ]);

        $this->display('page.lostPassword.default.tpl');
    }

    /**
     * Request password recovery.
     */
    public function send(): void
    {
        // CSRF protection.
        if (!CsrfService::checkPost('recovery_request')) {
            $this->printMessage(
                AuthGate::text('csrf'),
                $this->back()
            );

            return;
        }

        $uni = $this->universe();
        $name = $_POST['username'] ?? null;
        $email = $_POST['email'] ?? null;
        $de = $this->de();

        // Validate submitted data.
        if (
            $uni === false
            || !is_string($name)
            || strlen($name) > 100
            || trim($name) === ''
            || !preg_match('//u', $name)
            || !is_string($email)
            || strlen($email) > 64
            || filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            ) === false
        ) {
            $this->printMessage(
                $de
                    ? 'Bitte prüfe deine Eingaben.'
                    : 'Please check your input.',
                $this->back()
            );

            return;
        }

        $name = trim($name);

        try {
            // Rate limiting.
            $allowed = RateLimiter::allow(
                'recovery_request',
                $uni . ':' . strtolower($name),
                Session::getClientIp()
            );

            if (!$allowed) {
                $this->printMessage(
                    AuthGate::text('limit'),
                    $this->back()
                );

                return;
            }

            // Check mail configuration.
            $mailActive = (bool) Config::get($uni)->mail_active;

            if ($mailActive) {
                $result = RecoveryService::issue(
                    $uni,
                    $name,
                    $email
                );

                if ($result !== null) {
                    try {
                        require_once ROOT_PATH .
                            'includes/classes/Mail.class.php';

                        $subject = $de
                            ? 'SteamNova – Passwort zurücksetzen'
                            : 'SteamNova – Reset password';

                        $message = $de
                            ? 'Öffne „Passwort vergessen“ auf SteamNova und wähle Universum '
                            : 'Open "Forgot password" on SteamNova and choose universe ';

                        $message .= $uni;

                        $message .= $de
                            ? ". Dein Einmalcode ist 30 Minuten gültig. Wenn du dies nicht angefordert hast, ignoriere die E-Mail.\n\n"
                            : ". Your one-time code is valid for 30 minutes. If you did not request this, ignore this email.\n\n";

                        $message .= $result['code'];

                        Mail::send(
                            $result['email'],
                            $result['name'],
                            $subject,
                            $message
                        );

                    } catch (Throwable $e) {
                        // Cancel the code if mail delivery fails.
                        RecoveryService::cancel(
                            $result['id'],
                            $result['code']
                        );

                        error_log(
                            '[Recovery mail] ' .
                            get_class($e)
                        );
                    }
                }
            }

        } catch (Throwable $e) {
            error_log(
                '[Recovery request] ' .
                get_class($e)
            );
        }

        // Do not disclose whether an account exists.
        $this->printMessage(
            $de
                ? 'Wenn das Spielerkonto berechtigt ist, wurde ein Wiederherstellungscode angefordert. Prüfe dein Postfach.'
                : 'If the player account is eligible, a recovery code has been requested. Check your inbox.',
            $this->back()
        );
    }

    /**
     * Confirm password recovery.
     */
    public function confirm(): void
    {
        // CSRF protection.
        if (!CsrfService::checkPost('recovery_redeem')) {
            $this->printMessage(
                AuthGate::text('csrf'),
                $this->back()
            );

            return;
        }

        $uni = $this->universe();
        $code = $_POST['code'] ?? null;
        $pw = PasswordService::readPost('password');
        $de = $this->de();

        // Validate token and new password.
        if (
            $uni === false
            || !TokenService::isValid($code)
            || PasswordService::validateNew($pw) !== null
            || $pw !== PasswordService::readPost('password2')
        ) {
            $this->printMessage(
                $de
                    ? 'Bitte prüfe Code und Passwörter (15–128 Zeichen, identisch).'
                    : 'Check code and passwords (15–128 characters, identical).',
                $this->back()
            );

            return;
        }

        try {
            // Rate limiting.
            if (!RateLimiter::allow(
                'recovery_redeem',
                '',
                Session::getClientIp()
            )) {
                $this->printMessage(
                    AuthGate::text('limit'),
                    $this->back()
                );

                return;
            }

            // Redeem token and update password.
            $ok = RecoveryService::redeem(
                $uni,
                $code,
                $pw
            );

        } catch (Throwable $e) {
            error_log(
                '[Recovery redeem] ' .
                get_class($e)
            );

            $this->printMessage(
                AuthGate::text('server'),
                $this->back()
            );

            return;
        }

        if (!$ok) {
            $this->printMessage(
                $de
                    ? 'Code ungültig oder abgelaufen.'
                    : 'Code invalid or expired.',
                $this->back()
            );

            return;
        }

        $this->printMessage(
            $de
                ? 'Passwort geändert. Alle bisherigen Anmeldungen dieses Kontos wurden widerrufen.'
                : 'Password changed. All previous authorizations of this account have been revoked.',
            [
                [
                    'label' => $de ? 'Anmelden' : 'Sign in',
                    'url' => 'index.php?uni=' . $uni
                ]
            ]
        );
    }
}