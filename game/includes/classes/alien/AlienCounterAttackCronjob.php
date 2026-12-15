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

require_once ROOT_PATH . 'includes/classes/cronjob/CronjobTask.interface.php';

final class AlienCounterAttackCronjob implements CronjobTask
{
    public function run()
    {
        $db = Database::get();
        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttack.php';
        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttackLauncher.php';
        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttackReturn.php';
        // Only previously launched fleets are reconciled; uncertain launches
        // in 'preparing' or 'ships_added' are never restarted automatically.
        AlienCounterAttackReturn::reconcileMissingFleets($db);
        // This cron invocation runs in one current universe. Do not mix
        // queued attacks from other universes into its fleet calculations.
        $universe = (int)Universe::current();
        if ($universe < 1) {
            throw new RuntimeException('Alien 3F2: invalid current universe');
        }
        $rows = $db->select(
            "SELECT id, universe FROM uni1_alien_counterattacks
             WHERE universe=:universe AND status='queued' AND scheduled_at <= :now
             ORDER BY scheduled_at, id LIMIT 20",
            [':universe' => $universe, ':now' => time()]
        );
        if (!is_array($rows)) {
            throw new RuntimeException('Alien 3F2 queue unavailable');
        }
        foreach ($rows as $row) {
            $this->processOne($db, (int)$row['id'], (int)$row['universe']);
        }
        return null;
    }

    private function processOne($db, int $id, int $universe): void
    {
        if ($id < 1 || $universe < 1) {
            return;
        }
        $lockName = 'alien-create-u' . $universe;
        $locked = false;
        try {
            $value = $db->selectSingle('SELECT GET_LOCK(:name, 0) AS acquired',
                [':name' => $lockName], 'acquired');
            if ((int)$value !== 1) {
                error_log('[ALIEN CRON 3F2] Busy: #' . $id);
                return;
            }
            $locked = true;
            $row = $db->selectSingle(
                "SELECT * FROM uni1_alien_counterattacks
                 WHERE id=:id AND universe=:universe
                   AND status='queued' AND scheduled_at <= :now LIMIT 1",
                [':id' => $id, ':universe' => $universe, ':now' => time()]
            );
            if (!is_array($row)) {
                return;
            }
            $event = $db->selectSingle(
                "SELECT e.id, p.id_owner AS npc_owner_id FROM %%ALIEN_EVENTS%% e
                 JOIN %%PLANETS%% p ON p.id=e.planet_id AND p.universe=e.universe
                 JOIN %%USERS%% u ON u.id=p.id_owner AND u.universe=e.universe
                 WHERE e.id=:event AND e.universe=:universe AND e.status='active'
                   AND e.planet_id=:source AND e.alien_type=:level
                   AND e.galaxy=p.galaxy AND e.system=p.system AND e.planet=p.planet
                   AND p.planet_type=1 AND p.destruyed=0
                   AND u.is_alien_npc=1 AND u.is_bot=0 AND u.authlevel=0 LIMIT 1",
                [':event' => (int)$row['event_id'], ':universe' => $universe,
                 ':source' => (int)$row['alien_planet_id'], ':level' => (int)$row['alien_level']]
            );
            if (!is_array($event)) {
                $this->cancel($db, $id, $universe, 'event_not_active');
                return;
            }
            // When live starts are enabled, defer this queued entry while
            // another NPC fleet is still in flight. Otherwise a second queue
            // could be claimed as 'preparing' and get stuck on the launcher's
            // stronger fleet-lock / active-fleet check.
            if (AlienCounterAttackLauncher::isLiveEnabledForQueue($id, $universe)) {
                $activeFleets = $db->selectSingle(
                    'SELECT COUNT(*) AS amount FROM %%FLEETS%% '
                    . 'WHERE fleet_universe=:universe AND fleet_owner=:npc',
                    [':universe' => $universe, ':npc' => (int)$event['npc_owner_id']],
                    'amount'
                );
                if ((int)$activeFleets > 0) {
                    error_log('[ALIEN CRON 3F2] Deferred while NPC fleet active: #' . $id);
                    return;
                }
            }
            // Exactly ONE randomness draw. No second simulate() inside Launcher.
            $sim = AlienCounterAttack::simulate(
                $db, $universe, (int)$row['attacker_id'],
                (int)$row['target_planet_id'], (int)$row['alien_level'],
                (int)$row['event_id'],
                !empty($row['attack_type']) ? (string)$row['attack_type'] : null
            );
            if (!is_array($sim) || empty($sim['fleet'])
                || ($sim['simulation'] ?? null) !== true
                || ($sim['fleet_start_allowed'] ?? null) !== false
                || empty($sim['preflight']['event_active'])
                || empty($sim['preflight']['target_verified'])) {
                $this->cancel($db, $id, $universe, 'invalid_target_or_preflight');
                return;
            }
            $outcome = AlienCounterAttackLauncher::process($db, $row, $sim);
            // Use the actual result of THIS launch attempt, not a second
            // config read (the admin may toggle live mode during processing).
            // Live starts claim the queue as 'preparing'/'launched'; only a
            // confirmed dry run may be marked 'reviewed'.
            if (($outcome['simulation'] ?? null) === true
                && empty($outcome['fleet_started'])) {
                $db->update(
                    "UPDATE uni1_alien_counterattacks
                     SET status='reviewed', reviewed_at=:now
                     WHERE id=:id AND universe=:universe AND status='queued'",
                    [':now' => time(), ':id' => $id, ':universe' => $universe]
                );
                if ((int)$db->rowCount() !== 1) {
                    throw new RuntimeException('Alien 3F2: reviewed update failed #' . $id);
                }
            }
            error_log('[ALIEN CRON 3F2] ' . json_encode([
                'queue_id' => $id, 'type' => $sim['type'] ?? null,
                'fleet' => $sim['fleet'], 'outcome' => $outcome,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            error_log('[ALIEN CRON 3F2 ERROR] queue #' . $id . ': ' . $e->getMessage());
            // Deliberately do not reset 'preparing': manual reconciliation.
        } finally {
            if ($locked) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                        [':name' => $lockName], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN CRON 3F2] Lock release: ' . $e->getMessage());
                }
            }
        }
    }

    private function cancel($db, int $id, int $universe, string $reason): void
    {
        $db->update(
            "UPDATE uni1_alien_counterattacks
             SET status='cancelled', reviewed_at=:now
             WHERE id=:id AND universe=:universe AND status='queued'",
            [':now' => time(), ':id' => $id, ':universe' => $universe]
        );
        error_log('[ALIEN CRON 3F2] ' . json_encode([
            'queue_id' => $id, 'status' => 'cancelled', 'reason' => $reason,
        ], JSON_UNESCAPED_SLASHES));
    }
}
