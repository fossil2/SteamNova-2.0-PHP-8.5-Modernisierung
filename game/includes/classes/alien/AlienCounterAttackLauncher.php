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

final class AlienCounterAttackLauncher
{
    /**
     * Automatic live starts are OFF by default in uni1_alien_settings.
     * They may be enabled ONLY through the CSRF-protected admin action.
     * No queue ID is hardcoded; each queued attack is handled once by the
     * existing queue journal and atomic claim checks.
     */
    public static function isLiveEnabled(): bool
    {
        return self::isLiveEnabledInUniverse((int) Universe::current());
    }

    private static function isLiveEnabledInUniverse(int $universe): bool
    {
        if ($universe < 1) {
            return false;
        }
        try {
            $enabled = Database::get()->selectSingle(
                'SELECT real_counterattacks_enabled FROM %%ALIEN_SETTINGS%% '
                . 'WHERE universe = :universe LIMIT 1',
                [':universe' => $universe],
                'real_counterattacks_enabled'
            );
            // Fail closed on missing row, missing column, or unexpected value.
            return (string)$enabled === '1';
        } catch (\Throwable $e) {
            error_log('[ALIEN LIVE CONFIG] Read failed; simulation only: ' . $e->getMessage());
            return false;
        }
    }

    public static function isLiveEnabledForQueue(int $queueId, int $universe): bool
    {
        return $queueId > 0 && self::isLiveEnabledInUniverse($universe);
    }

    private const SHIP_COLUMNS = [
        204 => 'light_hunter', 205 => 'heavy_hunter', 206 => 'crusher',
        207 => 'battle_ship', 213 => 'destructor', 215 => 'battleship',
    ];

