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

# Actions not logged: Alliance-Edit


/**
 *
 */
require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
require_once ROOT_PATH . 'includes/classes/security/AccountPasswordService.class.php';
require_once ROOT_PATH . 'includes/classes/security/EmailChangeService.class.php';
require_once ROOT_PATH . 'includes/classes/security/NameChangeService.class.php';

class ShowAccountsPage extends AbstractAdminPage
{

	function __construct()
	{
		parent::__construct();
	}

	function show(){


		$this->display('page.accounts.default.tpl');

	}

	function resources(){

		$this->display('page.accounts.resources.tpl');

	}

	function resourcesSend(){

		global $LNG;

		$id = HTTP::_GP('id', 0);
		$metal      = max(0, round(HTTP::_GP('metal', 0.0)));
		$crystal    = max(0, round(HTTP::_GP('cristal', 0.0)));
		$deut       = max(0, round(HTTP::_GP('deut', 0.0)));
		$type = HTTP::_GP('type','add');

		$planetSelectType = '';
		$galaxy = HTTP::_GP('galaxy',0);
		$system = HTTP::_GP('system',0);
		$planet = HTTP::_GP('planet',0);
		$planet_type = HTTP::_GP('planet_type', 0);


		if ($metal == 0 && $crystal == 0 && $deut == 0) {
			$this->printMessage('All resources are equal to zero !');
		}

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('type is wrong !');
		}

		if ($id == 0 && $galaxy == 0 && $system == 0 && $planet == 0) {
			$this->printMessage('Planet id or coordinate is not entered !');
		}


		$db = Database::get();

		($id != 0) ? $planetSelectType = 'id' : $planetSelectType = 'coordinate';

		if ($planetSelectType == 'id'){

			$sql = "SELECT `metal`,`crystal`,`deuterium`,`universe`  FROM %%PLANETS%% WHERE `id` = :id;";

			$before = $db->selectSingle($sql,array(
				':id' => $id
			));

		}else {
			$sql = "SELECT `metal`,`crystal`,`deuterium`,`universe`  FROM %%PLANETS%% WHERE `galaxy` = :galaxy AND `system` = :system AND `planet` = :planet AND planet_type = :planet_type;";

			$before = $db->selectSingle($sql,array(
				':galaxy' => $galaxy,
				':system' => $system,
				':planet' => $planet,
				':planet_type' => $planet_type
			));

		}



		if (!$before) {
			$this->printMessage('planet could not be found !');
		}


		if ($type == "add")
		{

				if ($planetSelectType == 'id'){
					$sql  = "UPDATE %%PLANETS%% SET `metal` = `metal` + :metal,
					 `crystal` = `crystal` + :crystal,
					 `deuterium` = `deuterium` + :deut WHERE `id` = :id AND `universe` = :universe;";

					$db->update($sql,array(
						':metal' => $metal,
						':crystal' => $crystal,
						':deut' => $deut,
						':id' => $id,
						':universe' => Universe::getEmulated(),
					));
				}else {
					$sql  = "UPDATE %%PLANETS%% SET `metal` = `metal` + :metal,
					 `crystal` = `crystal` + :crystal,
					 `deuterium` = `deuterium` + :deut WHERE galaxy = :galaxy AND system = :system AND planet = :planet AND planet_type = :planet_type AND `universe` = :universe;";

					$db->update($sql,array(
						':metal' => $metal,
						':crystal' => $crystal,
						':deut' => $deut,
						':galaxy' => $galaxy,
						':system' => $system,
						':planet' => $planet,
						':planet_type' => $planet_type,
						':universe' => Universe::getEmulated(),
					));
				}



			$after 		= array(
				'metal' => ($before['metal'] + $metal),
				'crystal' => ($before['crystal'] + $crystal),
				'deuterium' => ($before['deuterium'] + $deut)
			);

		} elseif ($type == "delete") {

				if ($planetSelectType == 'id') {

					$sql  = "UPDATE %%PLANETS%% SET `metal` = GREATEST(0, `metal` - :metal),
					`crystal` = GREATEST(0, `crystal` - :crystal), `deuterium` = GREATEST(0, `deuterium` - :deut)
					WHERE `id` = :id AND `universe` = :universe;";

					$db->update($sql,array(
						':metal' => $metal,
						':crystal' => $crystal,
						':deut' => $deut,
						':id' => $id,
						':universe' => Universe::getEmulated()
					));

				}else {

					$sql  = "UPDATE %%PLANETS%% SET `metal` = GREATEST(0, `metal` - :metal),
					`crystal` = GREATEST(0, `crystal` - :crystal), `deuterium` = GREATEST(0, `deuterium` - :deut)
					WHERE `galaxy` = :galaxy AND system = :system AND planet = :planet AND planet_type = :planet_type AND `universe` = :universe;";

					$db->update($sql,array(
						':metal' => $metal,
						':crystal' => $crystal,
						':deut' => $deut,
						':galaxy' => $galaxy,
						':system' => $system,
						':planet' => $planet,
						':planet_type' => $planet_type,
						':universe' => Universe::getEmulated()
					));

				}



				$after 		= array(
					'metal' => ($before['metal'] - $metal),
					'crystal' => ($before['crystal'] - $crystal),
					'deuterium' => ($before['deuterium'] - $deut)
				);



		}

