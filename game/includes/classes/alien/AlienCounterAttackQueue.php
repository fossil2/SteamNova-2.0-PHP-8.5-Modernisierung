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
final class AlienCounterAttackQueue
{
    private const DELAYS_MINUTES = [
        // Testbetrieb: kurze Verzoegerung. Nach Tests auf Normalwerte setzen.
        1 => [1, 2], 2 => [1, 2], 3 => [1, 2],
        4 => [1, 2], 5 => [1, 2],
    ];

    public static function enqueue(
        $db, int $universe, int $eventId, string $reportId,
        int $attackerId, int $targetPlanetId, int $level, ?array $initialSimulation = null
    ): ?array {
        if ($universe < 1 || $eventId < 1 || $attackerId < 1 ||
            $targetPlanetId < 1 || $reportId === '' || !isset(self::DELAYS_MINUTES[$level])) {
            return null;
        }
        $lockName = 'alien-create-u' . $universe;
        $locked = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired', [':name' => $lockName], 'acquired');
        if ((int)$locked !== 1) {
            throw new RuntimeException('Alien-Gegenangriff: Verwaltungslock nicht verfuegbar.');
        }
        try {
            $event = $db->selectSingle(
                "SELECT e.planet_id, e.alien_type FROM %%ALIEN_EVENTS%% e
                 JOIN %%PLANETS%% p ON p.id = e.planet_id AND p.universe = e.universe
                 JOIN %%USERS%% npc ON npc.id = p.id_owner AND npc.universe = e.universe
                 WHERE e.id = :event AND e.universe = :universe
                   AND e.status = 'active' AND e.alien_type = :level
                   AND p.planet_type = 1 AND npc.is_alien_npc = 1
                   AND npc.is_bot = 0 AND npc.authlevel = 0
                   AND p.galaxy = e.galaxy AND p.system = e.system AND p.planet = e.planet
                 LIMIT 1",
                [':event' => $eventId, ':universe' => $universe, ':level' => $level]
            );
            $target = $db->selectSingle(
                'SELECT p.id FROM %%PLANETS%% p
                 JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = p.universe
                 WHERE p.id = :planet AND p.universe = :universe AND p.id_owner = :owner
                   AND p.planet_type = 1 AND p.destruyed = 0
                   AND u.is_bot = 0 AND u.is_alien_npc = 0 AND u.urlaubs_modus = 0
                 LIMIT 1',
                [':planet' => $targetPlanetId, ':universe' => $universe, ':owner' => $attackerId]
            );
            if (!is_array($event) || !is_array($target)) {
                error_log('[ALIEN COUNTERATTACK QUEUE] Event oder Ziel ungueltig: ' . $eventId);
                return null;
            }
            // The type shown in the player message must also be used later by the cron.
            // Legacy callers may omit the simulation (NULL means a legacy random type).
            $attackType = null;
            if ($initialSimulation !== null) {
                $attackType = (string)($initialSimulation['type'] ?? '');
                if (($initialSimulation['simulation'] ?? null) !== true
                    || !in_array($attackType, ['scout','retaliation','heavy','breach','surprise'], true)
                    || empty($initialSimulation['fleet'])
                    || (int)($initialSimulation['target_planet_id'] ?? 0) !== $targetPlanetId) {
                    throw new RuntimeException('Alien 3F3: initial simulation invalid; refusing queue');
                }
            }
            [$min, $max] = self::DELAYS_MINUTES[$level];
            $now = time();
            $scheduled = $now + random_int($min * 60, $max * 60);
            $db->insert(
                'INSERT IGNORE INTO uni1_alien_counterattacks
                 (universe, event_id, alien_planet_id, report_id, attacker_id,
                  target_planet_id, alien_level, attack_type, status, created_at, scheduled_at)
                 VALUES (:universe, :event, :alienPlanet, :report, :attacker,
                         :target, :level, :attackType, :status, :created, :scheduled)',
                [':universe' => $universe, ':event' => $eventId,
                 ':alienPlanet' => (int)$event['planet_id'], ':report' => $reportId,
                 ':attacker' => $attackerId, ':target' => $targetPlanetId,
                 ':level' => $level, ':attackType' => $attackType, ':status' => 'queued', ':created' => $now,
                 ':scheduled' => $scheduled]
            );
            if ((int)$db->rowCount() !== 1) {
                return null; // Dieser Bericht wurde schon verarbeitet.
            }
            $id = (int)$db->lastInsertId();
            error_log('[ALIEN COUNTERATTACK QUEUE] ' . json_encode([
                'id' => $id, 'event_id' => $eventId, 'target' => $targetPlanetId,
                'level' => $level, 'attack_type' => $attackType, 'scheduled_at' => $scheduled, 'simulation_only' => true,
            ], JSON_UNESCAPED_SLASHES));
            return ['id' => $id, 'scheduled_at' => $scheduled];
        } finally {
            try {
                $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released', [':name' => $lockName], 'released');
            } catch (\Throwable $e) {
                error_log('[ALIEN COUNTERATTACK QUEUE] Lock-Freigabe: ' . $e->getMessage());
            }
        }
    }
}
