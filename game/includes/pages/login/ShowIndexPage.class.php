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
class ShowIndexPage extends AbstractLoginPage
{
    public function __construct() { parent::__construct(); $this->setWindow('light'); }
    public function show(): void
    {
        global $LNG, $config;
        $referralID = HTTP::_GP('ref', 0);
        if ($referralID > 0) { $this->redirectTo('index.php?page=register&referralID=' . $referralID); }
        $code = HTTP::_GP('code', 0);
        $this->assign([
            'code' => $LNG['login_error_' . $code] ?? false,
            'use_recaptcha_on_login' => $config->use_recaptcha_on_login,
            'csrfToken' => CsrfService::issue('login'),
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