    /**
     * Consumes the SAME simulation object as the worker, never rolls again.
     * Caller MUST hold alien-create-uN lock; on live launch it also takes
     * alien-fleet-uN (the lock used by FleetFunctions::sendFleet/removal).
     */
    public static function process($db, array $row, array $simulation): array
    {
        $queueId  = (int)$row['id'];
        $universe = (int)$row['universe'];
        $liveAllowed = self::isLiveEnabledForQueue($queueId, $universe);
        $result = [
            'version' => '3F-6', 'queue_id' => $queueId,
            'simulation' => !$liveAllowed,
            'ships_created' => false, 'fleet_started' => false,
            'fleet_start_allowed' => false,
        ];
        if ($queueId < 1 || $universe < 1
            || ($simulation['simulation'] ?? null) !== true
            || ($simulation['fleet_start_allowed'] ?? null) !== false
            || empty($simulation['preflight']['event_active'])
            || empty($simulation['preflight']['target_verified'])) {
            throw new RuntimeException('Alien 3F2: invalid safety/preflight flags');
        }
        $fleet = [];
        foreach (($simulation['fleet'] ?? []) as $shipId => $amount) {
            $shipId = (int)$shipId;
            $amount = (int)$amount;
            if (!isset(self::SHIP_COLUMNS[$shipId]) || $amount <= 0) {
                throw new RuntimeException('Alien 3F2: invalid ship entry');
            }
            $fleet[$shipId] = $amount;
        }
        if (!$fleet) {
            throw new RuntimeException('Alien 3F2: empty fleet');
        }
        $event = $db->selectSingle(
            "SELECT e.planet_id, e.alien_type, p.id_owner, p.galaxy, p.system,
                    p.planet, p.planet_type, p.destruyed, u.is_alien_npc,
                    u.is_bot, u.authlevel
             FROM %%ALIEN_EVENTS%% e
             JOIN %%PLANETS%% p ON p.id = e.planet_id AND p.universe = e.universe
             JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = e.universe
             WHERE e.id = :event AND e.universe = :universe
               AND e.planet_id = :source AND e.status = 'active'
               AND e.alien_type = :level
               AND e.galaxy = p.galaxy AND e.system = p.system AND e.planet = p.planet
             LIMIT 1",
            [':event' => (int)$row['event_id'], ':universe' => $universe,
             ':source' => (int)$row['alien_planet_id'], ':level' => (int)$row['alien_level']]
        );
        if (!is_array($event) || (int)$event['planet_type'] !== 1
            || (int)$event['destruyed'] !== 0 || (int)$event['is_alien_npc'] !== 1
            || (int)$event['is_bot'] !== 0 || (int)$event['authlevel'] !== 0
            || (int)$event['id_owner'] !== (int)$simulation['preflight']['npc_owner_id']) {
            throw new RuntimeException('Alien 3F2: source invalid or retreating');
        }
        $target = $db->selectSingle(
            'SELECT p.id, p.id_owner, p.galaxy, p.system, p.planet,
                    p.planet_type, p.destruyed, u.is_bot, u.is_alien_npc,
                    u.urlaubs_modus
             FROM %%PLANETS%% p
             JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = p.universe
             WHERE p.id = :target AND p.universe = :universe AND p.id_owner = :owner
             LIMIT 1',
            [':target' => (int)$row['target_planet_id'], ':universe' => $universe,
             ':owner' => (int)$row['attacker_id']]
        );
        if (!is_array($target) || (int)$target['planet_type'] !== 1
            || (int)$target['destruyed'] !== 0 || (int)$target['is_bot'] !== 0
            || (int)$target['is_alien_npc'] !== 0
            || (int)$target['urlaubs_modus'] !== 0) {
            throw new RuntimeException('Alien 3F2: target invalid/vacation');
        }
        require_once ROOT_PATH . 'includes/classes/class.FleetFunctions.php';
        $npc = $db->selectSingle(
            'SELECT * FROM %%USERS%% WHERE id = :npc AND universe = :universe LIMIT 1',
            [':npc' => (int)$event['id_owner'], ':universe' => $universe]
        );
        if (!is_array($npc)) {
            throw new RuntimeException('Alien 3F2: NPC user not found');
        }
        if (empty($GLOBALS['pricelist']) || !is_array($GLOBALS['pricelist'])) {
            throw new RuntimeException('Alien 3F2: pricelist not loaded');
        }
        $npc['factor'] = getFactors($npc, 'basic', time());
        $distance = FleetFunctions::GetTargetDistance(
            [(int)$event['galaxy'], (int)$event['system'], (int)$event['planet']],
            [(int)$target['galaxy'], (int)$target['system'], (int)$target['planet']]
        );
        $speed = FleetFunctions::GetFleetMaxSpeed($fleet, $npc);
        $gameSpeed = FleetFunctions::GetGameSpeedFactor();
        if ($speed <= 0 || $gameSpeed <= 0) {
            throw new RuntimeException('Alien 3F2: invalid speed/game speed');
        }
        $duration = (int)ceil(FleetFunctions::GetMissionDuration(10, $speed, $distance, $gameSpeed, $npc));
        $consumption = max(0, (int)FleetFunctions::GetFleetConsumption($fleet, $duration, $distance, $npc, $gameSpeed));
        $plan = [
            'queue_id' => $queueId,
            'event_id' => (int)$row['event_id'],
            'level' => (int)$row['alien_level'],
            'type' => (string)($simulation['type'] ?? 'unknown'),
            'fleet' => $fleet,
            'source_planet_id' => (int)$event['planet_id'],
            'npc_owner_id' => (int)$event['id_owner'],
            'source_coords' => [(int)$event['galaxy'], (int)$event['system'], (int)$event['planet']],
            'target_planet_id' => (int)$target['id'],
            'target_owner_id' => (int)$target['id_owner'],
            'target_coords' => [(int)$target['galaxy'], (int)$target['system'], (int)$target['planet']],
            'distance' => $distance,
            'max_fleet_speed' => $speed,
            'duration_seconds_one_way' => $duration,
            'consumption_estimate' => $consumption,
            'fuel_source' => 'alien_planet',
            'fuel_staged_only_if_live' => true,
            'mission' => 1,
        ];
        $encoded = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        // InnoDB uniqueness on (universe,queue_id) prevents duplicate plans.
        $db->insert(
            "INSERT IGNORE INTO uni1_alien_attack_launches
             (universe, queue_id, event_id, alien_planet_id, npc_owner_id,
              target_planet_id, plan_json, phase, created_at, updated_at)
             VALUES (:universe,:queue,:event,:planet,:npc,:target,:plan,'planned',:now,:now2)",
            [':universe' => $universe, ':queue' => $queueId,
             ':event' => (int)$row['event_id'], ':planet' => (int)$event['planet_id'],
             ':npc' => (int)$event['id_owner'], ':target' => (int)$target['id'],
             ':plan' => $encoded, ':now' => time(), ':now2' => time()]
        );
        $saved = $db->selectSingle(
            'SELECT id, plan_json, phase FROM uni1_alien_attack_launches
             WHERE universe = :universe AND queue_id = :queue LIMIT 1',
            [':universe' => $universe, ':queue' => $queueId]
        );
        if (!is_array($saved) || (string)$saved['plan_json'] !== $encoded) {
            throw new RuntimeException('Alien 3F2: existing plan differs; manual review required');
        }
        $result += $plan;
        $result['phase'] = $saved['phase'];
        // Read-only staging check. Never creates ships, resources or a fleet.
        // Actual readiness must still be revalidated under locks for live launch.
        if (!$liveAllowed) {
            $result['staging_preview'] = self::previewStaging($db, $plan, (string)$saved['phase']);
        }
        $result['reason'] = 'dry_run_only_no_launch';
        if (!$liveAllowed) {
            return $result;
        }
        // Fail closed on any existing/uncertain attempt, even before acquiring
        // the live fleet lock. startLive rechecks under both named locks.
        $audit = self::auditLaunchJournal($db, $plan, (string)$saved['phase']);
        if (!$audit['safe_to_prepare']) {
            throw new RuntimeException('Alien 3F5: launch journal requires manual review: ' . $audit['reason']);
        }
        // Only a clean, previously unlaunched queue may pass. A crash leaves
        // preparing/ships_added behind for manual reconciliation: never retry.
        return self::startLive($db, $row, $plan, (int)$saved['id']);
    }

