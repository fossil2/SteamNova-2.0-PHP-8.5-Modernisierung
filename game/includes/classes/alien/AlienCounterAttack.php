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

final class AlienCounterAttack
{
    private const SIMULATION_ONLY = true; // BLEIBT TRUE: Kein echter Flottenstart

    /** Fünf Gegenschlagsarten je Alien-Stufe; Gesamtgewicht = 100. */
    private const TYPES = [
        'scout'       => ['weight' => 10, 'factor' => 0.45, 'de' => 'Aufklärungsschlag',    'en' => 'Recon strike'],
        'retaliation' => ['weight' => 25, 'factor' => 0.75, 'de' => 'Vergeltungsangriff',   'en' => 'Retaliation'],
        'heavy'       => ['weight' => 30, 'factor' => 1.00, 'de' => 'Schwerer Angriff',     'en' => 'Heavy strike'],
        'breach'      => ['weight' => 25, 'factor' => 1.15, 'de' => 'Gezielter Durchbruch', 'en' => 'Targeted breach'],
        'surprise'    => ['weight' => 10, 'factor' => 1.45, 'de' => 'Überraschungsangriff', 'en' => 'Surprise attack'],
    ];

    /**
     * Interne Planungsstärke. Keine BattleV3-Siegwahrscheinlichkeit!
     * Harte Obergrenzen verhindern grenzenlose Flottenerstellung.
     * Bei Stufe 5 darf eine starke Spielerbasis eine starke Reaktion auslösen.
     */
    private const LEVELS = [
        1 => ['base' => 20,   'response' => 0.12, 'max' => 100],
        2 => ['base' => 90,   'response' => 0.25, 'max' => 600],
        3 => ['base' => 300,  'response' => 0.45, 'max' => 3500],
        4 => ['base' => 900,  'response' => 0.75, 'max' => 15000],
        5 => ['base' => 2500, 'response' => 1.00, 'max' => 65000],
    ];

    /** Nur bereits im Projekt bekannte Schiff-IDs verwenden. */
    private const SHIPS = [
        204 => ['column' => 'light_hunter', 'power' => 1],
        205 => ['column' => 'heavy_hunter', 'power' => 3],
        206 => ['column' => 'crusher', 'power' => 6],
        207 => ['column' => 'battle_ship', 'power' => 10],
        213 => ['column' => 'destructor', 'power' => 16],
        215 => ['column' => 'battleship', 'power' => 14],
    ];

    private const DEFENSES = [
        'misil_launcher' => 1,
        'small_laser' => 2,
        'big_laser' => 5,
        'gauss_canyon' => 12,
        'ionic_canyon' => 5,
        'buster_canyon' => 20,
        'small_protection_shield' => 12,
        'big_protection_shield' => 60,
    ];

