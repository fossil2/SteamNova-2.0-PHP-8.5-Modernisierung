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

class FleetFunctions
{
	static $allowedSpeed	= array(10 => 100, 9 => 90, 8 => 80, 7 => 70, 6 => 60, 5 => 50, 4 => 40, 3 => 30, 2 => 20, 1 => 10);

	private static function GetShipConsumption($Ship, $Player)
	{
		global $pricelist;

		return (($Player['impulse_motor_tech'] >= 5 && $Ship == 202) || ($Player['hyperspace_motor_tech'] >= 8 && $Ship == 211)) ? $pricelist[$Ship]['consumption2'] : $pricelist[$Ship]['consumption'];
	}

	private static function OnlyShipByID($Ships, $ShipID)
	{
		return isset($Ships[$ShipID]) && count($Ships) === 1;
	}

	private static function GetShipSpeed($Ship, $Player)
	{
		global $pricelist;

		$techSpeed	= $pricelist[$Ship]['tech'];

		if($techSpeed == 4) {
			$techSpeed = $Player['impulse_motor_tech'] >= 5 ? 2 : 1;
		}
		if($techSpeed == 5) {
			$techSpeed = $Player['hyperspace_motor_tech'] >= 8 ? 3 : 2;
		}

		$base_speed      = $pricelist[$Ship]['speed'];

		if($Player['impulse_motor_tech'] >= 5 && $Ship == 202) {
			$base_speed = $pricelist[$Ship]['speed2'];
		}
		if($Player['hyperspace_motor_tech'] >= 8 && $Ship == 211) {
			$base_speed = $pricelist[$Ship]['speed2'];
		}
		if($Player['impulse_motor_tech'] >= 17 && $Ship == 209) {
			$base_speed = $pricelist[$Ship]['speed2'];
		}
		if($Player['hyperspace_motor_tech'] >= 15 && $Ship == 209) {
			$base_speed = 6000;  // This should be $pricelist[$Ship]['speed3'];
			// But this needs more changes
		}


		switch($techSpeed)
		{
			case 1:
				$speed	= $base_speed * (1 + (0.1 * $Player['combustion_tech']));
			break;
			case 2:
				$speed	= $base_speed * (1 + (0.2 * $Player['impulse_motor_tech']));
			break;
			case 3:
				$speed	= $base_speed * (1 + (0.3 * $Player['hyperspace_motor_tech']));
			break;
			default:
				$speed	= 0;
			break;
		}

		return $speed;
	}

	public static function getExpeditionLimit($USER)
	{
		return floor(sqrt($USER[$GLOBALS['resource'][124]])) + $USER['factor']['Expedition'];
	}

	public static function getDMMissionLimit($USER)
	{
		return Config::get($USER['universe'])->max_dm_missions;
	}

	public static function getMissileRange($Level)
	{
		return max(($Level * 5) - 1, 0);
	}

	public static function CheckUserSpeed($speed)
	{
		return isset(self::$allowedSpeed[$speed]);
	}

	public static function GetTargetDistance($start, $target)
	{
		if ($start[0] != $target[0])
			return abs($start[0] - $target[0]) * 20000;

		if ($start[1] != $target[1])
			return abs($start[1] - $target[1]) * 95 + 2700;

		if ($start[2] != $target[2])
			return abs($start[2] - $target[2]) * 5 + 1000;

		return 5;
	}

	public static function GetMissionDuration($SpeedFactor, $MaxFleetSpeed, $Distance, $GameSpeed, $USER)
	{
		$SpeedFactor	= (3500 / ($SpeedFactor * 0.1));
		$SpeedFactor	*= pow($Distance * 10 / $MaxFleetSpeed, 0.5);
		$SpeedFactor	+= 10;
		$SpeedFactor	/= $GameSpeed;

		if(isset($USER['factor']['FlyTime']))
		{
			$SpeedFactor	*= max(0, 1 + $USER['factor']['FlyTime']);
		}

		return max($SpeedFactor, MIN_FLEET_TIME);
	}

	public static function GetMIPDuration($startSystem, $targetSystem)
	{
		$Distance = abs($startSystem - $targetSystem);
		$Duration = max(round((30 + 60 * $Distance) / self::GetGameSpeedFactor()), MIN_FLEET_TIME);

		return $Duration;
	}

	public static function GetGameSpeedFactor()
	{
		return Config::get()->fleet_speed / 2500;
	}

	public static function GetMaxFleetSlots($USER)
	{
		global $resource;
		return 1 + $USER[$resource[108]] + $USER['factor']['FleetSlots'];
	}

	public static function GetFleetRoom($Fleet)
	{
		global $pricelist, $USER;
		$FleetRoom 				= 0;
		foreach ($Fleet as $ShipID => $amount)
		{
			$FleetRoom		   += $pricelist[$ShipID]['capacity'] * $amount * (1 + $USER['factor']['ShipStorage']);
		}
		return $FleetRoom;
	}

