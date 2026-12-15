<?php
/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @link https://github.com/jkroepke/2Moons
 * @licence MIT
 * @https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */
/**
 * ADDON MOD AlienPlanet
 **/
declare(strict_types=1);

final class AlienCounterAttackPreflight
{
    /** @param array<int,int> $plannedFleet @return array<string,mixed> */
    public static function inspect($db, int $universe, int $eventId,
        int $attackerId, int $targetPlanetId, array $plannedFleet): array
    {
        $result = [
            'mode' => 'read_only',
            'event_id' => $eventId,
            'source_planet_id' => null,
            'source_coords' => null,
            'npc_owner_id' => null,
            'event_active' => false,
            'target_verified' => false,
            'available_ships' => [],
            'missing_ships' => [],
            'npc_active_fleets' => null,
            'can_supply_planned_fleet' => false,
            'fleet_start_allowed' => false,
            'reason' => null,
        ];
        if ($universe < 1 || $eventId < 1 || $attackerId < 1 || $targetPlanetId < 1 || !$plannedFleet) {
            $result['reason'] = 'missing_event_or_target';
            return $result;
        }

        // Read the event by its exact ID: multiple Alien planets may coexist.
        $source = $db->selectSingle(
            "SELECT e.id AS event_id, e.status AS event_status, e.planet_id,
                    e.galaxy AS event_galaxy, e.system AS event_system,
                    e.planet AS event_planet, p.id_owner, p.galaxy, p.system,
                    p.planet, p.planet_type, p.destruyed,
                    p.light_hunter, p.heavy_hunter, p.crusher, p.battle_ship,
                    p.destructor, p.battleship,
                    u.is_alien_npc, u.is_bot, u.authlevel
             FROM %%ALIEN_EVENTS%% e
             INNER JOIN %%PLANETS%% p ON p.id = e.planet_id AND p.universe = e.universe
             INNER JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = e.universe
             WHERE e.id = :event AND e.universe = :universe LIMIT 1",
            [':event' => $eventId, ':universe' => $universe]
        );
        if (!is_array($source)) {
            $result['reason'] = 'alien_event_or_planet_not_found';
            return $result;
        }
        $result['source_planet_id'] = (int)$source['planet_id'];
        $result['source_coords'] = (int)$source['galaxy'] . ':' . (int)$source['system'] . ':' . (int)$source['planet'];
        $result['npc_owner_id'] = (int)$source['id_owner'];
        $result['event_active'] = (string)$source['event_status'] === 'active'
            && (int)$source['is_alien_npc'] === 1
            && (int)$source['is_bot'] === 0
            && (int)$source['authlevel'] === 0
            && (int)$source['planet_type'] === 1
            && (int)$source['destruyed'] === 0
            && (int)$source['galaxy'] === (int)$source['event_galaxy']
            && (int)$source['system'] === (int)$source['event_system']
            && (int)$source['planet'] === (int)$source['event_planet'];
        if (!$result['event_active']) {
            $result['reason'] = 'alien_event_not_active_or_not_matching';
            return $result;
        }

        // Validate that target is still a real, non-vacation player planet.
        $target = $db->selectSingle(
            'SELECT p.id, u.is_bot, u.is_alien_npc, u.urlaubs_modus
             FROM %%PLANETS%% p
             JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = p.universe
             WHERE p.id = :target AND p.universe = :universe AND p.id_owner = :attacker
               AND p.planet_type = 1 AND p.destruyed = 0 LIMIT 1',
            [':target' => $targetPlanetId, ':universe' => $universe, ':attacker' => $attackerId]
        );
        $result['target_verified'] = is_array($target)
            && (int)$target['is_bot'] === 0
            && (int)$target['is_alien_npc'] === 0
            && (int)($target['urlaubs_modus'] ?? 0) === 0;
        if (!$result['target_verified']) {
            $result['reason'] = 'target_invalid_or_on_vacation';
            return $result;
        }

        // These are the *actual* stationary ships, not artificially assumed ships.
        $columns = [
            204 => 'light_hunter', 205 => 'heavy_hunter', 206 => 'crusher',
            207 => 'battle_ship', 213 => 'destructor', 215 => 'battleship',
        ];
        foreach ($plannedFleet as $shipId => $wanted) {
            $shipId = (int)$shipId;
            $wanted = (int)$wanted;
            if ($wanted <= 0 || !isset($columns[$shipId])) {
                $result['reason'] = 'unsupported_ship_type';
                return $result;
            }
            $have = max(0, (int)($source[$columns[$shipId]] ?? 0));
            $result['available_ships'][(string)$shipId] = $have;
            if ($wanted > $have) {
                $result['missing_ships'][(string)$shipId] = $wanted - $have;
            }
        }
        $result['can_supply_planned_fleet'] = !$result['missing_ships'];

        // Existing NPC flights matter for retreat/deletion handling.
        $fleetCount = $db->selectSingle(
            'SELECT COUNT(*) AS amount FROM %%FLEETS%%
             WHERE fleet_universe = :universe AND fleet_owner = :npc',
            [':universe' => $universe, ':npc' => (int)$source['id_owner']]
        );
        $result['npc_active_fleets'] = is_array($fleetCount) ? (int)$fleetCount['amount'] : null;
        $result['reason'] = $result['can_supply_planned_fleet']
            ? 'ships_present_but_real_launch_not_implemented'
            : 'missing_ships_on_alien_planet';

        return $result;
    }
}