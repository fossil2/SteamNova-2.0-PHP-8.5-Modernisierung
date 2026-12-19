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


/**
 *
 */
require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
require_once ROOT_PATH . 'includes/classes/security/AccountPasswordService.class.php';

class ShowQuickEditorPage extends AbstractAdminPage
{

	function __construct()
	{
		parent::__construct();

		$this->setWindow('light');

	}

	function player(){


		global $USER, $LNG, $reslist, $resource;
		$action	= HTTP::_GP('action', '');
		$targetID 	= HTTP::_GP('id', 0);

		$db = Database::get();

		$DataIDs	= array_merge($reslist['tech'], $reslist['officier']);
		$SpecifyItemsPQ	= "";

		foreach($DataIDs as $ID)
		{
			$SpecifyItemsPQ	.= "`".$resource[$ID]."`,";
		}

		$sql = "SELECT ".$SpecifyItemsPQ." `username`, `authlevel`, `galaxy`, `system`, `planet`, `id_planet`, `darkmatter`, `authattack`, `authlevel` FROM %%USERS%% WHERE `id` = :targetID AND `universe` = :universe;";

		$UserData	= $db->selectSingle($sql,array(
			':targetID' => $targetID,
			':universe' => Universe::getEmulated(),
		));


        if (!$UserData) {
            $this->printMessage($LNG['ad_add_not_exist']);
        }

		$ChangePW	= $USER['id'] == ROOT_USER || ($targetID != ROOT_USER && $USER['authlevel'] > $UserData['authlevel']);

		$sql = "SELECT `name` FROM %%PLANETS%% WHERE `id` = :planetId AND `universe` = :universe;";

		$PlanetInfo = $db->selectSingle($sql,array(
			':planetId' => $UserData['id_planet'],
			':universe' => Universe::getEmulated(),
		));

		$tech	= $officier = array();


		foreach($reslist['tech'] as $ID)
		{
			$tech[]	= array(
				'type'	=> $resource[$ID],
				'name'	=> $LNG['tech'][$ID],
				'count'	=> pretty_number($UserData[$resource[$ID]]),
				'input'	=> $UserData[$resource[$ID]]
			);
		}
		foreach($reslist['officier'] as $ID)
		{
			$officier[]	= array(
				'type'	=> $resource[$ID],
				'name'	=> $LNG['tech'][$ID],
				'count'	=> pretty_number($UserData[$resource[$ID]]),
				'input'	=> $UserData[$resource[$ID]]
			);
		}

		$this->assign(array(
			'tech'			=> $tech,
			'officier'		=> $officier,
			'targetID'			=> $targetID,
			'planetid'		=> $UserData['id_planet'],
			'planetname'	=> ($PlanetInfo['name'] ?? ''),
			'name'			=> $UserData['username'],
			'galaxy'		=> $UserData['galaxy'],
			'system'		=> $UserData['system'],
			'planet'		=> $UserData['planet'],
			'authlevel'		=> $UserData['authlevel'],
			'authattack'	=> $UserData['authattack'],
			'multi'			=> ((int) $db->selectSingle(
                "SELECT COUNT(*) AS amount FROM %%MULTI%% WHERE userID = :id",
                [':id' => $targetID],
                'amount'
            ) > 0 ? 1 : 0),
			'ChangePW'		=> $ChangePW,
			'yesorno'		=> array(1 => $LNG['one_is_yes_1'], 0 => $LNG['one_is_yes_0']),
			'darkmatter'	=> floatToString($UserData['darkmatter']),
			'darkmatter_c'	=> pretty_number($UserData['darkmatter']),
		));

		$this->assign(['accountCsrf'=>CsrfService::issue('admin-quick-user')]);
        $this->display('page.quickeditor.user.tpl');

	}