	public static function GetFleetMaxSpeed ($Fleets, $Player)
	{
		if(empty($Fleets)) {
			return 0;
		}

		$FleetArray = (!is_array($Fleets)) ? array($Fleets => 1) : $Fleets;
		$speedalls 	= array();

		foreach ($FleetArray as $Ship => $Count) {
			$speedalls[$Ship] = self::GetShipSpeed($Ship, $Player);
		}

		return min($speedalls);
	}

	public static function GetFleetConsumption($FleetArray, $MissionDuration, $MissionDistance, $Player, $GameSpeed)
	{
		$consumption = 0;

		foreach ($FleetArray as $Ship => $Count)
		{
			$ShipSpeed          = self::GetShipSpeed($Ship, $Player);
			$ShipConsumption    = self::GetShipConsumption($Ship, $Player);

			$spd                = 35000 / max($MissionDuration * $GameSpeed - 10, 1) * sqrt($MissionDistance * 10 / $ShipSpeed);
			$basicConsumption   = $ShipConsumption * $Count;
			$consumption        += $basicConsumption * $MissionDistance / 35000 * (($spd / 10) + 1) * (($spd / 10) + 1);
		}
		return (round($consumption) + 1);
	}

	public static function GetFleetMissions($USER, $MisInfo, $Planet)
	{
		global $resource;
		$Missions	= self::GetAvailableMissions($USER, $MisInfo, $Planet);
		$stayBlock	= array();
		$exchange = false;

		$haltSpeed	= Config::get($USER['universe'])->halt_speed;

		if (in_array(15, $Missions)) {
			for($i = 1;$i <= $USER[$resource[124]];$i++)
			{
				$stayBlock[$i]	= round($i / $haltSpeed, 2);
			}
		}
		elseif(in_array(11, $Missions))
		{
			$stayBlock = array(1 => 1);
		}
		elseif(in_array(5, $Missions))
		{
			$stayBlock = array(1 => 1, 2 => 2, 4 => 4, 8 => 8, 12 => 12, 16 => 16, 32 => 32);
		}
		elseif(in_array(16, $Missions))
		{
			$stayBlock = array(1 => 1, 2 => 2, 4 => 4, 8 => 8, 12 => 12, 24 => 24, 48 => 48,48 => 48, 168 => 168);
			$exchange = true;
		}

		return array('MissionSelector' => $Missions, 'StayBlock' => $stayBlock, 'Exchange' => $exchange);
	}

	/*
	 *
	 * Unserialize an Fleetstring to an array
	 *
	 * @param string
	 *
	 * @return array
	 *
	 */

	public static function unserialize($fleetAmount)
	{
		$fleetTyps		= explode(';', $fleetAmount);

		$fleetAmount	= array();

		foreach ($fleetTyps as $fleetTyp)
		{
			$temp = explode(',', $fleetTyp);

			if (empty($temp[0])) continue;

			if (!isset($fleetAmount[$temp[0]]))
			{
				$fleetAmount[$temp[0]] = 0;
			}

			$fleetAmount[$temp[0]] += $temp[1];
		}

		return $fleetAmount;
	}

	public static function GetACSDuration($acsId)
	{
		if(empty($acsId))
		{
			return 0;
		}

		$sql			= 'SELECT ankunft FROM %%AKS%% WHERE id = :acsId;';
		$acsEndTime 	= Database::get()->selectSingle($sql, array(
			':acsId'	=> $acsId
		), 'ankunft');

		return empty($acsEndTime) ? $acsEndTime - TIMESTAMP : 0;
	}

	public static function setACSTime($timeDifference, $acsId)
	{
		if(empty($acsId))
		{
			throw new InvalidArgumentException('Missing acsId on '.__CLASS__.'::'.__METHOD__);
		}

		$db		= Database::get();

		$sql	= 'UPDATE %%AKS%% SET ankunft = ankunft + :time WHERE id = :acsId;';
		$db->update($sql, array(
			':time'		=> $timeDifference,
			':acsId'	=> $acsId,
		));

		$sql	= 'UPDATE %%FLEETS%%, %%FLEETS_EVENT%% SET
		fleet_start_time = fleet_start_time + :time,
		fleet_end_stay   = fleet_end_stay + :time,
		fleet_end_time   = fleet_end_time + :time,
		time             = time + :time
		WHERE fleet_group = :acsId AND fleet_id = fleetID;';

		$db->update($sql, array(
			':time'		=> $timeDifference,
			':acsId'	=> $acsId,
		));

        return true;
	}

