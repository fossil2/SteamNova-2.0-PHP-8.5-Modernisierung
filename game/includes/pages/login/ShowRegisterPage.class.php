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
			'registerPasswordDesc'	=> sprintf($LNG['registerPasswordDesc'], 6),
			'registerRulesDesc'	=> sprintf($LNG['registerRulesDesc'], '<a href="index.php?page=rules">'.$LNG['menu_rules'].'</a>'),
			'csrfToken' => $this->generateCSRFToken(),
		));

		$this->display('page.register.default.tpl');
	}

	function send()
	{
		global $LNG, $config;
        require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
        if (!CsrfService::checkPost('register')) {
            $this->sendJSON(['status'=>'fail', AuthGate::text('csrf')]);
        }
        try {
            if (!RateLimiter::allow('register', '', Session::getClientIp())) {
                $this->sendJSON(['status'=>'fail', AuthGate::text('limit')]);
            }
        } catch (Throwable $e) {
            error_log('[Auth register] ' . get_class($e));
            $this->sendJSON(['status'=>'fail', AuthGate::text('server')]);
        }
        // _GP is a legacy scalar reader. Reject arrays before it is called.
        foreach (['userName','password','email','language','rules','secretQuestion','secretQuestionAnswer','referralID','g-recaptcha-response'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                $this->sendJSON(['status'=>'fail', AuthGate::text('credentials')]);
            }
        }

        $data = array();

		if($config->game_disable == 0 || $config->reg_closed == 1)
		{
			$data['status'] = "fail";
			$data[] = $LNG['registerErrorUniClosed'];
			$this->sendJSON($data);
			return;
		}

		$userName 		= AuthGate::legacyPost('userName', '', UTF8_SUPPORT);
		$password 		= AuthGate::legacyPost('password', '', true);
		$mailAddress 	= AuthGate::legacyPost('email', '', true);
		$language 		= AuthGate::legacyPost('language', '');
		$rulesChecked	= AuthGate::legacyPost('rules', 'false');

		$user_secret_question_id = AuthGate::legacyPost('secretQuestion', 0);
		$user_secret_question_answer = AuthGate::legacyPost('secretQuestionAnswer', '', true);
		$referralID 	= AuthGate::legacyPost('referralID', 0);

		$error 	= array();


		if (!array_key_exists($user_secret_question_id, $LNG['registerSecretQuestionArray'])) {
			$error[] = $LNG['registerSecretQuestionError_1'];
		}

		if (empty($user_secret_question_answer)) {
			$error[] = $LNG['registerSecretQuestionError_2'];
		}

		if (strlen($user_secret_question_answer) > 64) {
			$error[] = $LNG['registerSecretQuestionError_3'];
		}

		if(empty($userName)) {
			$error[]	= $LNG['registerErrorUsernameEmpty'];
		}

		if(!PlayerUtil::isNameValid($userName)) {
			$error[]	= $LNG['registerErrorUsernameChar'];
		}

		if(strlen($password) < 6) {
			$error[]	= sprintf($LNG['registerErrorPasswordLength'], 6);
		}


		if(!PlayerUtil::isMailValid($mailAddress)) {
			$error[]	= $LNG['registerErrorMailInvalid'];
		}

		if(empty($mailAddress)) {
			$error[]	= $LNG['registerErrorMailEmpty'];
		}

		if($rulesChecked == 'false') {
			$error[]	= $LNG['registerErrorRules'];
		}


		if (!empty($error)) {
			$error['status'] = 'fail';
			$this->sendJSON($error);
			return;
		}

		$db = Database::get();

		$sql = "SELECT (
				SELECT COUNT(*)
				FROM %%USERS%%
				WHERE universe = :universe
				AND username = :userName
			) + (
				SELECT COUNT(*)
				FROM %%USERS_VALID%%
				WHERE universe = :universe
				AND username = :userName
			) as count;";

		$countUsername = $db->selectSingle($sql, array(
			':universe'	=> Universe::current(),
			':userName'	=> $userName,
		), 'count');

		$sql = "SELECT (
			SELECT COUNT(*)
			FROM %%USERS%%
			WHERE universe = :universe
			AND (
				email = :mailAddress
				OR email_2 = :mailAddress
			)
		) + (
			SELECT COUNT(*)
			FROM %%USERS_VALID%%
			WHERE universe = :universe
			AND email = :mailAddress
		) as count;";

		$countMail = $db->selectSingle($sql, array(
			':universe'		=> Universe::current(),
			':mailAddress'	=> $mailAddress,
		), 'count');

		if($countUsername != 0) {
			$error[]	= $LNG['registerErrorUsernameExist'];
		}

		if($countMail != 0) {
			$error[]	= $LNG['registerErrorMailExist'];
		}

		if ((int) $config->capaktiv === 1 && $config->use_recaptcha_on_register)
		{
			require('includes/libs/reCAPTCHA/src/autoload.php');

            $recaptcha = new \ReCaptcha\ReCaptcha($config->capprivate);
            $resp = $recaptcha->verify(AuthGate::legacyPost('g-recaptcha-response', ''), Session::getClientIp());
            if (!$resp->isSuccess())
            {
                $error[]	= $LNG['registerErrorCaptcha'];
            }
		}

		if (!empty($error)) {
			$error['status'] = "fail";
			$this->sendJSON($error);
			return;
		}

		if($config->ref_active == 1 && !empty($referralID))
		{
			$sql = "SELECT COUNT(*) as state FROM %%USERS%% WHERE id = :referralID AND universe = :universe;";
			$Count = $db->selectSingle($sql, array(
				':referralID' 	=> $referralID,
				':universe'		=> Universe::current()
			), 'state');

			if($Count == 0)
			{
				$referralID	= 0;
			}
		}
		else
		{
			$referralID	= 0;
		}

		$validationKey	= bin2hex(random_bytes(16));

		$sql = "INSERT INTO %%USERS_VALID%% SET
				`userName` = :userName,
				`validationKey` = :validationKey,
				`password` = :password,
				`email` = :mailAddress,
				`date` = :timestamp,
				`ip` = :remoteAddr,
				`language` = :language,
				`universe` = :universe,
				`referralID` = :referralID,
				`user_secret_question_id` = :user_secret_question_id,
				`user_secret_question_answer` = :user_secret_question_answer;";


		$db->insert($sql, array(
			':userName'				=> $userName,
			':validationKey'		=> $validationKey,
			':password'				=> PlayerUtil::cryptPassword($password),
			':mailAddress'			=> $mailAddress,
			':timestamp'			=> TIMESTAMP,
			':remoteAddr'			=> Session::getClientIp(),
			':language'				=> $language,
			':universe'				=> Universe::current(),
			':referralID'			=> $referralID,
			':user_secret_question_id' => $user_secret_question_id,
			':user_secret_question_answer' => $user_secret_question_answer,
		));

		$validationID	= $db->lastInsertId();
		$verifyURL	= 'index.php?page=vertify&i='.$validationID.'&k='.$validationKey;

		if($config->user_valid == 0)
		{
			$data['status'] = "redirect";
			$data['url'] = $verifyURL;
			$this->sendJSON($data);
		}
		else
		{
			require 'includes/classes/Mail.class.php';
			$MailRAW		= $LNG->getTemplate('email_vaild_reg');
			$MailContent	= str_replace(array(
				'{USERNAME}',
				'{PASSWORD}',
				'{GAMENAME}',
				'{VERTIFYURL}',
				'{GAMEMAIL}',
			), array(
				$userName,
				'********', // Never send the actual password by email.
				$config->game_name.' - '.$config->uni_name,
				HTTP_PATH.$verifyURL,
				$config->smtp_sendmail,
			), $MailRAW);


$subject = sprintf(
    $LNG['registerMailVertifyTitle'],
    $config->game_name
);

try {
    Mail::send($mailAddress, $userName, $subject, $MailContent);
} catch (\Throwable $e) {

    // Protokollierung ohne vertrauliche Benutzerdaten
    error_log(sprintf(
        '[Registration] Mail delivery failed: %s in %s:%d',
        get_class($e),
        basename($e->getFile()),
        $e->getLine()
    ));

    // Fehlgeschlagene Registrierung zurücksetzen
    try {
      $db->delete(
      "DELETE FROM %%USERS_VALID%%
       WHERE validationID = :validationID
       AND validationKey = :validationKey
       AND universe = :universe;",
       [
        ':validationID' => $validationID,
        ':validationKey' => $validationKey,
        ':universe' => Universe::current(),
       ]
    );
    } catch (\Throwable $cleanupError) {

        error_log(sprintf(
            '[Registration] Cleanup failed: %s in %s:%d',
            get_class($cleanupError),
            basename($cleanupError->getFile()),
            $cleanupError->getLine()
        ));

        $data['status'] = 'fail';
        $data[] = $LNG['registerErrorServer'];
        $this->sendJSON($data);
        return;
    }

    $data['status'] = 'fail';
    $data[] = $LNG['registerErrorMailSend'];
    $this->sendJSON($data);
    return;
 }

    $data['status'] = 'success';
    $data['successMessage'] = $LNG['registerSendComplete'];
    $this->sendJSON($data);

		}
	}
}
