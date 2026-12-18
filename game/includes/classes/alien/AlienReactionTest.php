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
final class AlienReactionTest
{
    // Normalbetrieb: Alle fuenf Reaktionen gemaess Admin-Wahrscheinlichkeiten auslosen.
    // Fuer gezielte Einzeltests kann hier voruebergehend eine Reaktion stehen.
    private const FORCED_TEST_REACTION = null;

    // Echte Wirkung von Produktionsbonus und Energiesabotage aktivieren.
    private const REAL_BONUS_ENABLED = true;
    private const REAL_ENERGY_SABOTAGE_ENABLED = true;

    // Rohstoffbelohnung: 'admin' = gespeicherte Admin-Werte,
    // 'small' = begrenzte Testgutschrift, 'off' = keine Auszahlung.
    private const PAYOUT_MODE = 'admin';
    private const TEST_MAX = ['metal' => 100, 'crystal' => 50, 'deuterium' => 20];

    /** @var array<int,array<string,int>> */
    private const WEIGHTS = [
        1 => ['counterattack' => 5,  'sabotage' => 10, 'bonus' => 25, 'resources' => 20, 'none' => 40],
        2 => ['counterattack' => 10, 'sabotage' => 15, 'bonus' => 20, 'resources' => 20, 'none' => 35],
        3 => ['counterattack' => 15, 'sabotage' => 20, 'bonus' => 15, 'resources' => 15, 'none' => 35],
        4 => ['counterattack' => 20, 'sabotage' => 25, 'bonus' => 10, 'resources' => 15, 'none' => 30],
        5 => ['counterattack' => 25, 'sabotage' => 30, 'bonus' => 5,  'resources' => 10, 'none' => 30],
    ];

    /**
     * @param array<string,mixed> $fleet Main fleet for this combat
     * @param array<int|string,string> $attackers Attacking account IDs -> names, including ACS
     * @param array<int,array<string,mixed>> $originalAttackFleets Angreiferflotten VOR BattleV3
     */
    public static function afterBattle(array $fleet, array $attackers, string $reportId, string $won, array $originalAttackFleets): void
    {
        $universe = (int)($fleet['fleet_universe'] ?? 0);
        $planetId = (int)($fleet['fleet_end_id'] ?? 0);
        if ($universe < 1 || $planetId < 1 || $reportId === '' || !$attackers) {
            return;
        }
        $db = Database::get();
        // Both event/planet ownership and active status must match. Old, retreating,
        // finished or non-Alien planets are ignored.
        $event = $db->selectSingle(
            "SELECT e.id, e.alien_type, e.galaxy, e.system, e.planet
             FROM %%ALIEN_EVENTS%% e
             JOIN %%PLANETS%% p ON p.id = e.planet_id AND p.universe = e.universe
             JOIN %%USERS%% npc ON npc.id = p.id_owner AND npc.universe = e.universe
             WHERE e.universe = :universe AND e.planet_id = :planetId
               AND e.status = 'active' AND e.alien_type BETWEEN 1 AND 5
               AND p.planet_type = 1
               AND p.galaxy = e.galaxy AND p.system = e.system AND p.planet = e.planet
               AND npc.is_alien_npc = 1 AND npc.is_bot = 0 AND npc.authlevel = 0
             LIMIT 1",
            [':universe' => $universe, ':planetId' => $planetId]
        );
        if (!is_array($event)) {
            return;
        }

        $level = (int)$event['alien_type'];
        // Einstellungen genau einmal pro Kampf laden. Ungueltige Daten -> sichere Defaults.
        $settings = self::loadSettings($db, $universe);
        foreach ($attackers as $attackerId => $name) {
            $attackerId = (int)$attackerId;
            if ($attackerId < 1) {
                continue;
            }
            $user = $db->selectSingle(
                'SELECT id, lang, is_bot, is_alien_npc FROM %%USERS%%
                 WHERE id = :id AND universe = :universe LIMIT 1',
                [':id' => $attackerId, ':universe' => $universe]
            );
            if (!is_array($user) || (int)$user['is_bot'] !== 0 ||
                (int)$user['is_alien_npc'] !== 0) {
                continue;
            }
            // Pro Spieler den tatsaechlichen Startplaneten einer eigenen Angriffsflotte bestimmen.
            // Bei AKS werden niemals die Flotten eines anderen Spielers verwendet.
            $startPlanetId = 0;
            ksort($originalAttackFleets, SORT_NUMERIC);
            foreach ($originalAttackFleets as $attackFleet) {
                $detail = $attackFleet['fleetDetail'] ?? [];
                if ((int)($detail['fleet_owner'] ?? 0) === $attackerId) {
                    $startPlanetId = (int)($detail['fleet_start_id'] ?? 0);
                    break;
                }
            }
            // Eine DB-Sperre serialisiert Reaktionen desselben Spielers.
            // Sie schuetzt nicht gegen fremde SteamNova-Prozesse, die absolute
            // Rohstoffwerte schreiben; konkurrierende Buchungen sind getrennt zu pruefen.
            $lockName = 'alien:' . $universe . ':' . $attackerId;
            $lock = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired', [':name' => $lockName]);
            if ((int)($lock['acquired'] ?? 0) !== 1) {
                error_log('[ALIEN PAYOUT] Kein Spieler-Lock: ' . $attackerId);
                continue;
            }
            try {
                self::processPlayer($db, $fleet, $event, $user, $settings, $reportId,
                    $won, $startPlanetId, $level, $universe, $attackerId);
            } finally {
                $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released', [':name' => $lockName]);
            }
        }
    }