    /**
     * Read-only prediction for the existing ship-free-planet staging rule.
     * Does not authorize a live start. The live path rechecks under its locks.
     */
    private static function previewStaging($db, array $plan, string $phase): array
    {
        $columns = array_values(self::SHIP_COLUMNS);
        $select = implode(', ', array_map(
            static fn (string $column): string => '`' . $column . '`',
            $columns
        ));
        $planet = $db->selectSingle(
            'SELECT id, id_owner, universe, planet_type, destruyed, deuterium, ' . $select .
            ' FROM %%PLANETS%% WHERE id = :planet AND id_owner = :npc AND universe = :universe LIMIT 1',
            [':planet' => (int)$plan['source_planet_id'],
             ':npc' => (int)$plan['npc_owner_id'],
             ':universe' => (int)Universe::current()]
        );
        $present = [];
        $allShipColumnsEmpty = is_array($planet);
        foreach (self::SHIP_COLUMNS as $shipId => $column) {
            $amount = is_array($planet) ? (int)$planet[$column] : 0;
            $present[$shipId] = $amount;
            if ($amount !== 0) {
                $allShipColumnsEmpty = false;
            }
        }
        $planetValid = is_array($planet)
            && (int)$planet['planet_type'] === 1
            && (int)$planet['destruyed'] === 0;
        $fleetCount = $db->selectSingle(
            'SELECT COUNT(*) AS amount FROM %%FLEETS%% WHERE fleet_universe=:universe AND fleet_owner=:npc',
            [':universe' => (int)Universe::current(), ':npc' => (int)$plan['npc_owner_id']],
            'amount'
        );
        // Preserve the live-path restriction: any NPC fleet blocks staging.
        $npcFleetsEmpty = (int)$fleetCount === 0;
        $audit = self::auditLaunchJournal($db, $plan, $phase);
        $ready = $planetValid && $allShipColumnsEmpty && $npcFleetsEmpty
            && $audit['safe_to_prepare'];

        return [
            'read_only' => true,
            'live_start_allowed' => false,
            'planet_valid' => $planetValid,
            'all_ship_columns_empty' => $allShipColumnsEmpty,
            'npc_active_fleets' => (int)$fleetCount,
            'journal_phase' => $phase,
            'launch_journal_audit' => $audit,
            'ready_for_staging_at_check_time' => $ready,
            'ship_stock_before' => $present,
            'would_add_ships' => $plan['fleet'],
            'would_add_deuterium' => (int)$plan['consumption_estimate'],
            'reason' => !$planetValid ? 'source_planet_invalid'
                : (!$allShipColumnsEmpty ? 'source_ships_not_empty'
                : (!$npcFleetsEmpty ? 'npc_fleets_present'
                : (!$audit['safe_to_prepare'] ? $audit['reason'] : 'ready_read_only'))),
        ];
    }