	public static function GetCurrentFleets($userId, $fleetMission = 10, $thisMission = false)
	{
		if($thisMission)
		{
			$sql = 'SELECT COUNT(*) as state
			FROM %%FLEETS%%
			WHERE fleet_owner = :userId
			AND fleet_mission = :fleetMission;';
		}
		else
		{
			$sql = 'SELECT COUNT(*) as state
			FROM %%FLEETS%%
			WHERE fleet_owner = :userId
			AND fleet_mission != :fleetMission;';
		}

		$ActualFleets = Database::get()->selectSingle($sql, array(
			':userId'		=> $userId,
			':fleetMission'	=> $fleetMission,
		));
		return $ActualFleets['state'];
	}

	public static function SendFleetBack($USER, $FleetID)
	{
		$db				= Database::get();

		$sql			= 'SELECT start_time, fleet_start_time, fleet_mission, fleet_group, fleet_owner, fleet_mess FROM %%FLEETS%% WHERE fleet_id = :fleetId AND fleet_no_m_return = :fleetNoMReturn;';
		$fleetResult	= $db->selectSingle($sql, array(
			':fleetId'	=> $FleetID,
			':fleetNoMReturn'  => 0,
		));
        if($fleetResult == false){ $fleetResult = []; }
		if(empty($fleetResult['start_time'])) { $fleetResult['start_time'] = 0; }
		if(empty($fleetResult['fleet_start_time'])) { $fleetResult['fleet_start_time'] = 0; }
		if(empty($fleetResult['fleet_mission'])) { $fleetResult['fleet_mission'] = 0; }
		if(empty($fleetResult['fleet_group'])) { $fleetResult['fleet_group'] = 0; }
		if(empty($fleetResult['fleet_owner'])) { $fleetResult['fleet_owner'] = 0; }
		if(empty($fleetResult['fleet_mess'])) { $fleetResult['fleet_mess'] = 0; }

		if ($fleetResult['fleet_owner'] != $USER['id'] || $fleetResult['fleet_mess'] == 1)
		{
			return false;
		}

		$sqlWhere	= 'fleet_id';

		if($fleetResult['fleet_mission'] == 1 && $fleetResult['fleet_group'] != 0)
		{
			$sql		= 'SELECT COUNT(*) as state FROM %%USERS_ACS%% WHERE acsID = :acsId;';
			$isInGroup	= $db->selectSingle($sql, array(
				':acsId'	=> $fleetResult['fleet_group'],
			), 'state');

			if($isInGroup)
			{
				$sql = 'DELETE %%AKS%%, %%USERS_ACS%%
				FROM %%AKS%%
				LEFT JOIN %%USERS_ACS%% ON acsID = %%AKS%%.id
				WHERE %%AKS%%.id = :acsId;';

				$db->delete($sql, array(
					':acsId'	=> $fleetResult['fleet_group']
			  	));

				$FleetID	= $fleetResult['fleet_group'];
				$sqlWhere	= 'fleet_group';
			}
		}

		if(($fleetResult['fleet_mission'] == 5 || $fleetResult['fleet_mission'] == 16) && $fleetResult['fleet_mess'] == FLEET_HOLD) {
			$fleetEndTime	= ($fleetResult['fleet_start_time'] - $fleetResult['start_time']) + TIMESTAMP;
		}else{
			$fleetEndTime	= (TIMESTAMP - $fleetResult['start_time']) + TIMESTAMP;
		}

		$sql	= 'UPDATE %%FLEETS%%, %%FLEETS_EVENT%% SET
		fleet_group			= :fleetGroup,
		fleet_end_stay		= :endStayTime,
		fleet_end_time		= :endTime,
		fleet_mess			= :fleetState,
		hasCanceled			= :hasCanceled,
		time				= :endTime
		WHERE '.$sqlWhere.' = :id AND fleet_id = fleetID;';

		$db->update($sql, array(
			':id'			=> $FleetID,
			':endStayTime'	=> TIMESTAMP,
			':endTime'		=> $fleetEndTime,
			':fleetGroup'	=> 0,
			':hasCanceled'	=> 1,
			':fleetState'	=> FLEET_RETURN
		));

		$sql	= 'UPDATE %%LOG_FLEETS%% SET
		fleet_end_stay	= :endStayTime,
		fleet_end_time	= :endTime,
		fleet_mess		= :fleetState,
		fleet_state		= 2
		WHERE '.$sqlWhere.' = :id;';

		$db->update($sql, array(
			':id'			=> $FleetID,
			':endStayTime'	=> TIMESTAMP,
			':endTime'		=> $fleetEndTime,
			':fleetState'	=> FLEET_RETURN
		));

		return true;
	}

	public static function GetFleetShipInfo($FleetArray, $Player)
	{
		$FleetInfo	= array();
		foreach ($FleetArray as $ShipID => $Amount) {
			$FleetInfo[$ShipID]	= array('consumption' => self::GetShipConsumption($ShipID, $Player), 'speed' => self::GetFleetMaxSpeed($ShipID, $Player), 'amount' => floatToString($Amount));
		}
		return $FleetInfo;
	}

