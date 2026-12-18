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
require_once ROOT_PATH . 'includes/classes/security/AccountPasswordService.class.php';
require_once ROOT_PATH . 'includes/classes/security/AccountDeletionService.class.php';
require_once ROOT_PATH . 'includes/classes/security/RememberService.class.php';
require_once ROOT_PATH . 'includes/classes/security/EmailChangeService.class.php';
require_once ROOT_PATH . 'includes/classes/security/NameChangeService.class.php';
require_once ROOT_PATH . 'includes/classes/security/SettingsInput.class.php';

class ShowSettingsPage extends AbstractGamePage
{
	public static $requireModule = 0;

	function __construct()
	{
		parent::__construct();
	}

	public function show()
	{
		global $USER, $LNG, $config;

        $deletionAllowed = AccountDeletionService::canRequest((int) $USER['id'], $USER);
        $deletionStamp = (int) $USER['db_deaktjava'];
        $deletionDays = max(0, (int) Config::get(ROOT_UNI)->del_user_manually);
        $this->assign([
            'accountDeletionAllowed' => $deletionAllowed,
            'accountDeletionCsrf' => $deletionAllowed ? CsrfService::issue('account-delete') : '',
            'accountDeletionPending' => $deletionStamp !== 0,
            'accountDeletionInfo' => $deletionStamp !== 0
                ? sprintf($LNG['op_account_delete_pending'], _date(
                    $LNG['php_tdformat'], $deletionStamp + $deletionDays * 86400, $USER['timezone']
                ))
                : sprintf($LNG['op_account_delete_delay'], $deletionDays),
        ]);

        $emailAllowed = EmailChangeService::eligible($USER);
        $emailPending = $emailAllowed
            ? EmailChangeService::pending((int) $USER['id'], (int) $USER['universe'])
            : null;
        $mailActive = (int) Config::get((int) $USER['universe'])->mail_active === 1;
        $this->assign([
            'emailChangeAllowed' => $emailAllowed,
            'emailChangeMailActive' => $mailActive,
            'emailChangeCurrent' => $USER['email_2'],
            'emailChangeLegacy' => $USER['email'] !== $USER['email_2'],
            'emailChangePending' => $emailPending !== null,
            'emailChangeNew' => $emailPending['new_email'] ?? '',
            'emailChangeExpires' => $emailPending !== null
                ? _date($LNG['php_tdformat'], (int) $emailPending['expires_at'], $USER['timezone'])
                : '',
            'emailChangeRequestCsrf' => $emailAllowed && $mailActive ? CsrfService::issue('email-change-request') : '',
            'emailChangeConfirmCsrf' => $emailPending !== null ? CsrfService::issue('email-change-confirm') : '',
            'emailChangeCancelCsrf' => $emailPending !== null ? CsrfService::issue('email-change-cancel') : '',
        ]);

		if($USER['urlaubs_modus'] == 1)
		{
			$this->assign(array(
				'settingsCsrf' => CsrfService::issue('settings'),
                'vacationUntil'			=> _date($LNG['php_tdformat'], $USER['urlaubs_until'], $USER['timezone']),
				'canVacationDisbaled'	=> $USER['urlaubs_until'] < TIMESTAMP,
			));

			$this->display('page.settings.vacation.tpl');
		}
		else
		{
			$this->assign(array(
				'settingsCsrf' => CsrfService::issue('settings'),
                'Selectors'			=> array(
					'timezones' => get_timezone_selector(),
					'Sort' => array(
						0 => $LNG['op_sort_normal'],
						1 => $LNG['op_sort_koords'],
						2 => $LNG['op_sort_abc']),
					'SortUpDown' => array(
						0 => $LNG['op_sort_up'],
						1 => $LNG['op_sort_down']
					),
					'lang' => $LNG->getAllowedLangs(false),
                    'themes' => $config->let_users_change_theme ? Theme::getAvalibleSkins() : []
					),
				'adminProtection'	=> $USER['authattack'],
				'userAuthlevel'		=> $USER['authlevel'],
				'nameChangeAllowed' => (int) $USER['uctime'] + USERNAME_CHANGETIME <= TIMESTAMP,
                'nameChangeCsrf' => CsrfService::issue('name-change'),
                'passwordChangeCsrf' => CsrfService::issue('password-change'),
				'username'			=> $USER['username'],
				'userLang'			=> $USER['lang'],
				'theme'				=> $USER['dpath'],
				'planetSort'		=> $USER['planet_sort'],
				'planetOrder'		=> $USER['planet_sort_order'],
				'spycount'			=> $USER['spio_anz'],
				'fleetActions'		=> $USER['settings_fleetactions'],
				'timezone'			=> $USER['timezone'],
				'queueMessages'		=> $USER['hof'],
				'spyMessagesMode'	=> $USER['spyMessagesMode'],
				'galaxySpy' 		=> $USER['settings_esp'],
				'galaxyBuddyList' 	=> $USER['settings_bud'],
				'galaxyMissle' 		=> $USER['settings_mis'],
				'galaxyMessage' 	=> $USER['settings_wri'],
				'blockPM' 			=> $USER['settings_blockPM'],
				'userid'		 	=> $USER['id'],
				'ref_active'		=> $config->ref_active,
				'SELF_URL'          => PROTOCOL.HTTP_HOST.HTTP_ROOT,
				'let_users_change_theme' => $config->let_users_change_theme,
			));

			$this->display('page.settings.default.tpl');
		}
	}