    public function playerSend(): void
    {
        global $USER, $LNG, $reslist, $resource;

        if (!CsrfService::checkPost('admin-quick-user')) {
            $this->printMessage(AuthGate::text('csrf'));
        }

        $db = Database::get();
        $targetID = HTTP::_GP('id', 0);
        $universe = (int) Universe::getEmulated();

        $dataIDs = array_merge($reslist['tech'], $reslist['officier']);
        $columns = [];

        foreach ($dataIDs as $id) {
            $column = $resource[$id];

            if (!preg_match('/^[a-zA-Z0-9_]+$/D', $column)) {
                throw new RuntimeException('Invalid resource column.');
            }

            $columns[] = '`' . $column . '`';
        }

        $sql = "SELECT " . implode(', ', $columns) . ",
                username, authlevel, darkmatter, authattack
                FROM %%USERS%%
                WHERE id = :id AND universe = :universe";

        $userData = $db->selectSingle($sql, [
            ':id' => $targetID,
            ':universe' => $universe,
        ]);

        if (!$userData) {
            $this->printMessage($LNG['ad_add_not_exist']);
        }

        $changePW = $USER['id'] == ROOT_USER
            || ($targetID != ROOT_USER
                && $USER['authlevel'] > $userData['authlevel']);

        $passwordRequested = ($_POST['password'] ?? '') !== '';
        $newPassword = null;

        if ($passwordRequested) {
            $newPassword = PasswordService::readPost('password');

            if (!$changePW
                || PasswordService::validateNew($newPassword) !== null) {
                $this->printMessage(AuthGate::passwordPolicy());
            }
        }

        $old = [];
        $new = [];
        $params = [];
        $updates = [];

        foreach ($dataIDs as $id) {
            $column = $resource[$id];
            $level = (int) min(abs(HTTP::_GP($column, 0)), 255);
            $parameter = ':level_' . $id;

            $updates[] = '`' . $column . '` = ' . $parameter;
            $params[$parameter] = $level;

            $old[$id] = $userData[$column];
            $new[$id] = $level;
        }

        $darkmatter = max(HTTP::_GP('darkmatter', 0), 0);
        $username = HTTP::_GP('name', '', UTF8_SUPPORT);

        $authattack = (
            $userData['authlevel'] != AUTH_USR
            && HTTP::_GP('authattack', '') == 'on'
        ) ? $userData['authlevel'] : 0;

        $updates[] = '`darkmatter` = :darkmatter';
        $updates[] = '`username` = :username';
        $updates[] = '`authattack` = :authattack';

        $params[':darkmatter'] = $darkmatter;
        $params[':username'] = $username;
        $params[':authattack'] = $authattack;
        $params[':id'] = $targetID;
        $params[':universe'] = $universe;

        $old[921] = $userData['darkmatter'];
        $new[921] = $darkmatter;
        $old['username'] = $userData['username'];
        $new['username'] = $username;
        $old['authattack'] = $userData['authattack'];
        $new['authattack'] = $authattack;

        $oldMulti = (int) $db->selectSingle(
            "SELECT COUNT(*) AS amount
             FROM %%MULTI%% WHERE userID = :id",
            [':id' => $targetID],
            'amount'
        ) > 0 ? 1 : 0;

        $multi = $oldMulti;

        if ($changePW && isset($_POST['multi'])) {
            if (!in_array($_POST['multi'], ['0', '1', 0, 1], true)) {
                $this->printMessage(AuthGate::text('csrf'));
            }

            $multi = (int) $_POST['multi'];
        }

        $old['multi'] = $oldMulti;
        $new['multi'] = $multi;

        $sql = "UPDATE %%USERS%% SET "
            . implode(', ', $updates)
            . " WHERE id = :id AND universe = :universe";

        $db->update($sql, $params);

        if ($passwordRequested) {
            AccountPasswordService::replace(
                (int) $targetID,
                $universe,
                $newPassword
            );
        }

        if ($oldMulti !== $multi) {
            if ($multi === 0) {
                $db->delete(
                    "DELETE FROM %%MULTI%% WHERE userID = :id",
                    [':id' => $targetID]
                );
            } else {
                $db->insert(
                    "INSERT INTO %%MULTI%% SET userID = :id",
                    [':id' => $targetID]
                );
            }
        }

        $log = new Log(1);
        $log->target = $targetID;
        $log->old = $old;
        $log->new = $new;
        $log->save();

        $this->printMessage(sprintf(
            $LNG['qe_edit_player_sucess'],
            $userData['username'],
            $targetID
        ));
    }

    /**
     * Normalize numeric planet editor inputs.
     * Preserve exact large integer values.
     */
    private function planetAmount(string $field, ?string $maximum = null): string
    {
        $raw = $_POST[$field] ?? null;

        if (!is_string($raw) || !is_numeric(trim($raw))) {
            throw new InvalidArgumentException('Invalid numeric input.');
        }

        $raw = trim($raw);

        if (preg_match('/^\+?\d+$/D', $raw)) {
            $value = ltrim($raw, '+0');
            $value = $value === '' ? '0' : $value;
        } else {
            $number = (float) $raw;

            if (!is_finite($number)) {
                throw new InvalidArgumentException('Invalid numeric input.');
            }

            $value = sprintf('%.0F', max(0, round($number)));
        }

        if ($maximum !== null
            && (
                strlen($value) > strlen($maximum)
                || (
                    strlen($value) === strlen($maximum)
                    && strcmp($value, $maximum) > 0
                )
            )
        ) {
            $value = $maximum;
        }

        return $value;
    }