			$LOG = new Log(2);
			$LOG->target = $id;
			$LOG->universe = $before['universe'];
			$LOG->old = $before;
			$LOG->new = $after;
			$LOG->save();



		if ($type == "add") {
			$this->printMessage($LNG['ad_add_res_sucess'], '?page=accounteditor&edit=resources');
		} else if ($type == "delete") {
			$this->printMessage($LNG['ad_delete_res_sucess'], '?page=accounteditor&edit=resources');
		}


		$this->display('page.accounts.resources.tpl');

	}

	function darkmatterSend(){
		global $LNG;

		$user_id    = HTTP::_GP('user_id', 0);
		$dark		= HTTP::_GP('dark', 0);
		$type = HTTP::_GP('type','add');


		if ($user_id == 0) {
			$this->printMessage('user id is not entered !');
		}

		if ($dark == 0) {
			$this->printMessage('Amount of dark matter is not set !');
		}

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('type is wrong !');
		}

		$db = Database::get();

		$sql = "SELECT `darkmatter`,`universe` FROM %%USERS%% WHERE `id` = :user_id;";

		$before_dm = $db->selectSingle($sql,array(
			':user_id' => $user_id
		));

		if (!$before_dm) {
			$this->printMessage('user could not be found !');
		}



		if ($type == "add")
		{

				$sql  = "UPDATE %%USERS%% SET `darkmatter` = `darkmatter` + :dark WHERE `id` = :user_id AND `universe` = :universe;";

				$db->update($sql,array(
					':dark' => $dark,
					':user_id' => $user_id,
					':universe' => Universe::getEmulated(),
				));

				$after_dm 	= array(
					'darkmatter' => ($before_dm['darkmatter'] + $dark)
				);

		}
		elseif ($type == "delete")
		{

			$sql  = "UPDATE %%USERS%% SET `darkmatter` = GREATEST(0, `darkmatter` - :dark) WHERE `id` = :user_id;";

			$db->update($sql,array(
				':dark' => $dark,
				':user_id' => $user_id
			));

			$after_dm 	= array(
				'darkmatter' => ($before_dm['darkmatter'] - $dark)
			);

		}



			$LOG = new Log(1);
			$LOG->target = $user_id;
			$LOG->universe = $before_dm['universe'];
			$LOG->old = $before_dm;
			$LOG->new = $after_dm;
			$LOG->save();

		if ($type == "add") {
			$this->printMessage($LNG['ad_add_res_sucess'], '?page=accounteditor&edit=resources');
		} else if ($type == "delete") {
			$this->printMessage($LNG['ad_delete_res_sucess'], '?page=accounteditor&edit=resources');
		}


		$this->display('page.accounts.resources.tpl');

	}

	function ships(){
		global $reslist, $resource;

		$INPUT = array();

		foreach($reslist['fleet'] as $ID)
		{
			$INPUT[$ID]	= array(
				'type'	=> $resource[$ID],
			);
		}

		$this->assign(array(
			'inputlist'			=> $INPUT,
		));

		$this->display('page.accounts.ships.tpl');

	}

	function shipsSend(){

		global $reslist, $resource, $LNG;

		$type = HTTP::_GP('type','add');

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('Wrong type !');
		}

		$db = Database::get();

		$sql = "SELECT * FROM %%PLANETS%% WHERE `id` = :planetId;";

		$planetInfo = $db->selectSingle($sql,array(
			':planetId' =>  HTTP::_GP('id', 0)
		));

		if (!$planetInfo) {
			$this->printMessage('Target planet does not exist !');
		}

		$before = $after = array();

		foreach($reslist['fleet'] as $ID)
		{
			$before[$ID] = $planetInfo[$resource[$ID]];
		}
		if ($type == "add")
		{
			$SQL  = "UPDATE %%PLANETS%% SET `eco_hash` = '', ";
			foreach($reslist['fleet'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
				$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :planetId AND `universe` = :universe;";

			$db->update($SQL,array(
				':planetId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated(),
			));

		}
		elseif ($type == "delete")
		{
			$SQL  = "UPDATE %%PLANETS%% SET `eco_hash` = '', ";

			foreach($reslist['fleet'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = GREATEST(0,  `".$resource[$ID]."` - '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."')";
				$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
			}

			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :planetId AND `universe` = :universe;";
			$db->update($SQL,array(
				':planetId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated()
			));
		}

		$LOG = new Log(2);
		$LOG->target = HTTP::_GP('id', 0);
		$LOG->universe = $planetInfo['universe'];
		$LOG->old = $before;
		$LOG->new = $after;
		$LOG->save();

		if ($type == "add") {
			$this->printMessage($LNG['ad_add_ships_sucess']);
		} else if ($type == "delete") {
			$this->printMessage($LNG['ad_delete_ships_sucess']);
		}


	}

	function defenses(){
		global $reslist, $resource;

		foreach($reslist['defense'] as $ID)
		{
			$INPUT[$ID]	= array(
				'type'	=> $resource[$ID],
			);
		}

		$this->assign(array(
			'inputlist'			=> $INPUT,
		));

		$this->display('page.accounts.defenses.tpl');

	}

	function defensesSend(){

		global $reslist, $resource, $LNG;

		$type = HTTP::_GP('type','add');

		$planetId = HTTP::_GP('id',0);

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('Wrong type !');
		}

		$db = Database::get();

		$sql = "SELECT * FROM %%PLANETS%% WHERE `id` = :planetId;";

		$planetInfo = $db->selectSingle($sql,array(
		 ':planetId' => $planetId,
		));

		if (!$planetInfo) {
			$this->printMessage('Target planet does not exist !');
		}

		$before = $after = array();

		foreach($reslist['defense'] as $ID)
		{
			$before[$ID] = $planetInfo[$resource[$ID]];
		}
		if ($type == 'add')
		{
			$SQL  = "UPDATE %%PLANETS%% SET ";
			foreach($reslist['defense'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
				$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :planetId AND `universe` = :universe;";

			$db->update($SQL,array(
				':planetId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated()
			));

		}
		elseif ($type == 'delete')
		{
			$SQL  = "UPDATE %%PLANETS%% SET ";
			foreach($reslist['defense'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = GREATEST (0, `".$resource[$ID]."` - '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."')";
				$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :planetId AND `universe` = :universe;";
			$db->update($SQL,array(
				':planetId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated()
			));
			$Name	=	$LNG['log_nomoree'];
		}

		$LOG = new Log(2);
		$LOG->target = HTTP::_GP('id', 0);
		$LOG->universe = $planetInfo['universe'];
		$LOG->old = $before;
		$LOG->new = $after;
		$LOG->save();

		if ($type == 'add') {
			$this->printMessage($LNG['ad_add_defenses_success']);
		} else if ($type == 'delete') {
			$this->printMessage($LNG['ad_delete_defenses_success']);
		}

	}

	function buildings(){

		global $reslist,$resource;

		foreach($reslist['build'] as $ID)
		{
			$INPUT[$ID]	= array(
				'type'	=> $resource[$ID],
			);
		}

		$this->assign(array(
			'inputlist'			=> $INPUT,
		));

		$this->display('page.accounts.buildings.tpl');

	}

	function buildingsSend(){

		global $reslist, $resource, $LNG;

		$type = HTTP::_GP('type','add');

		$planetId = HTTP::_GP('id',0);

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('Wrong type !');
		}

		$db = Database::get();

		$sql = "SELECT * FROM %%PLANETS%% WHERE `id` = :planetId;";

		$planetInfo = $db->selectSingle($sql,array(
			':planetId' => $planetId,
		));

		if(!$planetInfo){
			$this->printMessage($LNG['ad_add_not_exist']);
		}

		$before = $after = array();

		foreach($reslist['allow'][$planetInfo['planet_type']] as $ID)
		{
			$before[$ID] = $planetInfo[$resource[$ID]];
		}
		if ($type == 'add')
		{
			$Fields	= 0;
			$SQL  = "UPDATE %%PLANETS%% SET `eco_hash` = '', ";
			foreach($reslist['allow'][$planetInfo['planet_type']] as $ID)
			{
				$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
				$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".$Count."'";
				$after[$ID] 	= $before[$ID] + $Count;
				$Fields			+= $Count;
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= ", `field_current` = `field_current` + :Fields WHERE `id` = :planetId AND `universe` = :universe;";

			$db->update($SQL,array(
				':Fields' => $Fields,
				':planetId' => HTTP::_GP('id',0),
				':universe' => Universe::getEmulated()
			));

		}
		elseif ($type == 'delete')
		{
			$Fields	= 0;
			$QryUpdate	= array();

			$SQL  = "UPDATE %%PLANETS%% SET `eco_hash` = '', ";

			foreach($reslist['allow'][$planetInfo['planet_type']] as $ID)
			{
				$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
				$QryUpdate[]	= "`" . $resource[$ID] . "` = GREATEST(0, `".$resource[$ID]."` - '".$Count."'" . ")";
				$after[$ID]		= max($before[$ID] - $Count,0);
				$Fields			+= $Count;
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= ", `field_current` = GREATEST(0, `field_current` - :Fields) WHERE `id` = :planetId AND `universe` = :universe;";
			$db->update($SQL,array(
				':Fields' => $Fields,
				':planetId' => HTTP::_GP('id',0),
				':universe' => Universe::getEmulated()
			));
		}

		$LOG = new Log(2);
		$LOG->target = HTTP::_GP('id', 0);
		$LOG->universe = Universe::getEmulated();
		$LOG->old = $before;
		$LOG->new = $after;
		$LOG->save();

		if ($type == 'add') {
			$this->printMessage($LNG['ad_add_build_success']);
		} else if ($type == 'delete') {
			$this->printMessage($LNG['ad_delete_build_success']);
		}

	}

	function researchs(){

		global $reslist,$resource;

		foreach($reslist['tech'] as $ID)
		{
			$INPUT[$ID]	= array(
				'type'	=> $resource[$ID],
			);
		}

		$this->assign(array(
			'inputlist'			=> $INPUT,
		));

		$this->display('page.accounts.researchs.tpl');

	}

	function researchsSend(){

		global $reslist, $resource, $LNG;

		$userId = HTTP::_GP('id',0);

		$type = HTTP::_GP('type','add');

		if (!in_array($type,array('add','delete'))) {
			$this->printMessage('Wrong type !');
		}

		$db = Database::get();

		$sql = "SELECT * FROM %%USERS%% WHERE `id` = :userId AND `universe` = :universe;";

		$userInfo = $db->selectSingle($sql,array(
			':userId' => $userId
		));

		if (!$userInfo) {
			$this->printMessage('User not found !');
		}

		$before = $after = array();

		foreach($reslist['tech'] as $ID)
		{
			$before[$ID] = $userInfo[$resource[$ID]];
		}
		if ($type == 'add')
		{
			$SQL  = "UPDATE %%USERS%% SET ";

			foreach($reslist['tech'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
				$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
			}

			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :userId AND `universe` = :universe;";

			$db->update($SQL,array(
				':userId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated()
			));

		}
		elseif ($type == 'delete')
		{
			$SQL  = "UPDATE %%USERS%% SET ";
			foreach($reslist['tech'] as $ID)
			{
				$QryUpdate[]	= "`".$resource[$ID]."` = GREATEST(0, `".$resource[$ID]."` - '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."')";
				$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
			}
			$SQL .= implode(", ", $QryUpdate);
			$SQL .= "WHERE ";
			$SQL .= "`id` = :userId AND `universe` = :universe;";

			$db->update($SQL,array(
				':userId' => HTTP::_GP('id', 0),
				':universe' => Universe::getEmulated()
			));

		}

		$LOG = new Log(1);
		$LOG->target = HTTP::_GP('id', 0);
		$LOG->universe = $userInfo['universe'];
		$LOG->old = $before;
		$LOG->new = $after;
		$LOG->save();

		if ($type == 'add') {
			$this->printMessage($LNG['ad_add_tech_success']);
		} else if ($type == 'delete') {
			$this->printMessage($LNG['ad_delete_tech_success']);
		}
		exit;

	}

    public function personal(): void
    {
        $this->assign([
            'adminPasswordCsrf' => CsrfService::issue('admin-password-change'),
            'adminEmailCsrf' => CsrfService::issue('admin-email-change'),
            'adminNameCsrf' => CsrfService::issue('admin-name-change'),
        ]);
        $this->display('page.accounts.personal.tpl');
    }

    /** Retire the old mixed password/vacation form; cached requests cannot mutate accounts. */
    public function personalSend(): void
    {
        global $LNG;
        $this->printMessage($LNG['ad_account_change_separate']);
    }

    public function passwordSend(): void
    {
        global $USER, $LNG;

        if (!CsrfService::checkPost('admin-password-change')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }

        $target = $_POST['id'] ?? null;
        $id = is_string($target) && ctype_digit($target)
            ? filter_var($target, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            $this->printMessage($LNG['ad_password_change_denied']);
            return;
        }

        $uni = (int) Universe::getEmulated();
        $new = PasswordService::readPost('adminNewPassword');
        $repeat = PasswordService::readPost('adminRepeatPassword');

        try {
            if (!RateLimiter::allow('admin_password_change', (string) $USER['id'], Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'));
                return;
            }
            if (PasswordService::validateNew($new) !== null) {
                $this->printMessage($LNG['ad_password_change_policy']);
                return;
            }
            if ($new !== $repeat) {
                $this->printMessage($LNG['ad_password_change_mismatch']);
                return;
            }

            $result = AccountPasswordService::adminReplace(
                (int) $USER['id'], $id, $uni, PasswordService::readPost('adminPassword'),
                $new, session_id()
            );
        } catch (Throwable $e) {
            error_log('[Admin password change] ' . get_class($e));
            $this->printMessage($LNG['ad_password_change_error']);
            return;
        }

        if ($result !== 'changed') {
            $this->printMessage($LNG['ad_password_change_denied']);
            return;
        }

        try {
            // Record the action, never the password or its hash.
            $log = new Log(1);
            $log->target = $id;
            $log->universe = $uni;
            $log->old = ['password' => ''];
            $log->new = ['password' => 'CHANGED'];
            $log->save();
        } catch (Throwable $e) {
            error_log('[Admin password audit] ' . get_class($e));
            $this->printMessage($LNG['ad_password_change_audit_error']);
            return;
        }

        $this->printMessage($LNG['ad_password_change_done']);
    }

    public function nameSend(): void
    {
        global $USER, $LNG;

        if (!CsrfService::checkPost('admin-name-change')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }

        $target = $_POST['id'] ?? null;
        $id = is_string($target) && ctype_digit($target)
            ? filter_var($target, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            $this->printMessage($LNG['ad_name_change_denied']);
            return;
        }
        $uni = (int) Universe::getEmulated();

        try {
            if (!RateLimiter::allow('admin_name_change', (string) $USER['id'], Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'));
                return;
            }
            $result = NameChangeService::change(
                (int) $USER['id'], $id, $uni, $_POST['adminNewUsername'] ?? null,
                PasswordService::readPost('adminNamePassword'), session_id(), true
            );
        } catch (Throwable $e) {
            error_log('[Admin name change] ' . get_class($e));
            $this->printMessage($LNG['ad_name_change_error']);
            return;
        }

        if ($result['status'] === 'changed') {
            try {
                $log = new Log(1);
                $log->target = $id;
                $log->universe = $uni;
                $log->old = ['username' => $result['old_name']];
                $log->new = ['username' => $result['new_name']];
                $log->save();
            } catch (Throwable $e) {
                error_log('[Admin name audit] ' . get_class($e));
                $this->printMessage($LNG['ad_name_change_audit_error']);
                return;
            }
            $this->printMessage($LNG['ad_name_change_done']);
            return;
        }

        $message = match ($result['status']) {
            'denied', 'invalid' => 'ad_name_change_denied',
            'unavailable' => 'ad_name_change_unavailable',
            'unchanged' => 'ad_name_change_unchanged',
            default => 'ad_name_change_error',
        };
        $this->printMessage($LNG[$message]);
    }

    public function emailSend(): void
    {
        global $USER, $LNG;

        if (!CsrfService::checkPost('admin-email-change')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }

        $id = (int) HTTP::_GP('id', 0);
        $uni = (int) Universe::getEmulated();

        try {
            if (!RateLimiter::allow('admin_email_change', (string) $USER['id'], Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'));
                return;
            }
            $result = EmailChangeService::adminReplace(
                (int) $USER['id'],
                $id,
                $uni,
                $_POST['adminEmailAddress'] ?? null,
                PasswordService::readPost('adminEmailPassword'),
                session_id()
            );
        } catch (Throwable $e) {
            error_log('[Admin email change] ' . get_class($e));
            $this->printMessage($LNG['ad_email_change_error']);
            return;
        }

        if ($result['status'] === 'confirmed') {
            try {
                $log = new Log(1);
                $log->target = $id;
                $log->universe = $uni;
                $log->old = ['email' => $result['old_email'], 'email_2' => $result['old_perma']];
                $log->new = ['email' => $result['new_email'], 'email_2' => $result['new_email']];
                $log->save();
            } catch (Throwable $e) {
                error_log('[Admin email audit] ' . get_class($e));
                $this->printMessage($LNG['ad_email_change_audit_error']);
                return;
            }

            $this->printMessage($LNG['ad_email_change_done']);
            return;
        }

        $message = match ($result['status']) {
            'denied' => 'ad_email_change_denied',
            'unavailable' => 'ad_email_change_unavailable',
            'unchanged' => 'ad_email_change_unchanged',
            default => 'ad_email_change_error',
        };
        $this->printMessage($LNG[$message]);
    }

	function alliance(){

		$this->display('page.accounts.alliance.tpl');

	}

	function allianceSend(){

		global $LNG;

		$id				=	HTTP::_GP('id', 0);

		if ($id == 0) {
			$this->printMessage('Alliance id is not entered !');
		}

		$name			=	HTTP::_GP('name', '', UTF8_SUPPORT);
		$changeleader	=	HTTP::_GP('changeleader', 0);
		$tag			=	HTTP::_GP('tag', '', UTF8_SUPPORT);
		$externo		=	HTTP::_GP('externo', '', true);
		$interno		=	HTTP::_GP('interno', '', true);
		$solicitud		=	HTTP::_GP('solicitud', '', true);
		$delete			=	HTTP::_GP('delete', '');
		$delete_u		=	HTTP::_GP('delete_u', '');

		$db = Database::get();

		$sql = "SELECT * FROM %%ALLIANCE%% WHERE `id` = :id AND `ally_universe` = :universe;";

		$QueryF	=	$db->selectSingle($sql,array(
			':id' => $id,
			':universe' => Universe::getEmulated()
		));

		if (!$QueryF) {
			$this->printMessage('Alliance is not found !');
		}

		if (!empty($name)){
			$sql = "UPDATE %%ALLIANCE%% SET `ally_name` = :name WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':name' => $name,
				':id' => $id,
				':universe' => Universe::getEmulated()
			));


		}

		if (!empty($tag)){
			$sql = "UPDATE %%ALLIANCE%% SET `ally_tag` = :tag WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':tag' => $tag,
				':id' => $id,
				':universe' => Universe::getEmulated()
			));

		}

		$sql = "SELECT ally_id FROM %%USERS%% WHERE `id` = :changeleader;";

		$QueryF2	=	$db->selectSingle($sql,array(
			':changeleader' => $changeleader
		));

		$sql = "UPDATE %%ALLIANCE%% SET `ally_owner` = :changeleader WHERE `id` = :id AND `ally_universe` = :universe;";

		$db->update($sql,array(
			':changeleader' => $changeleader,
			':id' => $id,
			':universe' => Universe::getEmulated()
		));

		$sql = "UPDATE %%USERS%% SET `ally_rank_id` = '0' WHERE `id` = :changeleader;";

		$db->update($sql,array(
			':changeleader' => $changeleader
		));

		if (!empty($externo)){

			$sql = "UPDATE %%ALLIANCE%% SET `ally_description` = :externo WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':externo' => $externo,
				':id' => $id,
				':universe' => Universe::getEmulated()
			));

		}

		if (!empty($interno)){

			$sql = "UPDATE %%ALLIANCE%% SET `ally_text` = :interno WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':interno' => $interno,
				':id' => $id,
				':universe' => Universe::getEmulated()
			));

		}

		if (!empty($solicitud)){

			$sql = "UPDATE %%ALLIANCE%% SET `ally_request` = :solicitud WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':solicitud' => $solicitud,
				':id' => $id,
				':universe' => Universe::getEmulated()
			));


		}

		if ($delete == 'on')
		{

			$sql = "DELETE FROM %%ALLIANCE%% WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->delete($sql,array(
				':id' => $id,
				':universe' => Universe::getEmulated()
			));

			$sql = "UPDATE %%USERS%% SET `ally_id` = '0', `ally_rank_id` = '0', `ally_register_time` = '0' WHERE `ally_id` = :id;";

			$db->update($sql,array(
				':id' => $id
			));

		}

		if (!empty($delete_u))
		{

			$sql = "UPDATE %%ALLIANCE%% SET `ally_members` = ally_members - 1 WHERE `id` = :id AND `ally_universe` = :universe;";

			$db->update($sql,array(
				':id' => $id,
				':universe' => Universe::getEmulated()
			));

			$sql = "UPDATE %%USERS%% SET `ally_id` = '0', `ally_rank_id` = '0', `ally_register_time` = '0' WHERE `id` = :delete_u AND `ally_id` = :id;";

			$db->update($sql,array(
				':delete_u' => $delete_u,
				':id' => $id
			));

		}


		$this->printMessage($LNG['ad_ally_succes']);

	}

	function officers(){

		global $reslist, $resource;

		foreach($reslist['officier'] as $ID)
		{
			$INPUT[$ID]	= array(
				'type'	=> $resource[$ID],
			);
		}

		$this->assign(array(
			'inputlist'			=> $INPUT,
		));

		$this->display('page.accounts.officers.tpl');

	}

