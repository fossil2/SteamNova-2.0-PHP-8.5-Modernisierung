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

final class AlienCounterAttackReturn
{
    public static function intercept($mission, array $fleet): bool
    {
        $fleetId = (int)($fleet['fleet_id'] ?? 0);
        $universe = (int)($fleet['fleet_universe'] ?? 0);
        $npc = (int)($fleet['fleet_owner'] ?? 0);
        if ($fleetId < 1 || $universe < 1 || $npc < 1 || (int)($fleet['fleet_mission'] ?? 0) !== 1) {
            return false;
        }
        $db = Database::get();
        $row = $db->selectSingle(
            "SELECT id, queue_id FROM uni1_alien_attack_launches
             WHERE universe=:universe AND fleet_id=:fleet AND npc_owner_id=:npc
               AND phase='launched' LIMIT 1",
            [':universe' => $universe, ':fleet' => $fleetId, ':npc' => $npc]
        );
        if (!is_array($row)) {
            return false;
        }
        // If a PHP crash occurs after KillFleet, reconcileMissingFleets()
        // finalizes this journal entry without ever re-crediting ships.
        $mission->KillFleet();
        self::markEnded($db, (int)$row['id'], (int)$row['queue_id'], $universe, $fleetId);
        error_log('[ALIEN RETURN 3F2] ' . json_encode([
            'queue_id' => (int)$row['queue_id'], 'fleet_id' => $fleetId,
            'survivors_discarded' => $fleet['fleet_array'] ?? '',
            'normal_restore_skipped' => true,
        ], JSON_UNESCAPED_SLASHES));
        return true;
    }

    private static function markEnded($db, int $id, int $queueId, int $universe, int $fleetId): void
    {
        $db->update("UPDATE uni1_alien_attack_launches
                     SET phase='returned', updated_at=:now
                     WHERE id=:id AND universe=:universe AND fleet_id=:fleet AND phase='launched'",
            [':now' => time(), ':id' => $id,
             ':universe' => $universe, ':fleet' => $fleetId]);
        $db->update("UPDATE uni1_alien_counterattacks
                     SET status='returned', reviewed_at=:now
                     WHERE id=:queue AND universe=:universe AND fleet_id=:fleet AND status='launched'",
            [':now' => time(), ':queue' => $queueId,
             ':universe' => $universe, ':fleet' => $fleetId]);
    }

    /**
     * Handles cases where all attacking ships were destroyed at arrival,
     * or PHP died after KillFleet and before journal status was written.
     * Never touches planets or creates fleets.
     */
    public static function reconcileMissingFleets($db): void
    {
        $rows = $db->select(
            "SELECT l.id, l.queue_id, l.universe, l.fleet_id
             FROM uni1_alien_attack_launches l
             WHERE l.phase='launched' AND l.fleet_id IS NOT NULL
             ORDER BY l.id LIMIT 30"
        );
        if (!is_array($rows)) {
            return;
        }
        foreach ($rows as $row) {
            $fleetId = (int)$row['fleet_id'];
            $exists = $db->selectSingle(
                'SELECT fleet_id FROM %%FLEETS%% WHERE fleet_id=:fleet AND fleet_universe=:universe LIMIT 1',
                [':fleet' => $fleetId, ':universe' => (int)$row['universe']]
            );
            if (!is_array($exists)) {
                self::markEnded($db, (int)$row['id'], (int)$row['queue_id'],
                    (int)$row['universe'], $fleetId);
                error_log('[ALIEN RETURN 3F2] Lost/finished fleet reconciled: ' . $fleetId);
            }
        }
    }
}
