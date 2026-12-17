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
class ShowLoginPage extends AbstractAdminPage
{
    public function __construct()
    {
        global $USER;
        if ((int) $USER['authlevel'] === AUTH_USR) { throw new PagePermissionException('Permission error!'); }
        parent::__construct();
        $this->setWindow('login');
    }
    public function show(): void
    {
        global $USER, $config;
        if (Session::load()->adminAccess === 1) { $this->redirectTo('admin.php?page=overview'); }
        $this->assign([
            'bodyclass' => 'standalone', 'username' => $USER['username'],
            'recaptchaEnable' => $config->capaktiv, 'use_recaptcha_on_admin_login' => $config->use_recaptcha_on_admin_login,
            'recaptchaPublicKey' => $config->cappublic, 'csrfToken' => CsrfService::issue('admin'),
        ]);
        $this->display('page.login.default.tpl');
    }
    public function validate(): void
    {
        global $USER, $LNG, $config;
        if (!CsrfService::checkPost('admin')) { $this->sendJSON(['status'=>'fail', AuthGate::text('csrf')]); }
        try {
            if (!RateLimiter::allow('admin', (string) $USER['id'], Session::getClientIp())) {
                $this->sendJSON(['status'=>'fail', AuthGate::text('limit')]);
            }
            if ($config->capaktiv && $config->use_recaptcha_on_admin_login) {
                require_once ROOT_PATH . 'includes/libs/reCAPTCHA/src/autoload.php';
                $response = $_POST['g_recaptcha_response'] ?? '';
                if (!is_string($response) || !(new \ReCaptcha\ReCaptcha($config->capprivate))->verify($response, Session::getClientIp())->isSuccess()) {
                    $this->sendJSON(['status'=>'fail', $LNG['adm_login_recaptcha_false']]);
                }
            }
            if (!AuthGate::verifyPassword(PasswordService::readPost('password'), $USER['password'])) {
                $this->sendJSON(['status'=>'fail', AuthGate::text('credentials')]);
            }
            Session::load()->elevateAdmin();
            $this->sendJSON(['status'=>'redirect']);
        } catch (Throwable $e) {
            error_log('[Auth admin] ' . get_class($e));
            $this->sendJSON(['status'=>'fail', AuthGate::text('server')]);
        }
    }
}