    /**
     * Rein lesende Simulation. Gibt bei ungültigem Ziel null zurück.
     * @return array<string,mixed>|null
     */
    public static function simulate($db, int $universe, int $attackerId, int $planetId, int $level, int $alienEventId = 0, ?string $fixedType = null): ?array
    {
        if (!self::SIMULATION_ONLY || $universe < 1 || $attackerId < 1 || $planetId < 1 || !isset(self::LEVELS[$level])) {
            return null;
        }

        $target = $db->selectSingle(
            'SELECT p.*, u.is_bot, u.is_alien_npc, u.urlaubs_modus
             FROM %%PLANETS%% p
             INNER JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = p.universe
             WHERE p.id = :planet AND p.universe = :universe
               AND p.id_owner = :owner AND p.planet_type = 1 AND p.destruyed = 0
             LIMIT 1',
            [':planet' => $planetId, ':universe' => $universe, ':owner' => $attackerId]
        );
        if (!is_array($target) || (int)($target['is_bot'] ?? 1) !== 0 ||
            (int)($target['is_alien_npc'] ?? 1) !== 0 || (int)($target['urlaubs_modus'] ?? 0) !== 0) {
            return null;
        }

        $fleetPower = 0;
        $fleetUnits = 0;
        foreach (self::SHIPS as $config) {
            $amount = self::unitCount($target, $config['column']);
            $fleetUnits += $amount;
            $fleetPower += $amount * $config['power'];
        }

        $defensePower = 0;
        $defenseUnits = 0;
        foreach (self::DEFENSES as $column => $power) {
            $amount = self::unitCount($target, $column);
            $defenseUnits += $amount;
            $defensePower += $amount * $power;
        }

        $threat = $fleetPower + $defensePower;
        // Phase 3F3: queued attack type is frozen at the original player notification.
        if ($fixedType !== null && !isset(self::TYPES[$fixedType])) {
            throw new InvalidArgumentException('Alien 3F3: invalid stored attack type');
        }
        $type = $fixedType ?? self::rollType();
        $profile = self::targetProfile($fleetPower, $defensePower);
        $cfg = self::LEVELS[$level];
        $requested = ($cfg['base'] + $threat * $cfg['response']) * self::TYPES[$type]['factor'];
        $planned = (int)max(1, min($cfg['max'], round($requested)));

        $mix = self::shipMix($level, $type, $profile);
        $fleet = self::composeFleet($planned, $mix);
        $actualPower = self::fleetPower($fleet);

        $result = [
            'simulation' => true,
            'version' => '3C',
            'level' => $level,
            'type' => $type,
            'type_de' => self::germanTypeLabel($type),
            'type_en' => self::TYPES[$type]['en'],
            'attacker_id' => $attackerId,
            'target_planet_id' => $planetId,
            'target_coords' => (int)$target['galaxy'] . ':' . (int)$target['system'] . ':' . (int)$target['planet'],
            'target_profile' => $profile,
            'detected_fleet_units' => $fleetUnits,
            'detected_defense_units' => $defenseUnits,
            'detected_fleet_power' => $fleetPower,
            'detected_defense_power' => $defensePower,
            'planned_power' => $planned,
            'actual_composed_power' => $actualPower,
            'max_level_power' => $cfg['max'],
            'fleet' => $fleet,
            'fleet_start_allowed' => false,
        ];

        // Phase 3C: lesende Kontrolle des aktiven Alien-Startplaneten.
        // Keine Schiffe erzeugen, nichts abbuchen und KEINE Flotte starten.
        require_once __DIR__ . '/AlienCounterAttackPreflight.php';
        $result['preflight'] = AlienCounterAttackPreflight::inspect(
            $db, $universe, $alienEventId, $attackerId, $planetId, $fleet
        );
        error_log('[ALIEN COUNTERATTACK SIMULATION] ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $result;
    }

    /** Deutsche Anzeigenamen aus dem Alien-Sprachpaket; bei Fehlern alter Text. */
    private static function germanTypeLabel(string $type): string
    {
        $fallback = self::TYPES[$type]['de'];
        try {
            $language = new Language('de');
            $language->includeData(['alien']);
            $key = 'alien_counterattack_type_' . $type;
            $translated = $language[$key];
            return is_string($translated) && $translated !== '' && $translated !== $key
                ? $translated
                : $fallback;
        } catch (\Throwable $e) {
            error_log('[ALIEN LANGUAGE] Typenname: ' . $e->getMessage());
            return $fallback;
        }
    }

    private static function unitCount(array $row, string $column): int
    {
        return max(0, (int)($row[$column] ?? 0));
    }

    private static function targetProfile(int $fleet, int $defense): string
    {
        if ($fleet === 0 && $defense === 0) {
            return 'unprotected';
        }
        if ($defense > $fleet * 1.5) {
            return 'fortress';
        }
        if ($fleet > $defense * 1.5) {
            return 'fleet_base';
        }
        return 'balanced';
    }

    private static function rollType(): string
    {
        $roll = random_int(1, 100);
        foreach (self::TYPES as $name => $config) {
            $roll -= $config['weight'];
            if ($roll <= 0) {
                return $name;
            }
        }
        return 'scout';
    }

    /** @return array<int,int> Gewichte in Prozent, insgesamt 100. */
    private static function shipMix(int $level, string $type, string $profile): array
    {
        // Je Stufe freigeschaltete Einheiten; kleine Stufen bleiben begrenzt.
        $mix = match ($level) {
            1 => [204 => 75, 205 => 25],
            2 => [204 => 30, 205 => 45, 206 => 25],
            3 => [205 => 20, 206 => 50, 207 => 30],
            4 => [206 => 20, 207 => 50, 215 => 30],
            5 => [207 => 25, 213 => 35, 215 => 40],
        };

        // Durchbruch und Überraschung fokussieren schwere, belastbare Einheiten.
        if ($type === 'breach' || $type === 'surprise') {
            $mix = match ($level) {
                1 => [204 => 50, 205 => 50],
                2 => [205 => 55, 206 => 45],
                3 => [206 => 40, 207 => 60],
                4 => [207 => 55, 215 => 45],
                5 => [207 => 10, 213 => 45, 215 => 45],
            };
        }

        // Festungen bekommen eine schwere Mischung; Flottenbasen mehr Kreuzer/Schlachtkreuzer.
        // Die echten Schnellfeuer-Regeln werden hier NICHT vorgetäuscht.
        if ($level >= 3 && $profile === 'fortress') {
            $mix = match ($level) {
                3 => [206 => 25, 207 => 75],
                4 => [207 => 65, 215 => 35],
                5 => [207 => 15, 213 => 60, 215 => 25],
            };
        } elseif ($level >= 3 && $profile === 'fleet_base' && $type !== 'scout') {
            $mix = match ($level) {
                3 => [205 => 10, 206 => 60, 207 => 30],
                4 => [206 => 25, 207 => 35, 215 => 40],
                5 => [207 => 20, 213 => 20, 215 => 60],
            };
        }
        return $mix;
    }

    /** @param array<int,int> $mix @return array<int,int> */
    private static function composeFleet(int $budget, array $mix): array
    {
        $fleet = [];
        $used = 0;
        foreach ($mix as $id => $percentage) {
            $unitPower = self::SHIPS[$id]['power'];
            $count = (int)floor(($budget * $percentage / 100) / $unitPower);
            if ($count > 0) {
                $fleet[$id] = $count;
                $used += $count * $unitPower;
            }
        }
        $remaining = $budget - $used;
        // Restbudget für Einheiten der jeweiligen Stufe ausgeben, ohne Budget zu überschreiten.
        foreach (array_reverse(array_keys($mix)) as $id) {
            $unitPower = self::SHIPS[$id]['power'];
            if ($remaining >= $unitPower) {
                $additional = intdiv($remaining, $unitPower);
                $fleet[$id] = ($fleet[$id] ?? 0) + $additional;
                $remaining -= $additional * $unitPower;
            }
        }
        // Nur wenn leichte Jäger zum Stufenmix gehören, mit Restpunkten auffüllen.
        if ($remaining > 0 && isset($mix[204])) {
            $fleet[204] = ($fleet[204] ?? 0) + $remaining;
        }
        ksort($fleet, SORT_NUMERIC);
        return $fleet;
    }

    /** @param array<int,int> $fleet */
    private static function fleetPower(array $fleet): int
    {
        $sum = 0;
        foreach ($fleet as $id => $count) {
            $sum += $count * self::SHIPS[$id]['power'];
        }
        return $sum;
    }
}