    private static function processPlayer($db, array $fleet, array $event, array $user,
        array $settings, string $reportId, string $won, int $startPlanetId,
        int $level, int $universe, int $attackerId): void
    {
            // At most one reaction per real player during configured cooldown.
            $recent = $db->selectSingle(
                'SELECT id FROM uni1_alien_reaction_test
                 WHERE universe = :universe AND attacker_id = :attacker
                   AND created_at > :cutoff LIMIT 1',
                [':universe' => $universe, ':attacker' => $attackerId,
                 ':cutoff' => time() - ($settings['cooldown_minutes'] * 60)]
            );
            if (is_array($recent)) {
                return;
            }

            $outcome = self::FORCED_TEST_REACTION;
            if ($outcome === null) {
                $outcome = self::roll($settings['weights'][$level]);
            }
            if (!array_key_exists($outcome, $settings['weights'][$level])) {
                throw new LogicException('Ungueltige Alien-Reaktion: ' . (string)$outcome);
            }
            // Atomic reservation via UNIQUE(universe, report_id, attacker_id).
            // INSERT IGNORE stops duplicate messages when a combat event is retried.
            $db->insert(
                'INSERT IGNORE INTO uni1_alien_reaction_test
                 (universe, event_id, report_id, attacker_id, reaction_type, created_at)
                 VALUES (:universe, :event, :report, :attacker, :reaction, :created)',
                [':universe' => $universe, ':event' => (int)$event['id'],
                 ':report' => $reportId, ':attacker' => $attackerId,
                 ':reaction' => $outcome, ':created' => time()]
            );
            if ((int)$db->rowCount() !== 1) {
                return;
            }
            // Spielertexte aus dem Sprachpaket laden (Deutsch/Englisch).
            // Bestehende Test-Nachrichten bleiben bis zur Freigabe erhalten.
            $english = strtolower(substr((string)$user['lang'], 0, 2)) === 'en';
            $languageCode = $english ? 'en' : 'de';
            $alienLNG = new Language($languageCode);
            $alienLNG->includeData(['alien']);
            $text = static function (string $key) use ($alienLNG): string {
                $value = $alienLNG[$key];
                if (!is_string($value) || $value === '' || $value === $key) {
                    throw new RuntimeException('Alien-Sprachschluessel fehlt: ' . $key);
                }
                return $value;
            };
            $title = $text('alien_reaction_title');
            $coord = (int)$event['galaxy'] . ':' . (int)$event['system'] . ':' . (int)$event['planet'];
            $messages = [
                'counterattack' => 'alien_reaction_counterattack',
                'sabotage' => 'alien_reaction_sabotage',
                'bonus' => 'alien_reaction_bonus',
                'resources' => 'alien_reaction_resources',
                'none' => 'alien_reaction_none',
            ];
            $body = sprintf($text('alien_reaction_test'), $coord, $level, $text($messages[$outcome]));
            if ($outcome === 'counterattack') {
                try {
                    // The reaction switch and the launch permission are independent.
                    // Queue even in simulation-only mode; the cron/launcher decides
                    // whether an actual fleet may start. Never start a fleet here.
                    $config = $db->selectSingle(
                        'SELECT alien_attacks_enabled FROM %%ALIEN_SETTINGS%% WHERE universe = :universe',
                        [':universe' => $universe]
                    );
                    if (!is_array($config) || (int)($config['alien_attacks_enabled'] ?? 0) !== 1) {
                        $body .= ' ' . $text('alien_counterattack_disabled');
                    } else {
                        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttack.php';
                        require_once ROOT_PATH . 'includes/classes/alien/AlienCounterAttackQueue.php';
                        $simulation = AlienCounterAttack::simulate(
                            $db, $universe, $attackerId, $startPlanetId, $level, (int)$event['id']
                        );
                        if (!is_array($simulation) || empty($simulation['fleet'])
                            || ($simulation['simulation'] ?? null) !== true
                            || ($simulation['fleet_start_allowed'] ?? null) !== false
                            || empty($simulation['preflight']['event_active'])
                            || empty($simulation['preflight']['target_verified'])) {
                            $body .= ' ' . $text('alien_counterattack_not_scheduled');
                            error_log('[ALIEN COUNTERATTACK REACTION] Invalid simulation or preflight; event='
                                . (int)$event['id'] . ' target=' . $startPlanetId);
                        } else {
                            $queued = AlienCounterAttackQueue::enqueue(
                                $db, $universe, (int)$event['id'], $reportId,
                                $attackerId, $startPlanetId, $level, $simulation
                            );
                            if ($queued !== null) {
                                // Pass the initial simulation to freeze the announced type.
                                $body .= ' ' . sprintf($text('alien_counterattack_queued'),
                                    $english ? $simulation['type_en'] : $simulation['type_de']);
                            } else {
                                $body .= ' ' . $text('alien_counterattack_not_scheduled');
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // A failed optional counterattack must not interrupt combat or
                    // retry the already reserved reaction and risk double launches.
                    error_log('[ALIEN COUNTERATTACK REACTION] ' . $e->getMessage());
                    $body .= ' ' . $text('alien_counterattack_not_scheduled');
                }
            }
            // Bei "Keine Reaktion" einen der acht Sprueche des Alien-Rates senden.
            if ($outcome === 'none') {
                $title = $text('alien_none_title');
                $body = sprintf($text('alien_reaction_none_message'),
                    $coord, $level, $text('alien_none_' . random_int(1, 8)));
            }
            if ($outcome === 'bonus' && self::REAL_BONUS_ENABLED) {
                if ($won !== 'a') {
                    $body = $text('alien_bonus_no_victory');
                } elseif ($startPlanetId < 1) {
                    $body = $text('alien_bonus_no_origin');
                } else {
                    try {
                        require_once ROOT_PATH . 'includes/classes/alien/AlienProductionBonus.php';
                        $grant = AlienProductionBonus::grant($db,$universe,$reportId,$attackerId,$startPlanetId);
                        if ($grant['granted']) {
                            $percent = $grant['percent'];
                            $hours = $grant['hours'];
                            $body = sprintf($text('alien_bonus_granted'), $startPlanetId, $percent, $hours);
                            $title = $text('alien_bonus_message_title');
                        } else {
                            $body = $text('alien_bonus_already_active');
                        }
                    } catch (\Throwable $e) {
                        error_log('[ALIEN BONUS] Spieler '.$attackerId.', Planet '.$startPlanetId.': '.$e->getMessage());
                        $body = $text('alien_bonus_failed');
                    }
                }
            }
          // Eine Energiestoerung kann auch nach einem verlorenen Angriff eintreten.
if ($outcome === 'sabotage' && self::REAL_ENERGY_SABOTAGE_ENABLED) {
    if ($startPlanetId < 1) {
        $body = $text('alien_sabotage_no_origin');
    } else {
        try {
            require_once ROOT_PATH . 'includes/classes/alien/AlienEnergySabotage.php';

            $effect = AlienEnergySabotage::grant(
                $db, $universe, $reportId, $attackerId, $startPlanetId
            );

            if ($effect['granted']) {
                $loss = (int)$effect['percent'];
                $hours = (int)$effect['hours'];

                // Namen des tatsaechlichen Angreifer-Startplaneten laden.
                $planetRow = $db->selectSingle(
                    'SELECT name FROM %%PLANETS%%
                     WHERE id = :planetId
                       AND id_owner = :ownerId
                       AND universe = :universe
                     LIMIT 1',
                    [
                        ':planetId' => $startPlanetId,
                        ':ownerId'  => $attackerId,
                        ':universe' => $universe
                    ]
                );

                $planetName = is_array($planetRow)
                    && !empty($planetRow['name'])
                    ? (string)$planetRow['name']
                    : 'Planet-ID ' . $startPlanetId;

                $title = $text('alien_sabotage_message_title');

                $body = sprintf(
                    $text('alien_sabotage_granted'),
                    htmlspecialchars($planetName, ENT_QUOTES, 'UTF-8'),
                    $loss,
                    $hours
                );
            } else {
                $body = $text('alien_sabotage_already_active');
            }
        } catch (\Throwable $e) {
            error_log(
                '[ALIEN ENERGY SABOTAGE] Spieler '
                . $attackerId . ', Planet '
                . $startPlanetId . ': ' . $e->getMessage()
            );

            $body = $text('alien_sabotage_failed');
        }
    }
}
            if ($outcome === 'resources') {
                if ($won !== 'a') {
                    $body .= $text('alien_resources_no_victory');
                } elseif ($startPlanetId < 1) {
                    $body .= $text('alien_resources_no_origin');
                    error_log('[ALIEN PAYOUT] Kein Startplanet fuer Spieler ' . $attackerId);
                } else {
                    $range = $settings['rewards'][$level];
                    $amounts = [
                        'metal' => random_int($range['metal_min'], $range['metal_max']),
                        'crystal' => random_int($range['crystal_min'], $range['crystal_max']),
                        'deuterium' => random_int($range['deuterium_min'], $range['deuterium_max']),
                    ];
                    if (self::PAYOUT_MODE === 'admin' && ($settings['source'] ?? '') !== 'admin') {
                        $body .= $text('alien_resources_config_missing');
                        error_log('[ALIEN PAYOUT] Admin-Modus ohne gueltige Konfiguration, Spieler ' . $attackerId);
                    } elseif (in_array(self::PAYOUT_MODE, ['small', 'admin'], true)) {
                        if (self::PAYOUT_MODE === 'small') {
                            foreach (self::TEST_MAX as $key => $maximum) {
                                $amounts[$key] = min($amounts[$key], $maximum);
                            }
                        }
                        try {
                            $paid = self::payOnce($db, $universe, $reportId, $attackerId,
                                $startPlanetId, $amounts);
                            if ($paid) {
                                $body = sprintf($text('alien_resources_paid'), $coord, $level,
                                    $startPlanetId, $amounts['metal'], $amounts['crystal'], $amounts['deuterium']);
                            } else {
                                $body .= $text('alien_resources_not_paid');
                            }
                        } catch (\Throwable $e) {
                            error_log('[ALIEN PAYOUT] Buchung pruefen: ' . $e->getMessage());
                            $body .= $text('alien_resources_payment_failed');
                        }
                    } else {
                        $body .= sprintf($text('alien_resources_preview'),
                            $amounts['metal'], $amounts['crystal'], $amounts['deuterium']);
                    }
                }
            }
            PlayerUtil::sendMessage($attackerId, 0, 'Alien-Invasion', 16,
                $title, $body, time(), null, 1, $universe);
    }

    /**
     * Einmalige Rohstoffgutschrift. Keine automatische Wiederholung bei unklarem Status!
     * MyISAM-Planet und InnoDB-Journal erlauben keine gemeinsame Crash-Transaktion.
     * Darum wird eine unterbrochene Zahlung MANUELL geprueft, nie erneut ausgezahlt.
     */
    private static function payOnce($db, int $universe, string $reportId,
        int $attackerId, int $planetId, array $amounts): bool
    {
        $planet = $db->selectSingle(
            'SELECT * FROM %%PLANETS%% WHERE id = :id AND universe = :universe
             AND id_owner = :owner AND destruyed = 0 AND planet_type = 1 LIMIT 1',
            [':id' => $planetId, ':universe' => $universe, ':owner' => $attackerId]
        );
        if (!is_array($planet)) {
            error_log('[ALIEN PAYOUT] Startplanet nicht vorhanden oder fremd: ' . $planetId);
            return false;
        }

        // Unabhaengige, eindeutige Auszahlungstabelle: dieselbe Kombination
        // report_id + attacker_id darf niemals automatisch erneut zahlen.
        $db->insert(
            'INSERT IGNORE INTO uni1_alien_reward_payouts
             (universe, report_id, attacker_id, planet_id, metal, crystal, deuterium, status, created_at)
             VALUES (:universe, :report, :attacker, :planet, :metal, :crystal, :deuterium, :status, :now)',
            [':universe' => $universe, ':report' => $reportId, ':attacker' => $attackerId,
             ':planet' => $planetId, ':metal' => $amounts['metal'],
             ':crystal' => $amounts['crystal'], ':deuterium' => $amounts['deuterium'],
             ':status' => 'reserved', ':now' => time()]
        );
        if ((int)$db->rowCount() !== 1) {
            return false; // Bereits reserviert oder bezahlt; niemals erneut auszahlen.
        }

        // Ab jetzt bei Fehlern nur manuelle Pruefung, kein automatisches Retry.
        // Planet vor Gutschrift auf den aktuellen Produktionsstand bringen.
        $user = $db->selectSingle(
            'SELECT * FROM %%USERS%% WHERE id = :id AND universe = :universe LIMIT 1',
            [':id' => $attackerId, ':universe' => $universe]
        );
        if (!is_array($user) || (int)$user['is_bot'] !== 0 || (int)$user['is_alien_npc'] !== 0) {
            throw new RuntimeException('Spieler vor Gutschrift nicht mehr berechtigt');
        }
        $user['factor'] = getFactors($user, 'basic', time());
        $resourceUpdater = new ResourceUpdate();
        $resourceUpdater->CalcResource($user, $planet, true, time());

        $db->update(
            'UPDATE uni1_alien_reward_payouts SET status = :status
             WHERE universe = :universe AND report_id = :report AND attacker_id = :attacker
               AND status = :old',
            [':status' => 'applying', ':old' => 'reserved', ':universe' => $universe,
             ':report' => $reportId, ':attacker' => $attackerId]
        );
        if ((int)$db->rowCount() !== 1) {
            throw new RuntimeException('Reservierung konnte nicht fuer Auszahlung markiert werden');
        }
        // VORHER/NACHHER-Kontrolle der Rohstoffgutschrift.
        // Achtung: Diese Kontrolle erkennt Abweichungen zwischen den beiden SELECTs,
        // ersetzt aber KEINE gemeinsame Transaktion mit der MyISAM-Planetentabelle.
        // Andere SteamNova-Speicherwege koennen weiterhin absolute Werte schreiben.
        $before = $db->selectSingle(
            'SELECT metal, crystal, deuterium FROM %%PLANETS%%
             WHERE id = :planet AND universe = :universe AND id_owner = :owner
               AND destruyed = 0 AND planet_type = 1 LIMIT 1',
            [':planet' => $planetId, ':universe' => $universe, ':owner' => $attackerId]
        );
        if (!is_array($before)) {
            throw new RuntimeException('Planet vor Auszahlung verschwunden; Journal applying pruefen');
        }
        // Atomare Addition je SQL-UPDATE, statt alte Absolutwerte zurueckzuschreiben.
        $db->update(
            'UPDATE %%PLANETS%% SET metal = metal + :metal,
                crystal = crystal + :crystal, deuterium = deuterium + :deuterium
             WHERE id = :planet AND universe = :universe AND id_owner = :owner
               AND destruyed = 0 AND planet_type = 1',
            [':metal' => $amounts['metal'], ':crystal' => $amounts['crystal'],
             ':deuterium' => $amounts['deuterium'], ':planet' => $planetId,
             ':universe' => $universe, ':owner' => $attackerId]
        );
        if ((int)$db->rowCount() !== 1) {
            throw new RuntimeException('Planet wurde nicht aktualisiert, Status applying manuell pruefen');
        }
        $after = $db->selectSingle(
            'SELECT metal, crystal, deuterium FROM %%PLANETS%%
             WHERE id = :planet AND universe = :universe AND id_owner = :owner
               AND destruyed = 0 AND planet_type = 1 LIMIT 1',
            [':planet' => $planetId, ':universe' => $universe, ':owner' => $attackerId]
        );
        if (!is_array($after)) {
            throw new RuntimeException('Planet nach Auszahlung nicht lesbar; Journal applying pruefen');
        }
        foreach (['metal', 'crystal', 'deuterium'] as $key) {
            $actualDelta = (float)$after[$key] - (float)$before[$key];
            if (abs($actualDelta - (float)$amounts[$key]) > 0.01) {
                error_log('[ALIEN PAYOUT] Abweichung Planet ' . $planetId .
                    ', Rohstoff ' . $key . ', erwartet ' . $amounts[$key] .
                    ', beobachtet ' . $actualDelta);
                throw new RuntimeException('Betragspruefung fehlgeschlagen: ' . $key .
                    '; Journal applying MANUELL pruefen, NICHT erneut auszahlen');
            }
        }
        $db->update(
            'UPDATE uni1_alien_reward_payouts SET status = :paid, paid_at = :now
             WHERE universe = :universe AND report_id = :report AND attacker_id = :attacker
               AND status = :applying',
            [':paid' => 'paid', ':applying' => 'applying', ':now' => time(),
             ':universe' => $universe, ':report' => $reportId, ':attacker' => $attackerId]
        );
        if ((int)$db->rowCount() !== 1) {
            throw new RuntimeException('Rohstoffe eventuell gebucht, Journal-Status manuell pruefen');
        }
        return true;
    }

    /**
     * Admin-Konfiguration (eigene Tabelle): nur gueltige Gesamtpakete zulassen.
     * Bei fehlender/ungueltiger Konfiguration sichere Standardwerte verwenden.
     * @return array{cooldown_minutes:int,weights:array,rewards:array}
     */
    private static function loadSettings($db, int $universe): array
    {
        $defaults = [
            'cooldown_minutes' => 10,
            'source' => 'default',
            'weights' => self::WEIGHTS,
            'rewards' => [
                1 => ['metal_min' => 5000, 'metal_max' => 15000, 'crystal_min' => 3000, 'crystal_max' => 8000, 'deuterium_min' => 1000, 'deuterium_max' => 3000],
                2 => ['metal_min' => 15000, 'metal_max' => 40000, 'crystal_min' => 8000, 'crystal_max' => 20000, 'deuterium_min' => 3000, 'deuterium_max' => 8000],
                3 => ['metal_min' => 40000, 'metal_max' => 100000, 'crystal_min' => 20000, 'crystal_max' => 50000, 'deuterium_min' => 8000, 'deuterium_max' => 20000],
                4 => ['metal_min' => 100000, 'metal_max' => 250000, 'crystal_min' => 50000, 'crystal_max' => 125000, 'deuterium_min' => 20000, 'deuterium_max' => 50000],
                5 => ['metal_min' => 250000, 'metal_max' => 600000, 'crystal_min' => 125000, 'crystal_max' => 300000, 'deuterium_min' => 50000, 'deuterium_max' => 120000],
            ],
        ];
        try {
            $row = $db->selectSingle(
                'SELECT config_json FROM uni1_alien_reaction_settings WHERE universe = :universe',
                [':universe' => $universe]
            );
            if (!is_array($row) || !isset($row['config_json'])) {
                return $defaults;
            }
            $data = json_decode((string)$row['config_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !isset($data['weights'], $data['rewards'])
                || !is_array($data['weights']) || !is_array($data['rewards'])) {
                throw new RuntimeException('Ungueltige Hauptkonfiguration');
            }
            $validated = $defaults;
            $validated['source'] = 'admin';
            // Alte Stunden-Konfiguration wird durch den Minuten-Standard ersetzt,
            // ohne gespeicherte Reaktionswahrscheinlichkeiten oder Belohnungen zu verwerfen.
            if (isset($data['cooldown_minutes']) && is_int($data['cooldown_minutes'])
                && $data['cooldown_minutes'] >= 2 && $data['cooldown_minutes'] <= 30) {
                $validated['cooldown_minutes'] = $data['cooldown_minutes'];
            }
            foreach (self::WEIGHTS as $level => $defaultWeights) {
                $weights = $data['weights'][$level] ?? null;
                $rewards = $data['rewards'][$level] ?? null;
                if (!is_array($weights) || !is_array($rewards)) {
                    throw new RuntimeException('Alien-Stufe fehlt: ' . $level);
                }
                foreach ($defaultWeights as $type => $_unused) {
                    $value = $weights[$type] ?? null;
                    if (!is_int($value) || $value < 0 || $value > 100) {
                        throw new RuntimeException('Ungueltiges Gewicht: ' . $level . '/' . $type);
                    }
                    $validated['weights'][$level][$type] = $value;
                }
                if (array_sum($validated['weights'][$level]) !== 100) {
                    throw new RuntimeException('Gewichte ergeben nicht 100 Prozent: ' . $level);
                }
                foreach ($defaults['rewards'][$level] as $field => $_unused) {
                    $value = $rewards[$field] ?? null;
                    if (!is_int($value) || $value < 0 || $value > 1000000000) {
                        throw new RuntimeException('Ungueltige Rohstoffgrenze: ' . $level . '/' . $field);
                    }
                    $validated['rewards'][$level][$field] = $value;
                }
                foreach (['metal', 'crystal', 'deuterium'] as $resource) {
                    if ($validated['rewards'][$level][$resource . '_min'] > $validated['rewards'][$level][$resource . '_max']) {
                        throw new RuntimeException('Minimum groesser Maximum: ' . $level . '/' . $resource);
                    }
                }
            }
            return $validated;
        } catch (\Throwable $e) {
            error_log('[ALIEN REACTION TEST CONFIG] Standardwerte verwendet: ' . $e->getMessage());
            return $defaults;
        }
    }

    /** @param array<string,int> $weights */
    private static function roll(array $weights): string
    {
        $random = random_int(1, 100);
        foreach ($weights as $type => $weight) {
            $random -= $weight;
            if ($random <= 0) {
                return $type;
            }
        }
        return 'none';
    }
}