    /**
     * Read-only journal gate. In particular, a previous ships_added,
     * preparing, launched or uncertain attempt must never be treated as a
     * clean source merely because a planet's ship columns happen to be zero.
     * The unique (universe, queue_id) key must exist in the DB schema.
     */
    private static function auditLaunchJournal($db, array $plan, string $phase): array
    {
        $universe = (int)Universe::current();
        $queueId = (int)$plan['queue_id'];
        $eventId = (int)$plan['event_id'];
        $current = $db->selectSingle(
            'SELECT id, phase, fleet_id FROM uni1_alien_attack_launches
             WHERE universe=:universe AND queue_id=:queue LIMIT 1',
            [':universe' => $universe, ':queue' => $queueId]
        );
        $conflicts = $db->selectSingle(
            "SELECT COUNT(*) AS amount FROM uni1_alien_attack_launches
             WHERE universe=:universe AND event_id=:event AND queue_id<>:queue
               AND phase IN ('preparing','ships_added','launched','uncertain')",
            [':universe' => $universe, ':event' => $eventId, ':queue' => $queueId],
            'amount'
        );
        $currentIsPlanned = is_array($current)
            && (string)$current['phase'] === 'planned'
            && $phase === 'planned'
            && empty($current['fleet_id']);
        $safe = $currentIsPlanned && (int)$conflicts === 0;
        $reason = !is_array($current) ? 'launch_journal_missing'
            : (!$currentIsPlanned ? 'launch_journal_not_clean'
            : ((int)$conflicts !== 0 ? 'prior_or_uncertain_launch_exists' : 'journal_clean'));
        return [
            'read_only' => true,
            'safe_to_prepare' => $safe,
            'current_phase' => is_array($current) ? (string)$current['phase'] : null,
            'current_fleet_id' => is_array($current) && !empty($current['fleet_id'])
                ? (int)$current['fleet_id'] : null,
            'other_active_or_uncertain_launches' => (int)$conflicts,
            'reason' => $reason,
        ];
    }

