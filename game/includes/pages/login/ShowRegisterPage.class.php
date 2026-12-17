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
require_once ROOT_PATH . 'includes/classes/security/RegistrationService.class.php';

class ShowRegisterPage extends AbstractLoginPage
{
	function __construct()
	{
		parent::__construct();
		$this->setWindow('light');
	}

	function show()
	{
		global $LNG, $config;
		$referralData	= array('id' => 0, 'name' => '');
		$accountName	= "";

		$referralID = HTTP::_GP('referralID', 0);

		if($config->ref_active == 1 && !empty($referralID))
		{
			$db = Database::get();

			$sql = "SELECT username FROM %%USERS%% WHERE id = :referralID AND universe = :universe;";
			$referralAccountName = $db->selectSingle($sql, array(
				':referralID'	=> $referralID,
				':universe'		=> Universe::current()
			), 'username');

			if(!empty($referralAccountName))
			{
				$referralData	= array('id' => $referralID, 'name' => $referralAccountName);
			}
		}

		$this->assign(array(
			'use_recaptcha_on_register' => $config->use_recaptcha_on_register,
			'referralData'		=> $referralData,
			'accountName'		=> $accountName,
			'registerPasswordDesc'	=> AuthGate::passwordPolicy(),
			'registerRulesDesc'	=> sprintf($LNG['registerRulesDesc'], '<a href="index.php?page=rules">'.$LNG['menu_rules'].'</a>'),
			'csrfToken' => $this->generateCSRFToken(),
		));

		$this->display('page.register.default.tpl');
	}

    public function send(): void
    {
        global $LNG;
        if (!CsrfService::checkPost('register')) {
            $this->sendJSON(['status'=>'fail',AuthGate::text('csrf')]);
        }
        $uni = filter_var($_POST['uni'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($uni === false || !Universe::exists($uni) || $uni !== (int)Universe::current()) {
            $this->sendJSON(['status'=>'fail',AuthGate::text('csrf')]);
        }
        $config = Config::get($uni);
        $name = $_POST['userName'] ?? null;
        $email = $_POST['email'] ?? null;
        $lang = $_POST['language'] ?? null;
        $password = PasswordService::readPost('password');
        $confirmation = PasswordService::readPost('password2');
        if (!$config->game_disable || $config->reg_closed) { $this->sendJSON(['status'=>'fail',$LNG['registerErrorUniClosed']]); }
        try {
            if (!RateLimiter::allow('register','',Session::getClientIp())) { $this->sendJSON(['status'=>'fail',AuthGate::text('limit')]); }
            if (!is_string($name) || !PlayerUtil::isNameValid($name) || trim($name) !== $name) { $this->sendJSON(['status'=>'fail',$LNG['registerErrorUsernameChar']]); }
            if (!RegistrationService::validEmail($email)) { $this->sendJSON(['status'=>'fail',$LNG['registerErrorMailInvalid']]); }
            if (PasswordService::validateNew($password) !== null || $password !== $confirmation) { $this->sendJSON(['status'=>'fail',AuthGate::passwordPolicy() . ' ' . ($LNG->getLanguage()==='de' ? 'Beide Eingaben müssen identisch sein.' : 'Both entries must match.')]); }
            if (($_POST['rules'] ?? null) !== 'true') { $this->sendJSON(['status'=>'fail',$LNG['registerErrorRules']]); }
            if (!is_string($lang) || !array_key_exists($lang,Language::getAllowedLangs(false))) { $lang=$LNG->getLanguage(); }
            if ($config->capaktiv && $config->use_recaptcha_on_register) {
                require_once ROOT_PATH . 'includes/libs/reCAPTCHA/src/autoload.php';
                $response=$_POST['g-recaptcha-response'] ?? '';
                if (!is_string($response) || !(new \ReCaptcha\ReCaptcha($config->capprivate))->verify($response,Session::getClientIp())->isSuccess()) { $this->sendJSON(['status'=>'fail',$LNG['registerErrorCaptcha']]); }
            }
            $ref=filter_var($_POST['referralID'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $result=RegistrationService::register($uni,$name,$email,$password,$lang,$config->ref_active && $ref!==false ? $ref : 0,(bool)$config->user_valid);
            if (isset($result['duplicate'])) { $this->sendJSON(['status'=>'fail',$LNG->getLanguage()==='de' ? 'Benutzername oder E-Mail bereits vergeben.' : 'Username or email is already in use.']); }
            if (isset($result['account'])) {
                Session::load()->authenticate(...$result['account']);
                $this->sendJSON(['status'=>'redirect','url'=>'game.php']);
            }
            try {
                require_once ROOT_PATH . 'includes/classes/Mail.class.php';
                $de=$LNG->getLanguage()==='de';
                $subject=$de?'SteamNova – Konto bestätigen':'SteamNova – Confirm your account';
                $message=($de?'Öffne die Kontoaktivierung auf der SteamNova-Registrierungsseite. Wähle Universum ':'Open account activation from the SteamNova registration page. Choose universe ') . $uni . ($de?". Dein einmaliger Code (24 Stunden gültig):\n\n":". Your one-time code (valid for 24 hours):\n\n") . $result['code'];
                Mail::send($email,$name,$subject,$message);
            } catch (Throwable $e) {
                RegistrationService::cancel($uni,$result['id'],$result['code']);
                error_log('[Registration mail] '.get_class($e));
                $this->sendJSON(['status'=>'fail',$LNG['registerErrorMailSend']]);
            }
            $this->sendJSON(['status'=>'redirect','url'=>'index.php?page=verify&uni='.$uni]);
        } catch (Throwable $e) {
            error_log('[Registration] '.get_class($e));
            $this->sendJSON(['status'=>'fail',AuthGate::text('server')]);
        }
    }
}