    public function planetSend(): void
    {
        global $reslist, $resource, $LNG;

        if (!CsrfService::checkPost('admin-quick-planet')) {
            $this->printMessage(AuthGate::text('csrf'));
        }

        $db = Database::get();
        $id = HTTP::_GP('id', 0);
        $universe = (int) Universe::getEmulated();

        $dataIDs = array_merge(
            $reslist['fleet'],
            $reslist['build'],
            $reslist['defense']
        );

        $columns = [];

        foreach ($dataIDs as $elementID) {
            $column = $resource[$elementID];

            if (!preg_match('/^[a-zA-Z0-9_]+$/D', $column)) {
                throw new RuntimeException('Invalid resource column.');
            }

            $columns[] = '`' . $column . '`';
        }

        try {
            $planetData = $db->transaction(
                function (Database $db) use (
                    $id, $universe, $columns, $reslist, $resource
                ): ?array {
                    $sql = "SELECT " . implode(', ', $columns) . ",
                            name, id_owner, planet_type,
                            galaxy, system, planet,
                            field_current, field_max,
                            metal, crystal, deuterium
                            FROM %%PLANETS%%
                            WHERE id = :id AND universe = :universe
                            FOR UPDATE";

                    $planet = $db->selectSingle($sql, [
                        ':id' => $id,
                        ':universe' => $universe,
                    ]);

                    if (!$planet) {
                        return null;
                    }

                    $allowed = $reslist['allow'][$planet['planet_type']];

                    $editable = array_unique(array_merge(
                        $allowed,
                        $reslist['fleet'],
                        $reslist['defense']
                    ));

                    $updates = [];
                    $params = [];
                    $old = [];
                    $new = [];

                    $fields = (int) $planet['field_current'];

                    foreach ($editable as $elementID) {
                        $column = $resource[$elementID];

                        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $column)) {
                            throw new RuntimeException('Invalid resource column.');
                        }

                        $maximum = '18446744073709551615';

                        if (in_array($elementID, $reslist['build'])
                            || in_array($column, [
                                'small_protection_shield',
                                'big_protection_shield',
                                'planet_protector',
                            ], true)) {
                            $maximum = '255';
                        } elseif ($column === 'dm_ship') {
                            $maximum = '9223372036854775807';
                        }

                        $amount = $this->planetAmount($column, $maximum);

                        if (in_array($elementID, $allowed)) {
                            $fields += (int) $amount
                                - (int) $planet[$column];
                        }

                        $parameter = ':element_' . $elementID;

                        $updates[] = '`' . $column . '` = ' . $parameter;
                        $params[$parameter] = $amount;

                        $old[$elementID] = $planet[$column];
                        $new[$elementID] = $amount;
                    }

                    if ($fields < 0 || $fields > 65535) {
                        throw new InvalidArgumentException('Invalid field count.');
                    }

                    foreach ([901 => 'metal', 902 => 'crystal', 903 => 'deuterium']
                             as $elementID => $column) {
                        $amount = $this->planetAmount($column);

                        $updates[] = '`' . $column . '` = :' . $column;
                        $params[':' . $column] = $amount;

                        $old[$elementID] = $planet[$column];
                        $new[$elementID] = $amount;
                    }

                    if (!is_string($_POST['name'] ?? null)) {
                        throw new InvalidArgumentException('Invalid planet name.');
                    }

                    $name = HTTP::_GP('name', '', UTF8_SUPPORT);
                    $fieldMax = (int) $this->planetAmount('field_max', '65535');

                    $updates[] = '`field_current` = :field_current';
                    $updates[] = '`field_max` = :field_max';
                    $updates[] = '`name` = :name';
                    $updates[] = "`eco_hash` = ''";

                    $params[':field_current'] = $fields;
                    $params[':field_max'] = $fieldMax;
                    $params[':name'] = $name;
                    $params[':id'] = $id;
                    $params[':universe'] = $universe;

                    $old['field_max'] = $planet['field_max'];
                    $new['field_max'] = $fieldMax;
                    $old['field_current'] = $planet['field_current'];
                    $new['field_current'] = $fields;
                    $old['name'] = $planet['name'];
                    $new['name'] = $name;

                    $sql = "UPDATE %%PLANETS%% SET "
                        . implode(', ', $updates)
                        . " WHERE id = :id AND universe = :universe";

                    if (!$db->update($sql, $params)) {
                        throw new RuntimeException('Planet update failed.');
                    }

                    $log = new Log(2);
                    $log->target = $id;
                    $log->old = $old;
                    $log->new = $new;
                    $log->save();

                    return $planet;
                }
            );
        } catch (InvalidArgumentException $e) {
            $this->printMessage(
                $LNG->getLanguage() === 'de'
                    ? 'Ungültige Eingabewerte. Bitte Eingaben prüfen.'
                    : 'Invalid input. Please check the entered values.'
            );
            return;
        }

        if (!$planetData) {
            $this->printMessage($LNG['ad_add_not_exist']);
        }

        $this->printMessage(sprintf(
            $LNG['qe_edit_planet_sucess'],
            $planetData['name'],
            $planetData['galaxy'],
            $planetData['system'],
            $planetData['planet']
        ));
    }

	function planet(){

		global $USER, $LNG, $reslist, $resource;
		$action	= HTTP::_GP('action', '');
		$id 	= HTTP::_GP('id', 0);

		$DataIDs	= array_merge($reslist['fleet'], $reslist['build'], $reslist['defense']);
		$SpecifyItemsPQ	= "";

		foreach($DataIDs as $ID)
		{
			$SpecifyItemsPQ	.= "`".$resource[$ID]."`,";
		}
		$db = Database::get();

        $PlanetData = $db->selectSingle(
            "SELECT " . $SpecifyItemsPQ . "
            name, id_owner, planet_type, galaxy, system,
            planet, destruyed, diameter, field_current,
            field_max, temp_min, temp_max, metal, crystal, deuterium
            FROM %%PLANETS%%
            WHERE id = :id AND universe = :universe",
            [
                ':id' => $id,
                ':universe' => Universe::getEmulated(),
            ]
        );

        if (!$PlanetData) {
            $this->printMessage($LNG['ad_add_not_exist']);
        }



		$UserInfo = $db->selectSingle(
            "SELECT username FROM %%USERS%%
             WHERE id = :id AND universe = :universe",
            [
                ':id' => $PlanetData['id_owner'],
                ':universe' => Universe::getEmulated(),
            ]
        );

		$build = $defense = $fleet	= array();

		foreach($reslist['allow'][$PlanetData['planet_type']] as $ID)
		{
			$build[]	= array(
				'type'	=> $resource[$ID],
				'name'	=> $LNG['tech'][$ID],
				'count'	=> pretty_number($PlanetData[$resource[$ID]]),
				'input'	=> $PlanetData[$resource[$ID]]
			);
		}

		foreach($reslist['fleet'] as $ID)
		{
			$fleet[]	= array(
				'type'	=> $resource[$ID],
				'name'	=> $LNG['tech'][$ID],
				'count'	=> pretty_number($PlanetData[$resource[$ID]]),
				'input'	=> $PlanetData[$resource[$ID]]
			);
		}

		foreach($reslist['defense'] as $ID)
		{
			$defense[]	= array(
				'type'	=> $resource[$ID],
				'name'	=> $LNG['tech'][$ID],
				'count'	=> pretty_number($PlanetData[$resource[$ID]]),
				'input'	=> $PlanetData[$resource[$ID]]
			);
		}

		$this->assign(array(
			'build'			=> $build,
			'fleet'			=> $fleet,
			'defense'		=> $defense,
			'planetId'			=> $id,
			'ownerid'		=> $PlanetData['id_owner'],
			'ownername'		=> ($UserInfo['username'] ?? ''),
			'name'			=> $PlanetData['name'],
			'galaxy'		=> $PlanetData['galaxy'],
			'system'		=> $PlanetData['system'],
			'planet'		=> $PlanetData['planet'],
			'field_min'		=> $PlanetData['field_current'],
			'field_max'		=> $PlanetData['field_max'],
			'temp_min'		=> $PlanetData['temp_min'],
			'temp_max'		=> $PlanetData['temp_max'],
			'metal'			=> floatToString($PlanetData['metal']),
			'crystal'		=> floatToString($PlanetData['crystal']),
			'deuterium'		=> floatToString($PlanetData['deuterium']),
			'metal_c'		=> pretty_number($PlanetData['metal']),
			'crystal_c'		=> pretty_number($PlanetData['crystal']),
			'deuterium_c'	=> pretty_number($PlanetData['deuterium']),
		));
		$this->assign(['planetCsrf' => CsrfService::issue('admin-quick-planet')]);
        $this->display('page.quickeditor.planet.tpl');

	}

}



function ShowQuickEditorPage()
{


	switch($edit)
	{
		case 'planet':

		break;
		case 'player':

		break;
	}
}
