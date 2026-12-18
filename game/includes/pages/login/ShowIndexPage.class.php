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
class ShowIndexPage extends AbstractLoginPage
{
    public function __construct() { parent::__construct(); $this->setWindow('light'); }
    public function show(): void
    {
        global $LNG, $config;
        $referralID = HTTP::_GP('ref', 0);
        if ($referralID > 0) { $this->redirectTo('index.php?page=register&referralID=' . $referralID); }
        // Restore only on an ordinary login-page GET; never on admin or POST.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_COOKIE[RememberService::COOKIE])) {
            $session = Session::load();
            if (!$session->isValidSession()) {
                try {
                    $auth = RememberService::enabled() && RateLimiter::allow('remember','',Session::getClientIp())
                        ? RememberService::rotate($_COOKIE[RememberService::COOKIE]) : null;
                    if ($auth !== null) {
                        try {
                            $session->authenticate($auth['id'],$auth['planet'],$auth['hash'],$auth['uni'],true);
                            RememberService::setCookie($auth);
                        } catch (Throwable $e) {
                            RememberService::revoke($auth['token']);
                            throw $e;
                        }
                        $this->redirectTo('game.php');
                    }
                    RememberService::forgetBrowser();
                } catch (Throwable $e) {
                    error_log('[Remember restore] '.get_class($e));
                    try { RememberService::forgetBrowser(); } catch (Throwable $ignored) { error_log('[Remember cleanup] '.get_class($ignored)); }
                }
            }
        }
        $code = HTTP::_GP('code', 0);
        $this->assign([
            'code' => $LNG['login_error_' . $code] ?? false,
            'use_recaptcha_on_login' => $config->use_recaptcha_on_login,
            'csrfToken' => CsrfService::issue('login'),
            'rememberEnabled' => RememberService::enabled(),
        ]);
        // Clear legacy cookie on the old default root path as well as current path.
        if (isset($_COOKIE['remember_me'])) {
            foreach (array_unique(['/', HTTP_ROOT]) as $path) {
                setcookie('remember_me', '', ['expires' => time()-3600, 'path' => $path, 'httponly' => true, 'secure' => HTTPS, 'samesite' => 'Lax']);
            }
        }
        $this->display('page.index.default.tpl');
    }
}
