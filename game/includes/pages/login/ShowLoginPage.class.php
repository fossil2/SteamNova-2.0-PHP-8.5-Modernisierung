<?php

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.x Koray Karakuş <koraykarakus@yahoo.com>
 * @link https://github.com/jkroepke/2Moons
 */

require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
require_once ROOT_PATH . 'includes/classes/security/RememberService.class.php';
require_once ROOT_PATH . 'includes/classes/security/BanService.class.php';

class ShowLoginPage extends AbstractLoginPage
{
    public static $requireModule = 0;
    public function __construct() { parent::__construct(); }

    public function validate(): void
    {
        global $LNG;
        if (!CsrfService::checkPost('login')) {
            $this->sendJSON(['status' => 'fail', AuthGate::text('csrf')]);
        }
        $identifier = $_POST['userEmail'] ?? null;
        $password = PasswordService::readPost('password');
        $universe = filter_var($_POST['universe'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($identifier) || strlen($identifier) > 254 || !preg_match('//u', $identifier)
            || trim($identifier) === '' || $password === null || $universe === false || !Universe::exists($universe)) {
            $this->sendJSON(['status' => 'fail', AuthGate::text('credentials')]);
        }
        $identifier = trim($identifier);
        try {
            if (!RateLimiter::allow('login', $universe . ':' . strtolower($identifier), Session::getClientIp())) {
                $this->sendJSON(['status' => 'fail', AuthGate::text('limit')]);
            }
            $config = Config::get($universe);
            if ($config->capaktiv && $config->use_recaptcha_on_login) {
                require_once ROOT_PATH . 'includes/libs/reCAPTCHA/src/autoload.php';
                $response = $_POST['g_recaptcha_response'] ?? '';
                if (!is_string($response) || !(new \ReCaptcha\ReCaptcha($config->capprivate))->verify($response, Session::getClientIp())->isSuccess()) {
                    $this->sendJSON(['status' => 'fail', $LNG['login_error_4']]);
                }
            }
            // Fail closed on ambiguous identities; system accounts cannot log in.
            $rows = Database::get()->select('SELECT id,password,id_planet,bana,authlevel,is_bot,is_alien_npc FROM %%USERS%%
                WHERE universe = :uni AND (email = :email OR username = :name) LIMIT 2',
                [':uni' => $universe, ':email' => $identifier, ':name' => $identifier]);
            $row = count($rows) === 1 ? $rows[0] : null;
            if (!$row || (int) $row['is_bot'] !== 0 || (int) $row['is_alien_npc'] !== 0
                || !AuthGate::verifyPassword($password, $row['password'])
                || (!$config->game_disable && (int) $row['authlevel'] === AUTH_USR)) {
                $this->sendJSON(['status' => 'fail', AuthGate::text('credentials')]);
            }
            if ((int)$row['bana'] !== 0 && !BanService::expire((int)$row['id'], $universe)) {
                $this->sendJSON(['status' => 'fail', AuthGate::text('credentials')]);
            }
            RememberService::forgetBrowser();
            Session::load()->authenticate((int) $row['id'], (int) $row['id_planet'], $row['password'], $universe);
            if (RememberService::enabled() && ($_POST['remember'] ?? null) === '1' && (int)$row['authlevel'] === AUTH_USR) {
                try {
                    $authorization = RememberService::issue((int)$row['id'], $universe, $row['password']);
                    if ($authorization !== null) { RememberService::setCookie($authorization); }
                } catch (Throwable $e) { error_log('[Remember issue] '.get_class($e)); }
            }
            $this->sendJSON(['status' => 'redirect']);
        } catch (Throwable $e) {
            error_log('[Auth login] ' . get_class($e));
            $this->sendJSON(['status' => 'fail', AuthGate::text('server')]);
        }
    }
}
