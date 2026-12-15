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
final class AlienEnergySabotage
{
    private const DEFAULTS = [
        1 => ['percent' => 20, 'hours' => 1],
        2 => ['percent' => 30, 'hours' => 2],
        3 => ['percent' => 40, 'hours' => 3],
        4 => ['percent' => 50, 'hours' => 4],
        5 => ['percent' => 60, 'hours' => 6],
    ];

    public static function chooseVariant($db, int $universe): array
    {
        $row = $db->selectSingle(
            'SELECT config_json FROM uni1_alien_energy_sabotage_settings WHERE universe=:universe LIMIT 1',
            [':universe' => $universe]
        );
        if (!is_array($row) || !isset($row['config_json'])) {
            throw new RuntimeException('Energiesabotage-Konfiguration fehlt. Bitte zuerst im Alien-Admin speichern.');
        }
        $config = json_decode((string)$row['config_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config) || count($config) !== 5) {
            throw new RuntimeException('Unvollstaendige Energiesabotage-Konfiguration.');
        }
        foreach (self::DEFAULTS as $n => $_) {
            if (!isset($config[$n]['percent'], $config[$n]['hours'])
                || !is_int($config[$n]['percent']) || !is_int($config[$n]['hours'])
                || $config[$n]['percent'] < 1 || $config[$n]['percent'] > 95
                || $config[$n]['hours'] < 1 || $config[$n]['hours'] > 168) {
                throw new RuntimeException('Ungueltige Energiesabotage-Variante '.$n);
            }
        }
        $n = random_int(1, 5);
        return ['variant'=>$n, 'percent'=>$config[$n]['percent'], 'hours'=>$config[$n]['hours']];
    }

    /** Nur einmal pro Report/Spieler, nicht stapelbar auf gleichem Planeten. */
    public static function grant($db, int $universe, string $reportId, int $attackerId, int $planetId): array
    {
        if ($universe < 1 || $attackerId < 1 || $planetId < 1 || $reportId === '') {
            throw new RuntimeException('Ungueltige Energiesabotage-Zieldaten.');
        }
        $planet = $db->selectSingle(
            'SELECT id FROM %%PLANETS%% WHERE id=:planet AND universe=:universe
             AND id_owner=:owner AND planet_type=1 AND destruyed=0 LIMIT 1',
            [':planet'=>$planetId, ':universe'=>$universe, ':owner'=>$attackerId]
        );
        if (!is_array($planet)) {
            throw new RuntimeException('Startplanet fehlt oder gehoert nicht dem Angreifer.');
        }
        $now = time();
        $active = $db->selectSingle(
            'SELECT id, ends_at FROM uni1_alien_energy_sabotages
             WHERE universe=:universe AND planet_id=:planet AND starts_at<=:now AND ends_at>:now
             ORDER BY ends_at DESC LIMIT 1',
            [':universe'=>$universe, ':planet'=>$planetId, ':now'=>$now]
        );
        if (is_array($active)) {
            return ['granted'=>false, 'reason'=>'active', 'ends_at'=>(int)$active['ends_at']];
        }
        $variant = self::chooseVariant($db, $universe);
        $until = $now + 3600 * $variant['hours'];
        $db->insert(
            'INSERT IGNORE INTO uni1_alien_energy_sabotages
             (universe,report_id,attacker_id,planet_id,variant,percent,starts_at,ends_at,created_at)
             VALUES (:universe,:report,:owner,:planet,:variant,:percent,:start,:end,:created)',
            [':universe'=>$universe, ':report'=>$reportId, ':owner'=>$attackerId,
             ':planet'=>$planetId, ':variant'=>$variant['variant'], ':percent'=>$variant['percent'],
             ':start'=>$now, ':end'=>$until, ':created'=>$now]
        );
        if ((int)$db->rowCount() !== 1) {
            throw new RuntimeException('Sabotage nicht neu gebucht: bestehendes Protokoll pruefen.');
        }
        $stored = $db->selectSingle(
            'SELECT id FROM uni1_alien_energy_sabotages
             WHERE universe=:universe AND report_id=:report AND attacker_id=:owner LIMIT 1',
            [':universe'=>$universe, ':report'=>$reportId, ':owner'=>$attackerId]
        );
        if (!is_array($stored)) {
            throw new RuntimeException('Sabotage-Buchung konnte nicht bestaetigt werden.');
        }
        return ['granted'=>true, 'reason'=>'ok'] + $variant + ['starts_at'=>$now,'ends_at'=>$until];
    }

    /** Nur lesen; abgelaufene Datensaetze fuer Offline-Abrechnung behalten. */
    public static function intervals($db, int $universe, int $planetId, int $ownerId, int $from, int $to): array
    {
        $rows = $db->select(
            'SELECT percent, starts_at, ends_at FROM uni1_alien_energy_sabotages
             WHERE universe=:universe AND planet_id=:planet AND attacker_id=:owner
               AND starts_at<:until AND ends_at>:since
             ORDER BY starts_at ASC LIMIT 500',
            [':universe'=>$universe, ':planet'=>$planetId, ':owner'=>$ownerId,
             ':until'=>$to, ':since'=>$from]
        );
        if (!is_array($rows)) {
            throw new RuntimeException('Alien-Energiesabotage-Historie konnte nicht gelesen werden.');
        }
        if (count($rows) === 500) {
            throw new RuntimeException('Zu viele Sabotage-Zeitintervalle. Manuelle Pruefung noetig.');
        }
        $result = [];
        foreach ($rows as $row) {
            $start = (int)$row['starts_at'];
            $end = (int)$row['ends_at'];
            $percent = (int)$row['percent'];
            if ($start >= $end || $percent < 1 || $percent > 95) {
                throw new RuntimeException('Ungueltige Sabotage-Zeitdaten.');
            }
            $result[] = ['start'=>$start, 'end'=>$end, 'percent'=>$percent];
        }
        return $result;
    }
}
