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
/** Old insecure recovery removed. Only a safe unavailable response until the replacement ships. */
class ShowLostPasswordPage extends AbstractLoginPage
{
    public static $requireModule = 0;
    public function __construct() { parent::__construct(); }
    public function show(): void { $this->unavailable(); }
    public function send(): void { $this->unavailable(); }
    public function newPassword(): void { $this->unavailable(); }
    private function unavailable(): void
    {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo AuthGate::text('unavailable');
        exit;
    }
}