	private function CheckVMode()
	{
		global $USER, $PLANET;

		if(!empty($USER['b_tech']) || !empty($PLANET['b_building']) || !empty($PLANET['b_hangar']))
			return false;

		$db = Database::get();

		$sql = "SELECT COUNT(*) as state FROM %%FLEETS%% WHERE `fleet_owner` = :userID;";
		$fleets = $db->selectSingle($sql, array(
			':userID'	=> $USER['id']
		), 'state');

		if($fleets != 0)
			return false;

		$sql = "SELECT * FROM %%PLANETS%% WHERE id_owner = :userID AND id != :planetID AND destruyed = 0;";
		$query = $db->select($sql, array(
			':userID'	=> $USER['id'],
			':planetID'	=> $PLANET['id']
		));

		foreach($query as $CPLANET)
		{
			list($USER, $CPLANET)	= $this->ecoObj->CalcResource($USER, $CPLANET, true);

			if(!empty($CPLANET['b_building']) || !empty($CPLANET['b_hangar']))
				return false;

			unset($CPLANET);
		}

		return true;
	}

	public function send()
	{
		global $USER;
        if (!CsrfService::checkPost('settings')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }
		if($USER['urlaubs_modus'] == 1) {
			$this->sendVacation();
		} else {
			$this->sendDefault();
		}
	}