function officersSend(){

			global $reslist, $resource, $LNG;

			$id = HTTP::_GP('id',0);
			$type = HTTP::_GP('type','add');

			if (!in_array($type,array('add','delete'))) {
				$this->printMessage('Wrong type !');
			}

			$db = Database::get();

			$sql = "SELECT * FROM %%USERS%% WHERE `id` = :id;";

			$userInfo = $db->selectSingle($sql,array(
				':id' => $id
			));

			if (!$userInfo) {
				$this->printMessage('User is not found !');
			}

			$before = $after = array();

			foreach($reslist['officier'] as $ID)
			{
				$before[$ID] = $userInfo[$resource[$ID]];
			}
			if ($type == 'add')
			{
				$SQL  = "UPDATE %%USERS%% SET ";
				foreach($reslist['officier'] as $ID)
				{
					$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
					$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
				}
				$SQL .= implode(", ", $QryUpdate);
				$SQL .= "WHERE ";
				$SQL .= "`id` = :id AND `universe` = :universe;";

				$db->update($SQL,array(
					':id' => HTTP::_GP('id', 0),
					':universe' => Universe::getEmulated()
				));

			} elseif ($type == 'delete') {

				$SQL  = "UPDATE %%USERS%% SET ";
				foreach($reslist['officier'] as $ID)
				{
					$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` - '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
					$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
				}
				$SQL .= implode(", ", $QryUpdate);
				$SQL .= "WHERE ";
				$SQL .= "`id` = :id AND `universe` = :universe;";
				$db->update($SQL,array(
					':id' => HTTP::_GP('id', 0),
					':universe' => Universe::getEmulated(),
				));
			}

			$LOG = new Log(1);
			$LOG->target = HTTP::_GP('id', 0);
			$LOG->universe = $userInfo['universe'];
			$LOG->old = $before;
			$LOG->new = $after;
			$LOG->save();

			$message = ($type == 'add') ? $LNG['ad_add_offi_success'] : $LNG['ad_delete_offi_success'];

			$this->printMessage($message);

	}

    public function planets(): void
    {
        $this->assign([
            'planetCsrf' => CsrfService::issue('admin-accounts-planet'),
        ]);

        $this->display('page.accounts.planets.tpl');
    }

    public function planetsSend(): void
    {
        global $reslist, $resource, $LNG;

        if (!CsrfService::checkPost('admin-accounts-planet')) {
            $this->printMessage(AuthGate::text('csrf'));
        }

        // Relocation requires a separate planet/moon consistency review.
        if (isset($_POST['change_position'])) {
            $this->printMessage(
                $LNG->getLanguage() === 'de'
                    ? 'Koordinatenverschiebung wird derzeit separat überarbeitet. Keine Änderungen gespeichert.'
                    : 'Relocation is currently being reviewed. No changes were saved.'
            );
        }

        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($id === false) {
            $this->printMessage($LNG['ad_add_not_exist']);
        }

        $db = Database::get();
        $universe = (int) Universe::getEmulated();

        $name = $_POST['name'] ?? '';
        $diameter = $_POST['diameter'] ?? '';
        $fields = $_POST['fields'] ?? '';

        if (!is_string($name)
            || !is_string($diameter)
            || !is_string($fields)
        ) {
            $this->printMessage(AuthGate::text('csrf'));
        }

        $name = HTTP::_GP('name', '', UTF8_SUPPORT);

        if (($name !== '' && mb_strlen($name, 'UTF-8') > 20)
            || ($diameter !== '' && filter_var(
                $diameter,
                FILTER_VALIDATE_INT,
                ['options' => [
                    'min_range' => 1,
                    'max_range' => 4294967295,
                ]]
            ) === false)
            || ($fields !== '' && filter_var(
                $fields,
                FILTER_VALIDATE_INT,
                ['options' => [
                    'min_range' => 1,
                    'max_range' => 65535,
                ]]
            ) === false)
        ) {
            $this->printMessage(
                $LNG->getLanguage() === 'de'
                    ? 'Ungültige Eingabewerte. Bitte Eingaben prüfen.'
                    : 'Invalid input. Please check the entered values.'
            );
        }

        $result = $db->transaction(
            function (Database $db) use (
                $id, $universe, $name, $diameter,
                $fields, $reslist, $resource
            ): string {
                $planet = $db->selectSingle(
                    "SELECT * FROM %%PLANETS%%
                     WHERE id = :id AND universe = :universe
                     FOR UPDATE",
                    [
                        ':id' => $id,
                        ':universe' => $universe,
                    ]
                );

                if (!$planet) {
                    return 'missing';
                }

                $changes = [];
                $old = [];
                $new = [];

                $set = function (
                    string $column,
                    mixed $value,
                    int|string|null $key = null
                ) use ($planet, &$changes, &$old, &$new): void {
                    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $column)
                        || !array_key_exists($column, $planet)) {
                        throw new RuntimeException('Invalid planet column.');
                    }

                    if ((string) $planet[$column] === (string) $value) {
                        return;
                    }

                    $key ??= $column;

                    $changes[$column] = $value;
                    $old[$key] = $planet[$column];
                    $new[$key] = $value;
                };

                if ($name !== '') {
                    $set('name', $name);
                }

                if ($diameter !== '') {
                    $set('diameter', (int) $diameter);
                }

                if ($fields !== '') {
                    $set('field_max', (int) $fields);
                }

                if (($_POST['0_buildings'] ?? '') === 'on') {
                    foreach ($reslist['build'] as $elementID) {
                        $set($resource[$elementID], 0, $elementID);
                    }

                    $set('field_current', 0);
                    $set('eco_hash', '');
                }

                if (($_POST['0_ships'] ?? '') === 'on') {
                    foreach ($reslist['fleet'] as $elementID) {
                        $set($resource[$elementID], 0, $elementID);
                    }
                }

                if (($_POST['0_defenses'] ?? '') === 'on') {
                    foreach ($reslist['defense'] as $elementID) {
                        $set($resource[$elementID], 0, $elementID);
                    }
                }

                if (($_POST['0_c_hangar'] ?? '') === 'on') {
                    $set('b_hangar', 0);
                    $set('b_hangar_plus', 0);
                    $set('b_hangar_id', '');
                }

                if (($_POST['0_c_buildings'] ?? '') === 'on') {
                    $set('b_building', 0);
                    $set('b_building_id', '');
                }

                if (!$changes) {
                    return 'unchanged';
                }

                $updates = [];
                $params = [
                    ':id' => $id,
                    ':universe' => $universe,
                ];

                $index = 0;

                foreach ($changes as $column => $value) {
                    $parameter = ':value_' . $index++;

                    $updates[] = '`' . $column . '` = ' . $parameter;
                    $params[$parameter] = $value;
                }

                $sql = "UPDATE %%PLANETS%% SET "
                    . implode(', ', $updates)
                    . " WHERE id = :id AND universe = :universe";

                if (!$db->update($sql, $params)) {
                    throw new RuntimeException('Planet update failed.');
                }

                $log = new Log(2);
                $log->target = $id;
                $log->universe = $universe;
                $log->old = $old;
                $log->new = $new;
                $log->save();

                return 'saved';
            }
        );

        if ($result === 'missing') {
            $this->printMessage($LNG['ad_add_not_exist']);
        }

        if ($result === 'unchanged') {
            $this->printMessage(
                $LNG->getLanguage() === 'de'
                    ? 'Keine Änderungen vorgenommen.'
                    : 'No changes were made.'
            );
        }

        $this->printMessage($LNG['ad_pla_succes']);
    }

}


function ShowAccountEditorPage()
{
	global $LNG, $reslist, $resource;
	$template 	= new template();
	$db = Database::get();

	$editType = HTTP::_GP('edit','');

	switch($editType)
	{



		case 'planets':
			if ($_POST)
			{

			}

		break;



		default:
			$template->show('AccountEditorPageMenu.tpl');
		break;
	}
}