	public static function GotoFleetPage($Code = 0)
	{
		global $LNG;
		if(Config::get()->debug == 1)
		{
			$temp = debug_backtrace();
			echo str_replace($_SERVER["DOCUMENT_ROOT"],'.',$temp[0]['file'])." on ".$temp[0]['line']. " | Code: ".$Code." | Error: ".(isset($LNG['fl_send_error'][$Code]) ? $LNG['fl_send_error'][$Code] : '');
			exit;
		}

		HTTP::redirectTo('game.php?page=fleetTable&code='.$Code);
	}

	public static function GetAvailableMissions($USER, $MissionInfo, $GetInfoPlanet)
	{
		$YourPlanet				= (!empty($GetInfoPlanet['id_owner']) && $GetInfoPlanet['id_owner'] == $USER['id']) ? true : false;
		$UsedPlanet				= (!empty($GetInfoPlanet['id_owner'])) ? true : false;
		$availableMissions		= array();

		if ($MissionInfo['planet'] == (Config::get($USER['universe'])->max_planets + 1) && isModuleAvailable(MODULE_MISSION_EXPEDITION))
			$availableMissions[]	= 15;
		elseif ($MissionInfo['planet'] == (Config::get($USER['universe'])->max_planets + 2) && isModuleAvailable(MODULE_MISSION_TRADE))
			$availableMissions[]	= 16;
		elseif ($MissionInfo['planettype'] == 2) {
			if ((isset($MissionInfo['Ship'][209]) || isset($MissionInfo['Ship'][219])) && isModuleAvailable(MODULE_MISSION_RECYCLE) && !($GetInfoPlanet['der_metal'] == 0 && $GetInfoPlanet['der_crystal'] == 0))
				$availableMissions[]	= 8;
		} else {
			if (!$UsedPlanet) {
				if (isset($MissionInfo['Ship'][208]) && $MissionInfo['planettype'] == 1 && isModuleAvailable(MODULE_MISSION_COLONY))
					$availableMissions[]	= 7;
				if((isset($MissionInfo['Ship'][209]) || isset($MissionInfo['Ship'][219])) && $MissionInfo['planettype'] == 1)
					$availableMissions[]	= 18;
			} else {
				if(isModuleAvailable(MODULE_MISSION_TRANSPORT)) {
					$MissionInfo['planet'];
					$availableMissions[]	= 3;
				}

				if (!$YourPlanet && self::OnlyShipByID($MissionInfo['Ship'], 210) && isModuleAvailable(MODULE_MISSION_SPY))
					$availableMissions[]	= 6;

				if (!$YourPlanet) {
					if(isModuleAvailable(MODULE_MISSION_TRANSFER)) {
						$availableMissions[]	= 17;
					}

					if(isModuleAvailable(MODULE_MISSION_ATTACK))
						$availableMissions[]	= 1;
					if(isModuleAvailable(MODULE_MISSION_HOLD))
						$availableMissions[]	= 5;}

				elseif(isModuleAvailable(MODULE_MISSION_STATION)) {
					$availableMissions[]	= 4;}

				if (!empty($MissionInfo['IsAKS']) && !$YourPlanet && isModuleAvailable(MODULE_MISSION_ATTACK) && isModuleAvailable(MODULE_MISSION_ACS))
					$availableMissions[]	= 2;

				if (!$YourPlanet && $MissionInfo['planettype'] == 3 && isset($MissionInfo['Ship'][214]) && isModuleAvailable(MODULE_MISSION_DESTROY))
					$availableMissions[]	= 9;

				if ($YourPlanet && $MissionInfo['planettype'] == 3 && self::OnlyShipByID($MissionInfo['Ship'], 220) && isModuleAvailable(MODULE_MISSION_DARKMATTER))
					$availableMissions[]	= 11;
			}
		}

		return $availableMissions;
	}

	public static function CheckBash($Target)
	{
		global $USER;

		$PlanetOwner = Database::get()->selectSingle('SELECT id_owner FROM %%PLANETS%% where id = :id', array(
			':id'		=> $Target,
		), 'id_owner');

		$Inactivity = Database::get()->selectSingle('SELECT onlinetime FROM %%USERS%% where id = :id', array(
			':id'		=> $PlanetOwner,
		), 'onlinetime');

		if($Inactivity < TIMESTAMP - INACTIVE)
		{
			return false;
		}

		if(!BASH_ON)
		{
			return false;
		}

		$sql	= 'SELECT COUNT(*) as state
		FROM %%LOG_FLEETS%%
		WHERE fleet_owner = :fleetOwner
		AND fleet_end_id = :fleetEndId
		AND fleet_state != :fleetState
		AND fleet_start_time > :fleetStartTime
		AND fleet_mission IN (1,2,9);';

		$Count	= Database::get()->selectSingle($sql, array(
			':fleetOwner'		=> $USER['id'],
			':fleetEndId'		=> $Target,
			':fleetState'		=> 2,
			':fleetStartTime'	=> (TIMESTAMP - BASH_TIME),
		));

		return $Count['state'] >= BASH_COUNT;
	}