    public function passwordChange(): void
    {
        global $USER, $LNG;

        $back = [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']];
        if (!CsrfService::checkPost('password-change')) {
            $this->printMessage(AuthGate::text('csrf'), $back);
            return;
        }

        $id = (int) $USER['id'];
        $uni = (int) $USER['universe'];
        $current = PasswordService::readPost('password');
        $new = PasswordService::readPost('newpassword');
        $repeat = PasswordService::readPost('newpassword2');

        try {
            if (!RateLimiter::allow('password_change', $uni . ':' . $id, Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'), $back);
                return;
            }
            if (PasswordService::validateNew($new) !== null) {
                $this->printMessage($LNG['op_password_change_policy'], $back);
                return;
            }
            if ($new !== $repeat) {
                $this->printMessage($LNG['op_password_change_mismatch'], $back);
                return;
            }
            $result = AccountPasswordService::changeCurrent($id, $uni, $current, $new, session_id());
        } catch (Throwable $e) {
            error_log('[Password change] ' . get_class($e));
            $this->printMessage($LNG['op_password_change_error'], $back);
            return;
        }

        if ($result !== 'changed') {
            $this->printMessage($LNG['op_password_change_denied'], $back);
            return;
        }

        // Database authorizations are already revoked; discard both browser cookies.
        try {
            RememberService::forgetBrowser();
        } catch (Throwable $e) {
            error_log('[Password change remember cleanup] ' . get_class($e));
        }
        try {
            Session::load()->delete();
        } catch (Throwable $e) {
            error_log('[Password change session cleanup] ' . get_class($e));
        }

        $this->printMessage($LNG['op_password_change_done'], [['label' => $LNG['sys_forward'], 'url' => 'index.php']]);
    }

    public function nameChange(): void
    {
        global $USER, $LNG;

        $back = [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']];
        if (!CsrfService::checkPost('name-change')) {
            $this->printMessage(AuthGate::text('csrf'), $back);
            return;
        }

        $id = (int) $USER['id'];
        $uni = (int) $USER['universe'];
        try {
            if (!RateLimiter::allow('name_change', $uni . ':' . $id, Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'), $back);
                return;
            }
            $result = NameChangeService::change(
                $id, $id, $uni, $_POST['newUsername'] ?? null,
                PasswordService::readPost('nameChangePassword'), session_id()
            );
        } catch (Throwable $e) {
            error_log('[Name change] ' . get_class($e));
            $this->printMessage(AuthGate::text('server'), $back);
            return;
        }

        if ($result['status'] === 'changed') {
            try {
                RememberService::forgetBrowser();
            } catch (Throwable $e) {
                error_log('[Name change remember cleanup] ' . get_class($e));
            }
            try {
                Session::load()->delete();
            } catch (Throwable $e) {
                error_log('[Name change session cleanup] ' . get_class($e));
            }
            $this->printMessage($LNG['op_name_change_done'], [['label' => $LNG['sys_forward'], 'url' => 'index.php']]);
            return;
        }

        $message = match ($result['status']) {
            'denied' => 'op_name_change_denied',
            'invalid' => 'op_user_name_no_alphanumeric',
            'cooldown' => 'op_change_name_pro_week',
            'unavailable' => 'op_name_change_unavailable',
            'unchanged' => 'op_name_change_unchanged',
            default => 'op_name_change_denied',
        };
        $this->printMessage($LNG[$message], $back);
    }

    public function accountDeletion(): void
    {
        global $USER, $LNG;

        $back = [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']];
        if (!CsrfService::checkPost('account-delete')) {
            $this->printMessage(AuthGate::text('csrf'), $back);
            return;
        }

        $action = $_POST['deleteAction'] ?? null;
        if ($action !== 'request' && $action !== 'cancel') {
            $this->printMessage(AuthGate::text('csrf'), $back);
            return;
        }

        try {
            if (!RateLimiter::allow('account_delete', $USER['universe'] . ':' . $USER['id'], Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'), $back);
                return;
            }

            $result = AccountDeletionService::setPending(
                (int) $USER['id'],
                (int) $USER['universe'],
                $action === 'request',
                PasswordService::readPost('deletePassword'),
                session_id()
            );
        } catch (Throwable $e) {
            error_log('[Account deletion request] ' . get_class($e));
            $this->printMessage($LNG['op_account_delete_error'], $back);
            return;
        }

        if ($result === 'denied') {
            $this->printMessage($LNG['op_account_delete_denied'], $back);
            return;
        }

        if ($result === 'unchanged') {
            $this->printMessage($LNG['op_account_delete_unchanged'], $back);
            return;
        }

        // DB authorizations are already revoked. Clear the browser cookies as well.
        try {
            RememberService::forgetBrowser();
        } catch (Throwable $e) {
            error_log('[Account deletion remember cleanup] ' . get_class($e));
        }

        try {
            Session::load()->delete();
        } catch (Throwable $e) {
            error_log('[Account deletion session cleanup] ' . get_class($e));
        }

        $message = $result === 'scheduled'
            ? $LNG['op_account_delete_requested']
            : $LNG['op_account_delete_cancelled'];

        $this->printMessage($message, [['label' => $LNG['sys_forward'], 'url' => 'index.php']]);
    }

    public function emailChange(): void
    {
        global $USER, $LNG;

        $back = [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']];
        $action = $_POST['emailChangeAction'] ?? null;
        if (!in_array($action, ['request', 'confirm', 'cancel'], true)
            || !CsrfService::checkPost('email-change-' . $action)) {
            $this->printMessage(AuthGate::text('csrf'), $back);
            return;
        }

        $id = (int) $USER['id'];
        $uni = (int) $USER['universe'];
        $password = PasswordService::readPost('emailChangePassword');
        $scope = 'email_change_' . $action;

        try {
            if (!RateLimiter::allow($scope, $uni . ':' . $id, Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'), $back);
                return;
            }

            if ($action === 'request') {
                if ((int) Config::get($uni)->mail_active !== 1) {
                    $this->printMessage($LNG['op_email_change_mail_disabled'], $back);
                    return;
                }

                $request = EmailChangeService::request(
                    $id, $uni, $_POST['emailChangeAddress'] ?? null, $password, session_id()
                );
                $status = $request['status'];

                if ($status === 'pending') {
                    try {
                        require_once ROOT_PATH . 'includes/classes/Mail.class.php';

                        Mail::send(
                            $request['old_email'],
                            $request['name'],
                            $LNG['op_email_change_mail_old_subject'],
                            sprintf($LNG['op_email_change_mail_old_body'], $request['new_email'], $uni)
                                . "\n\n" . $request['old_code']
                        );

                        Mail::send(
                            $request['new_email'],
                            $request['name'],
                            $LNG['op_email_change_mail_new_subject'],
                            sprintf($LNG['op_email_change_mail_new_body'], $uni)
                                . "\n\n" . $request['new_code']
                        );
                    } catch (Throwable $e) {
                        try {
                            EmailChangeService::cancelFailedDelivery($id, $uni, $request['request_id']);
                        } catch (Throwable $cleanupError) {
                            error_log('[Email change delivery cleanup] ' . get_class($cleanupError));
                        }

                        error_log('[Email change delivery] ' . get_class($e));
                        $status = 'mail_error';
                    }
                }
            } elseif ($action === 'confirm') {
                $status = EmailChangeService::confirm(
                    $id,
                    $uni,
                    $_POST['emailChangeOldCode'] ?? null,
                    $_POST['emailChangeNewCode'] ?? null,
                    $password,
                    session_id()
                );
            } else {
                $status = EmailChangeService::cancel($id, $uni, $password, session_id());
            }
        } catch (Throwable $e) {
            error_log('[Email change] ' . get_class($e));
            $this->printMessage($LNG['op_email_change_error'], $back);
            return;
        }

        if ($status === 'confirmed') {
            // The database transaction has already revoked every authorization.
            try {
                RememberService::forgetBrowser();
            } catch (Throwable $e) {
                error_log('[Email change remember cleanup] ' . get_class($e));
            }
            try {
                Session::load()->delete();
            } catch (Throwable $e) {
                error_log('[Email change session cleanup] ' . get_class($e));
            }

            $this->printMessage(
                $LNG['op_email_change_confirmed'],
                [['label' => $LNG['sys_forward'], 'url' => 'index.php']]
            );
            return;
        }

        $message = match ($status) {
            'pending' => 'op_email_change_sent',
            'cancelled' => 'op_email_change_cancelled',
            'denied' => 'op_email_change_denied',
            'invalid' => 'op_email_change_invalid',
            'unchanged' => 'op_email_change_unchanged',
            'unavailable' => 'op_email_change_unavailable',
            'mail_error' => 'op_email_change_delivery_error',
            default => 'op_email_change_error',
        };

        $this->printMessage($LNG[$message], $back);
    }

	private function sendVacation()
	{
		global $USER, $LNG, $PLANET;
		$vacation = SettingsInput::checkbox($_POST, 'vacation');
        if ($vacation === null) {
            $this->printMessage($LNG['op_settings_input_invalid'], [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']]);
            return;
        }

		$db = Database::get();

		if($vacation == 1 && $USER['urlaubs_until'] <= TIMESTAMP) {
			$sql = "UPDATE %%USERS%% SET
						urlaubs_modus = '0',
						urlaubs_until = '0'
						WHERE id = :userID;";
			$db->update($sql, array(
				':userID'	=> $USER['id']
			));

			$sql = "UPDATE %%PLANETS%% SET
						last_update = :timestamp,
						energy_used = '10',
						energy = '10',
						metal_mine_porcent = '10',
						crystal_mine_porcent = '10',
						deuterium_sintetizer_porcent = '10',
						solar_plant_porcent = '10',
						fusion_plant_porcent = '10',
						solar_satelit_porcent = '10'
						WHERE id_owner = :userID;";
			$db->update($sql, array(
				':userID'		=> $USER['id'],
				':timestamp'	=> TIMESTAMP
			));

			$PLANET['last_update'] = TIMESTAMP;
		}

		$this->printMessage($LNG['op_options_changed'], array(array(
			'label'	=> $LNG['sys_forward'],
			'url'	=> 'game.php?page=settings'
		)));
	}

    private function sendDefault()
    {
        global $USER, $LNG, $config;

        $back = [['label' => $LNG['sys_back'], 'url' => 'game.php?page=settings']];
        // Cached forms must not change identity fields through the preferences action.
        if (array_key_exists('username', $_POST) && $_POST['username'] !== $USER['username']) {
            $this->printMessage($LNG['op_name_change_separate'], $back);
            return;
        }
        if (($_POST['newpassword'] ?? '') !== '' || ($_POST['newpassword2'] ?? '') !== '') {
            $this->printMessage($LNG['op_password_change_separate'], $back);
            return;
        }

        $settings = SettingsInput::read(
            $_POST,
            $LNG->getAllowedLangs(false),
            $config->let_users_change_theme ? Theme::getAvalibleSkins() : [],
            $LNG->getLanguage(),
            (string) $USER['dpath'],
            (bool) $config->let_users_change_theme
        );
        if ($settings === null) {
            $this->printMessage($LNG['op_settings_input_invalid'], $back);
            return;
        }

        $db = Database::get();
        $vacation = $settings['vacation'];

		if ($vacation == 1)
		{
			if(!$this->CheckVMode())
			{
				$this->printMessage($LNG['op_cant_activate_vacation_mode'], array(array(
					'label'	=> $LNG['sys_back'],
					'url'	=> 'game.php?page=settings'
				)));
			}
			else
			{
				$sql = "UPDATE %%USERS%% SET urlaubs_modus = '1', urlaubs_until = :time WHERE id = :userID";
				$db->update($sql, array(
					':userID'	=> $USER['id'],
					':time'		=> (TIMESTAMP + Config::get()->vmode_min_time),
				));

				$sql = "UPDATE %%PLANETS%% SET energy_used = '0', energy = '0', metal_mine_porcent = '0', crystal_mine_porcent = '0', deuterium_sintetizer_porcent = '0', solar_plant_porcent = '0', fusion_plant_porcent = '0', solar_satelit_porcent = '0', metal_perhour = '0', crystal_perhour = '0', deuterium_perhour = '0' WHERE id_owner = :userID;";
				$db->update($sql, array(
					':userID'	=> $USER['id'],
				));
			}
		}

        $sql = "UPDATE %%USERS%% SET
            dpath = :dpath,
            timezone = :timezone,
            planet_sort = :planetSort,
            planet_sort_order = :planetOrder,
            spio_anz = :spyCount,
            settings_fleetactions = :fleetActions,
            settings_esp = :galaxySpy,
            settings_wri = :galaxyMessage,
            settings_bud = :galaxyBuddyList,
            settings_mis = :galaxyMissle,
            settings_blockPM = :blockPM,
            authattack = CASE WHEN :adminProtection = 1 AND authlevel > 0 THEN authlevel ELSE 0 END,
            lang = :language,
            hof = :queueMessages,
            spyMessagesMode = :spyMessagesMode
            WHERE id = :userID AND universe = :universe";

        try {
            if (!$db->update($sql, [
                ':dpath' => $settings['theme'],
                ':timezone' => $settings['timezone'],
                ':planetSort' => $settings['planetSort'],
                ':planetOrder' => $settings['planetOrder'],
                ':spyCount' => $settings['spycount'],
                ':fleetActions' => $settings['fleetactions'],
                ':galaxySpy' => $settings['galaxySpy'],
                ':galaxyMessage' => $settings['galaxyMessage'],
                ':galaxyBuddyList' => $settings['galaxyBuddyList'],
                ':galaxyMissle' => $settings['galaxyMissle'],
                ':blockPM' => $settings['blockPM'],
                ':adminProtection' => $settings['adminprotection'],
                ':language' => $settings['language'],
                ':queueMessages' => $settings['queueMessages'],
                ':spyMessagesMode' => $settings['spyMessagesMode'],
                ':userID' => $USER['id'],
                ':universe' => $USER['universe'],
            ])) {
                throw new RuntimeException('Settings update failed.');
            }
        } catch (Throwable $e) {
            error_log('[Settings update] ' . get_class($e));
            $this->printMessage($LNG['op_settings_update_error'], $back);
            return;
        }

		$this->printMessage($LNG['op_options_changed'], array(array(
			'label'	=> $LNG['sys_forward'],
			'url'	=> 'game.php?page=settings'
		)));
	}
}