    private static function startLive($db, array $row, array $plan, int $journalId): array
    {
        $universe = (int)$row['universe'];
        if ((int)Universe::current() !== $universe) {
            throw new RuntimeException('Alien 3F2: universe mismatch; live launch blocked');
        }
        $lockName = 'alien-fleet-u' . $universe;
        $lock = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired',
            [':name' => $lockName], 'acquired');
        if ((int)$lock !== 1) {
            throw new RuntimeException('Alien 3F2: fleet lock unavailable');
        }
        try {
            // Recheck the admin setting immediately before making any changes.
            // Disabling live starts must prevent new launches.
            if (!self::isLiveEnabledInUniverse($universe)) {
                throw new RuntimeException('Alien 3F2: live counterattacks disabled by admin');
            }
            // Revalidate journal under both locks (caller holds alien-create-uN).
            // Fail closed: no second preparation for an uncertain previous run.
            $audit = self::auditLaunchJournal($db, $plan, 'planned');
            if (!$audit['safe_to_prepare']) {
                throw new RuntimeException('Alien 3F5: journal not clean under locks: ' . $audit['reason']);
            }
            $event = $db->selectSingle(
                "SELECT e.id FROM %%ALIEN_EVENTS%% e
                 JOIN %%PLANETS%% p ON p.id = e.planet_id AND p.universe = e.universe
                 WHERE e.id = :event AND e.universe = :universe
                   AND e.status = 'active' AND e.planet_id = :source
                   AND e.galaxy = p.galaxy AND e.system = p.system AND e.planet = p.planet
                 LIMIT 1",
                [':event' => (int)$row['event_id'], ':universe' => $universe,
                 ':source' => (int)$plan['source_planet_id']]
            );
            if (!is_array($event)) {
                throw new RuntimeException('Alien 3F2: event changed before launch');
            }
            $claim = $db->update(
                "UPDATE uni1_alien_counterattacks SET status = 'preparing'
                 WHERE id = :queue AND universe = :universe AND status = 'queued'",
                [':queue' => (int)$row['id'], ':universe' => $universe]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: queue already claimed');
            }
            // Leave the queue in preparing on ANY uncertain error; never retry automatically.
            $db->update("UPDATE uni1_alien_attack_launches
                         SET phase='preparing', updated_at=:now
                         WHERE id=:id AND phase='planned'",
                [':now' => time(), ':id' => $journalId]);
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: launch journal claim failed');
            }
            // No other counterattack may prepare from this event at the same time.
            $other = $db->selectSingle(
                "SELECT COUNT(*) AS amount FROM uni1_alien_attack_launches
                 WHERE universe=:universe AND event_id=:event AND id<>:id
                   AND phase IN ('preparing','ships_added','launched','uncertain')",
                [':universe' => $universe, ':event' => (int)$row['event_id'], ':id' => $journalId],
                'amount'
            );
            if ((int)$other !== 0) {
                throw new RuntimeException('Alien 3F2: active/uncertain Alien launch on this event');
            }
            $fleetCount = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%FLEETS%%
                 WHERE fleet_universe=:universe AND fleet_owner=:npc',
                [':universe' => $universe, ':npc' => (int)$plan['npc_owner_id']], 'amount'
            );
            if ((int)$fleetCount !== 0) {
                throw new RuntimeException('Alien 3F2: NPC has a fleet; launch postponed for manual review');
            }
            // Only stage on a ship-free Alien planet; no normal/base defense touched.
            $conditions = [];
            $changes = [];
            $params = [':planet' => (int)$plan['source_planet_id'], ':npc' => (int)$plan['npc_owner_id']];
            foreach (self::SHIP_COLUMNS as $id => $column) {
                $conditions[] = '`' . $column . '` = 0';
                if (isset($plan['fleet'][$id])) {
                    $changes[] = '`' . $column . '` = `' . $column . '` + :ship' . $id;
                    $params[':ship' . $id] = (int)$plan['fleet'][$id];
                }
            }
            // Fuel is provided only for the outbound flight; regular debit is used.
            $changes[] = '`deuterium` = `deuterium` + :fuel';
            $params[':fuel'] = (int)$plan['consumption_estimate'];
            $sql = 'UPDATE %%PLANETS%% SET ' . implode(', ', $changes)
                 . ' WHERE id=:planet AND id_owner=:npc AND planet_type=1 AND destruyed=0 AND '
                 . implode(' AND ', $conditions);
            $db->update($sql, $params);
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: source ships not empty, preparation refused');
            }
            $db->update("UPDATE uni1_alien_attack_launches
                         SET phase='ships_added', updated_at=:now WHERE id=:id AND phase='preparing'",
                [':now' => time(), ':id' => $journalId]);
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: ship staging unconfirmed; manual reconciliation');
            }
            // SteamNova: fleet_start_time means ARRIVAL at target, not launch time.
            // fleet_end_stay is identical for a standard attack mission (no holding).
            $launchTime = time();
            $duration = (int)$plan['duration_seconds_one_way'];
            if ($duration < 1) {
                throw new RuntimeException('Alien 3F6: invalid flight duration');
            }
            $arrivalTime = $launchTime + $duration;
            $returnTime = $arrivalTime + $duration;
            $fleetId = FleetFunctions::sendFleet(
                $plan['fleet'], 1, (int)$plan['npc_owner_id'], (int)$plan['source_planet_id'],
                $plan['source_coords'][0], $plan['source_coords'][1], $plan['source_coords'][2], 1,
                (int)$plan['target_owner_id'], (int)$plan['target_planet_id'],
                $plan['target_coords'][0], $plan['target_coords'][1], $plan['target_coords'][2], 1,
                [901 => 0, 902 => 0, 903 => 0], $arrivalTime, $arrivalTime,
                $returnTime, 0, 0, 0, (int)$plan['consumption_estimate']
            );
            if (!is_numeric($fleetId) || (int)$fleetId < 1) {
                throw new RuntimeException('Alien 3F2: fleet launch uncertain (no ID); inspect journal/planet/fleets');
            }
            $db->update("UPDATE uni1_alien_attack_launches SET phase='launched',
                         fleet_id=:fleet, updated_at=:now
                         WHERE id=:id AND phase='ships_added'",
                [':fleet' => (int)$fleetId, ':now' => time(), ':id' => $journalId]);
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: fleet launched but journal write failed; manual review');
            }
            $db->update("UPDATE uni1_alien_counterattacks
                         SET status='launched', fleet_id=:fleet, reviewed_at=:now
                         WHERE id=:id AND universe=:universe AND status='preparing'",
                [':fleet' => (int)$fleetId, ':now' => time(),
                 ':id' => (int)$row['id'], ':universe' => $universe]);
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Alien 3F2: fleet started but queue update failed; manual review');
            }
            return ['version' => '3F-2', 'queue_id' => (int)$row['id'],
                'simulation' => false, 'fleet_started' => true,
                'ships_created' => true, 'fleet_id' => (int)$fleetId,
                'fleet' => $plan['fleet'], 'type' => $plan['type'],
                'phase' => 'launched', 'reason' => 'launched'];
        } finally {
            $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                [':name' => $lockName], 'released');
        }
    }
}