	/**
	 * All fleet launches in the universe share a MySQL named lock with the
	 * eventual Alien planet removal. The remover MUST acquire the exact same
	 * lock and re-check relevant fleets before deleting anything.
	 * This guard does not perform any planet removal.
	 */
	public static function sendFleet(
	    $fleetArray,
	    $fleetMission,
	    $fleetStartOwner,
	    $fleetStartPlanetID,
	    $fleetStartPlanetGalaxy,
	    $fleetStartPlanetSystem,
	    $fleetStartPlanetPlanet,
	    $fleetStartPlanetType,
	    $fleetTargetOwner,
	    $fleetTargetPlanetID,
	    $fleetTargetPlanetGalaxy,
	    $fleetTargetPlanetSystem,
	    $fleetTargetPlanetPlanet,
	    $fleetTargetPlanetType,
	    $fleetResource,
	    $fleetStartTime,
	    $fleetStayTime,
	    $fleetEndTime,
	    $fleetGroup = 0,
	    $missileTarget = 0,
	    $fleetNoMReturn = 0,
	    $consumption = 0
	) {
	    // A lock failure must fail closed, before ships/resources are deducted.
	    $universe = (int)Universe::current();
	    if ($universe < 1) {
	        throw new RuntimeException('No valid universe for fleet launch.');
	    }
	    $db = Database::get();
	    $lockName = 'alien-fleet-u' . $universe;
	    $locked = $db->selectSingle(
	        'SELECT GET_LOCK(:lockName, 5) AS acquired',
	        [':lockName' => $lockName],
	        'acquired'
	    );
	    if ((int)$locked !== 1) {
	        throw new RuntimeException('Fleet launch temporarily unavailable (Alien fleet lock).');
	    }

	    try {
	        // Compare coordinates AND type. Do not trust a client-supplied target ID.
	        // A reserved Alien position must never receive another incoming flight.
	        if ((int)$fleetTargetPlanetType === 1) {
	            $blocked = $db->selectSingle(
	                "SELECT id FROM %%ALIEN_EVENTS%%
	                 WHERE universe = :universe AND galaxy = :galaxy
	                   AND system = :system AND planet = :planet
	                   AND status IN ('planned', 'retreating') LIMIT 1",
	                [':universe' => $universe,
	                 ':galaxy' => (int)$fleetTargetPlanetGalaxy,
	                 ':system' => (int)$fleetTargetPlanetSystem,
	                 ':planet' => (int)$fleetTargetPlanetPlanet]
	            );
	            if (is_array($blocked)) {
	                throw new RuntimeException('Alien planet is withdrawing; new fleet missions are blocked.');
	            }

	            // Fail closed if an Alien NPC planet exists without exactly one
	            // matching, active Alien event (avoid launching into a broken state).
	            $alienPlanet = $db->selectSingle(
	                'SELECT p.id
	                 FROM %%PLANETS%% p
	                 INNER JOIN %%USERS%% u ON u.id = p.id_owner
	                 WHERE p.universe = :universe AND p.galaxy = :galaxy
	                   AND p.system = :system AND p.planet = :planet
	                   AND p.planet_type = 1 AND u.is_alien_npc = 1
	                 LIMIT 1',
	                [':universe' => $universe,
	                 ':galaxy' => (int)$fleetTargetPlanetGalaxy,
	                 ':system' => (int)$fleetTargetPlanetSystem,
	                 ':planet' => (int)$fleetTargetPlanetPlanet]
	            );
	            if (is_array($alienPlanet)) {
	                $count = $db->selectSingle(
	                    "SELECT COUNT(*) AS amount FROM %%ALIEN_EVENTS%%
	                     WHERE universe = :universe AND planet_id = :planetId
	                       AND galaxy = :galaxy AND system = :system
	                       AND planet = :planet AND status = 'active'",
	                    [':universe' => $universe,
	                     ':planetId' => (int)$alienPlanet['id'],
	                     ':galaxy' => (int)$fleetTargetPlanetGalaxy,
	                     ':system' => (int)$fleetTargetPlanetSystem,
	                     ':planet' => (int)$fleetTargetPlanetPlanet],
	                    'amount'
	                );
	                if ((int)$count !== 1) {
	                    throw new RuntimeException('Alien planet is not accepting fleet missions.');
	                }
	            }
	        }

	        // An Alien NPC must also not start new flights after its own planet
	        // enters retreating; compare start planet ID, not only coordinates.
	        $sourceBlocked = $db->selectSingle(
	            "SELECT e.id FROM %%ALIEN_EVENTS%% e
	             WHERE e.universe = :universe AND e.planet_id = :planetId
	               AND e.status IN ('planned', 'retreating') LIMIT 1",
	            [':universe' => $universe, ':planetId' => (int)$fleetStartPlanetID]
	        );
	        if (is_array($sourceBlocked)) {
	            throw new RuntimeException('Alien planet is withdrawing; outgoing fleets are blocked.');
	        }

	        // Preserve the original atomic ship-debit and fleet log logic.
	        return self::sendFleetWithoutAlienGuard(
	            $fleetArray, $fleetMission, $fleetStartOwner,
	            $fleetStartPlanetID, $fleetStartPlanetGalaxy,
	            $fleetStartPlanetSystem, $fleetStartPlanetPlanet,
	            $fleetStartPlanetType, $fleetTargetOwner,
	            $fleetTargetPlanetID, $fleetTargetPlanetGalaxy,
	            $fleetTargetPlanetSystem, $fleetTargetPlanetPlanet,
	            $fleetTargetPlanetType, $fleetResource, $fleetStartTime,
	            $fleetStayTime, $fleetEndTime, $fleetGroup, $missileTarget,
	            $fleetNoMReturn, $consumption
	        );
	    } finally {
	        // RELEASE_LOCK uses the same PDO/MySQL connection as GET_LOCK.
	        try {
	            $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
	                [':lockName' => $lockName], 'released');
	        } catch (\Throwable $e) {
	            error_log('[ALIEN FLEET GUARD] Could not release lock: ' . $e->getMessage());
	        }
	    }
	}

	private static function sendFleetWithoutAlienGuard(
    $fleetArray,
    $fleetMission,
    $fleetStartOwner,
    $fleetStartPlanetID,
    $fleetStartPlanetGalaxy,
    $fleetStartPlanetSystem,
    $fleetStartPlanetPlanet,
    $fleetStartPlanetType,
    $fleetTargetOwner,
    $fleetTargetPlanetID,
    $fleetTargetPlanetGalaxy,
    $fleetTargetPlanetSystem,
    $fleetTargetPlanetPlanet,
    $fleetTargetPlanetType,
    $fleetResource,
    $fleetStartTime,
    $fleetStayTime,
    $fleetEndTime,
    $fleetGroup = 0,
    $missileTarget = 0,
    $fleetNoMReturn = 0,
    $consumption = 0
) {
    global $resource;

    $db = Database::get();

    /*
     * -------------------------------------------------
     * FLOTTENDATEN VORBEREITEN
     * -------------------------------------------------
     */
    $fleetShipCount = 0;
    $fleetData      = array();

    $params = array(
        ':planetId'        => (int)$fleetStartPlanetID,
        ':fleetStartOwner' => (int)$fleetStartOwner,
    );

    $planetQuery = array();
    $planetWhere = array();

    /*
     * -------------------------------------------------
     * SCHIFFE
     * -------------------------------------------------
     *
     * Wichtig:
     *
     * Für jedes Schiff wird nicht nur der Abzug erzeugt,
     * sondern gleichzeitig geprüft, ob die gewünschte
     * Anzahl JETZT noch auf dem Planeten vorhanden ist.
     *
     * Dadurch können zwei gleichzeitig laufende
     * Bot-Aktionen nicht dieselben Schiffe benutzen.
     */
    foreach ($fleetArray as $ShipID => $ShipCount)
    {
        $ShipID    = (int)$ShipID;
        $ShipCount = (int)$ShipCount;

        /*
         * Ungültige / leere Einträge überspringen.
         */
        if (
            $ShipCount <= 0 ||
            empty($resource[$ShipID])
        ) {
            continue;
        }

        $column = $resource[$ShipID];

        /*
         * Flottendaten für uni1_fleets.
         */
        $fleetData[] = $ShipID . ',' . floatToString($ShipCount);

        /*
         * Tatsächliche Gesamtzahl der gültigen Schiffe.
         */
        $fleetShipCount += $ShipCount;

        /*
         * Unterschiedliche Parameternamen für SET und WHERE.
         *
         * Das ist mit PDO sicherer als denselben Named
         * Parameter mehrfach in einer Query zu benutzen.
         */
        $setParam   = ':ship_' . $ShipID;
        $checkParam = ':check_ship_' . $ShipID;

        /*
         * Schiff abziehen.
         */
        $planetQuery[] =
            $column . ' = ' .
            $column . ' - ' .
            $setParam;

        /*
         * Nur dann abziehen, wenn die Schiffe aktuell
         * wirklich noch vorhanden sind.
         */
        $planetWhere[] =
            $column . ' >= ' .
            $checkParam;

        $params[$setParam]   = $ShipCount;
        $params[$checkParam] = $ShipCount;
    }

    /*
     * -------------------------------------------------
     * KEINE GÜLTIGEN SCHIFFE
     * -------------------------------------------------
     */
    if (
        empty($planetQuery) ||
        $fleetShipCount <= 0
    ) {
        return false;
    }

    /*
     * -------------------------------------------------
     * TREIBSTOFF
     * -------------------------------------------------
     */
    if ($consumption > 0)
    {
        $consumption = (int)$consumption;

        /*
         * Deuterium für den Flug abziehen.
         */
        $planetQuery[] =
            $resource[903] . ' = ' .
            $resource[903] . ' - :fleetConsumption';

        /*
         * Auch das Deuterium muss zum Zeitpunkt des
         * tatsächlichen Updates noch vorhanden sein.
         */
        $planetWhere[] =
            $resource[903] . ' >= :checkFleetConsumption';

        $params[':fleetConsumption'] =
            $consumption;

        $params[':checkFleetConsumption'] =
            $consumption;
    }

    /*
     * -------------------------------------------------
     * ATOMARER SCHIFFSABZUG
     * -------------------------------------------------
     *
     * Prüfung UND Abzug erfolgen mit EINEM UPDATE.
     *
     * Beispiel:
     *
     * Expedition plant 3 große Transporter.
     *
     * ResourceTransfer nimmt vorher 2 davon.
     *
     * Dann schlägt:
     *
     * big_ship_cargo >= 3
     *
     * fehl.
     *
     * Es werden 0 Zeilen aktualisiert.
     *
     * Damit entsteht kein negativer Schiffswert.
     */
    $sql =
        'UPDATE %%PLANETS%%
         SET ' . implode(', ', $planetQuery) . '
         WHERE id = :planetId
           AND id_owner = :fleetStartOwner';

    if (!empty($planetWhere))
    {
        $sql .=
            ' AND ' .
            implode(' AND ', $planetWhere);
    }

    $sql .= ';';

    $db->update(
        $sql,
        $params
    );

    /*
     * -------------------------------------------------
     * PRÜFEN, OB DER ABZUG ERFOLGREICH WAR
     * -------------------------------------------------
     *
     * rowCount() == 1:
     * Planet wurde erfolgreich aktualisiert.
     *
     * rowCount() == 0:
     * Schiffe oder Deuterium wurden zwischenzeitlich
     * von einer anderen Aktion verwendet.
     *
     * In diesem Fall KEINE Flotte erzeugen.
     */
    if ((int)$db->rowCount() !== 1)
    {
        return false;
    }

    /*
     * -------------------------------------------------
     * FLOTTE EINTRAGEN
     * -------------------------------------------------
     */
    $sql = 'INSERT INTO %%FLEETS%% SET
        fleet_owner                 = :fleetStartOwner,
        fleet_target_owner          = :fleetTargetOwner,
        fleet_mission               = :fleetMission,
        fleet_amount                = :fleetShipCount,
        fleet_array                 = :fleetData,
        fleet_universe              = :universe,
        fleet_start_time            = :fleetStartTime,
        fleet_end_stay              = :fleetStayTime,
        fleet_end_time              = :fleetEndTime,
        fleet_start_id              = :fleetStartPlanetID,
        fleet_start_galaxy          = :fleetStartPlanetGalaxy,
        fleet_start_system          = :fleetStartPlanetSystem,
        fleet_start_planet          = :fleetStartPlanetPlanet,
        fleet_start_type            = :fleetStartPlanetType,
        fleet_end_id                = :fleetTargetPlanetID,
        fleet_end_galaxy            = :fleetTargetPlanetGalaxy,
        fleet_end_system            = :fleetTargetPlanetSystem,
        fleet_end_planet            = :fleetTargetPlanetPlanet,
        fleet_end_type              = :fleetTargetPlanetType,
        fleet_resource_metal        = :fleetResource901,
        fleet_resource_crystal      = :fleetResource902,
        fleet_resource_deuterium    = :fleetResource903,
        fleet_no_m_return           = :fleetNoMReturn,
        fleet_group                 = :fleetGroup,
        fleet_target_obj            = :missileTarget,
        start_time                  = :timestamp;';

    $db->insert(
        $sql,
        array(
            ':fleetStartOwner'          => $fleetStartOwner,
            ':fleetTargetOwner'         => $fleetTargetOwner,
            ':fleetMission'             => $fleetMission,
            ':fleetShipCount'           => $fleetShipCount,
            ':fleetData'                => implode(';', $fleetData),

            ':fleetStartTime'           => $fleetStartTime,
            ':fleetStayTime'            => $fleetStayTime,
            ':fleetEndTime'             => $fleetEndTime,

            ':fleetStartPlanetID'       => $fleetStartPlanetID,
            ':fleetStartPlanetGalaxy'   => $fleetStartPlanetGalaxy,
            ':fleetStartPlanetSystem'   => $fleetStartPlanetSystem,
            ':fleetStartPlanetPlanet'   => $fleetStartPlanetPlanet,
            ':fleetStartPlanetType'     => $fleetStartPlanetType,

            ':fleetTargetPlanetID'      => $fleetTargetPlanetID,
            ':fleetTargetPlanetGalaxy'  => $fleetTargetPlanetGalaxy,
            ':fleetTargetPlanetSystem'  => $fleetTargetPlanetSystem,
            ':fleetTargetPlanetPlanet'  => $fleetTargetPlanetPlanet,
            ':fleetTargetPlanetType'    => $fleetTargetPlanetType,

            ':fleetResource901'         => $fleetResource[901],
            ':fleetResource902'         => $fleetResource[902],
            ':fleetResource903'         => $fleetResource[903],

            ':fleetNoMReturn'           => $fleetNoMReturn,
            ':fleetGroup'               => $fleetGroup,
            ':missileTarget'            => $missileTarget,

            ':timestamp'                => TIMESTAMP,
            ':universe'                 => Universe::current(),
        )
    );

    $fleetId = $db->lastInsertId();

    /*
     * -------------------------------------------------
     * FLEET EVENT
     * -------------------------------------------------
     */
    $sql = 'INSERT INTO %%FLEETS_EVENT%% SET
        fleetID = :fleetId,
        `time` = :endTime;';

    $db->insert(
        $sql,
        array(
            ':fleetId' => $fleetId,
            ':endTime' => $fleetStartTime,
        )
    );

    /*
     * -------------------------------------------------
     * FLEET LOG
     * -------------------------------------------------
     */
    $sql = 'INSERT INTO %%LOG_FLEETS%% SET
        fleet_id                    = :fleetId,
        fleet_owner                 = :fleetStartOwner,
        fleet_target_owner          = :fleetTargetOwner,
        fleet_mission               = :fleetMission,
        fleet_amount                = :fleetShipCount,
        fleet_array                 = :fleetData,
        fleet_universe              = :universe,
        fleet_start_time            = :fleetStartTime,
        fleet_end_stay              = :fleetStayTime,
        fleet_end_time              = :fleetEndTime,
        fleet_start_id              = :fleetStartPlanetID,
        fleet_start_galaxy          = :fleetStartPlanetGalaxy,
        fleet_start_system          = :fleetStartPlanetSystem,
        fleet_start_planet          = :fleetStartPlanetPlanet,
        fleet_start_type            = :fleetStartPlanetType,
        fleet_end_id                = :fleetTargetPlanetID,
        fleet_end_galaxy            = :fleetTargetPlanetGalaxy,
        fleet_end_system            = :fleetTargetPlanetSystem,
        fleet_end_planet            = :fleetTargetPlanetPlanet,
        fleet_end_type              = :fleetTargetPlanetType,
        fleet_resource_metal        = :fleetResource901,
        fleet_resource_crystal      = :fleetResource902,
        fleet_resource_deuterium    = :fleetResource903,
        fleet_no_m_return           = :fleetNoMReturn,
        fleet_group                 = :fleetGroup,
        fleet_target_obj            = :missileTarget,
        start_time                  = :timestamp;';

    $db->insert(
        $sql,
        array(
            ':fleetId'                  => $fleetId,

            ':fleetStartOwner'          => $fleetStartOwner,
            ':fleetTargetOwner'         => $fleetTargetOwner,
            ':fleetMission'             => $fleetMission,
            ':fleetShipCount'           => $fleetShipCount,
            ':fleetData'                => implode(';', $fleetData),

            ':fleetStartTime'           => $fleetStartTime,
            ':fleetStayTime'            => $fleetStayTime,
            ':fleetEndTime'             => $fleetEndTime,

            ':fleetStartPlanetID'       => $fleetStartPlanetID,
            ':fleetStartPlanetGalaxy'   => $fleetStartPlanetGalaxy,
            ':fleetStartPlanetSystem'   => $fleetStartPlanetSystem,
            ':fleetStartPlanetPlanet'   => $fleetStartPlanetPlanet,
            ':fleetStartPlanetType'     => $fleetStartPlanetType,

            ':fleetTargetPlanetID'      => $fleetTargetPlanetID,
            ':fleetTargetPlanetGalaxy'  => $fleetTargetPlanetGalaxy,
            ':fleetTargetPlanetSystem'  => $fleetTargetPlanetSystem,
            ':fleetTargetPlanetPlanet'  => $fleetTargetPlanetPlanet,
            ':fleetTargetPlanetType'    => $fleetTargetPlanetType,

            ':fleetResource901'         => $fleetResource[901],
            ':fleetResource902'         => $fleetResource[902],
            ':fleetResource903'         => $fleetResource[903],

            ':fleetNoMReturn'           => $fleetNoMReturn,
            ':fleetGroup'               => $fleetGroup,
            ':missileTarget'            => $missileTarget,

            ':timestamp'                => TIMESTAMP,
            ':universe'                 => Universe::current(),
        )
    );

    return $fleetId;
}
}
