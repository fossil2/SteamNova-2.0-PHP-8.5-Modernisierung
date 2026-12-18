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
require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';

class ShowAlienPlanetsPage extends AbstractAdminPage
{
    private const DEFAULTS = [
        'event_duration_days'      => 5,
        'players_per_planet'        => 5,
        'max_player_attacks'       => 3,
        'alien_attacks_enabled'    => 1,
        'sabotage_enabled'         => 1,
        'sabotage_duration_hours'  => 24,
        'sabotage_production_loss' => 30,
        'sabotage_top_rank'        => 10,
    ];


    // Standardvarianten fuer den zeitlich begrenzten Produktionsbonus.
    private const BONUS_DEFAULT_VARIANTS = [
        1 => ['percent' => 20, 'hours' => 2],
        2 => ['percent' => 30, 'hours' => 4],
        3 => ['percent' => 40, 'hours' => 6],
        4 => ['percent' => 50, 'hours' => 8],
        5 => ['percent' => 75, 'hours' => 12],
    ];

    // Standardvarianten fuer die Energiesabotage.
    private const ENERGY_SABOTAGE_DEFAULT_VARIANTS = [
        1 => ['percent' => 20, 'hours' => 1],
        2 => ['percent' => 30, 'hours' => 2],
        3 => ['percent' => 40, 'hours' => 3],
        4 => ['percent' => 50, 'hours' => 4],
        5 => ['percent' => 60, 'hours' => 6],
    ];

    private const REACTION_DEFAULT_WEIGHTS = [
        1 => ['counterattack' => 5, 'sabotage' => 10, 'bonus' => 25, 'resources' => 20, 'none' => 40], 
        2 => ['counterattack' => 10, 'sabotage' => 15, 'bonus' => 20, 'resources' => 20, 'none' => 35], 
        3 => ['counterattack' => 15, 'sabotage' => 20, 'bonus' => 15, 'resources' => 15, 'none' => 35], 
        4 => ['counterattack' => 20, 'sabotage' => 25, 'bonus' => 10, 'resources' => 15, 'none' => 30], 
        5 => ['counterattack' => 25, 'sabotage' => 30, 'bonus' => 5, 'resources' => 10, 'none' => 30], 
    ];
    private const REACTION_DEFAULT_REWARDS = [
        1 => ['metal_min' => 5000, 'metal_max' => 15000, 'crystal_min' => 3000, 'crystal_max' => 8000, 'deuterium_min' => 1000, 'deuterium_max' => 3000], 
        2 => ['metal_min' => 15000, 'metal_max' => 40000, 'crystal_min' => 8000, 'crystal_max' => 20000, 'deuterium_min' => 3000, 'deuterium_max' => 8000], 
        3 => ['metal_min' => 40000, 'metal_max' => 100000, 'crystal_min' => 20000, 'crystal_max' => 50000, 'deuterium_min' => 8000, 'deuterium_max' => 20000], 
        4 => ['metal_min' => 100000, 'metal_max' => 250000, 'crystal_min' => 50000, 'crystal_max' => 125000, 'deuterium_min' => 20000, 'deuterium_max' => 50000], 
        5 => ['metal_min' => 250000, 'metal_max' => 600000, 'crystal_min' => 125000, 'crystal_max' => 300000, 'deuterium_min' => 50000, 'deuterium_max' => 120000], 
    ];

    private const LIMITS = [
        'event_duration_days'      => [1, 30],
        'max_player_attacks'       => [1, 50],
        'sabotage_duration_hours'  => [1, 168],
        'sabotage_production_loss' => [1, 100],
    ];

    /** Sprachtexte fuer Admin-Aktionen, die auch ausserhalb von show() laufen. */
    private static function adminText(string $key): string
    {
        global $LNG;
        if (is_object($LNG)) {
            $LNG->includeData(['alien']);
            $value = $LNG[$key] ?? null;
            if (is_string($value) && $value !== '' && $value !== $key) {
                return $value;
            }
        }
        // Fehlende Schluessel sichtbar machen; keine sicherheitskritische Aenderung.
        return $key;
    }

    public function __construct()
    {
        parent::__construct();
    }

    public function show(): void
    {
        global $LNG;
        $LNG->includeData(['alien']);

        $universe = (int) Universe::getEmulated();
        $row = Database::get()->selectSingle(
            'SELECT * FROM %%ALIEN_SETTINGS%% WHERE universe = :universe',
            [':universe' => $universe]
        );

        // Neues Universum: Standardwerte anzeigen, speichern erst nach Klick.
        $settings = self::DEFAULTS;
        if (is_array($row)) {
            foreach (self::DEFAULTS as $key => $default) {
                if (isset($row[$key])) {
                    $settings[$key] = (int) $row[$key];
                }
            }
        }

        // A separate switch controls REAL fleet launches; unlike
        // alien_attacks_enabled, it is OFF when the column/row is missing.
        $liveCounterattacksEnabled = is_array($row)
            && isset($row['real_counterattacks_enabled'])
            && (int)$row['real_counterattacks_enabled'] === 1;

        // Read-only event overview. No planets or fleets are created here.
        $rows = Database::get()->select(
            'SELECT id, planet_id, target_user_id, galaxy, system, planet, alien_type, defense_strength,
                    status, attack_count, started_at, expires_at, finished_at
             FROM %%ALIEN_EVENTS%%
             WHERE universe = :universe
             ORDER BY id DESC
             LIMIT 100',
            [':universe' => $universe]
        );

        $events = [];
        foreach ($rows as $event) {
            $started = (int) $event['started_at'];
            $expires = (int) $event['expires_at'];
            $finished = (int) $event['finished_at'];
            $status = (string) $event['status'];
            $type = (int) $event['alien_type'];

            $events[] = [
                'id' => (int) $event['id'],
                'coords' => (int) $event['galaxy'] . ':' . (int) $event['system'] . ':' . (int) $event['planet'],
                'planet_id' => $event['planet_id'] === null ? '-' : (string) (int) $event['planet_id'],
                'target_user_id' => $event['target_user_id'] === null ? '-' : (string) (int) $event['target_user_id'],
                'type' => $type,
                'defense_strength' => (int)$event['defense_strength'],
                'status' => in_array($status, ['planned', 'active', 'retreating', 'finished'], true) ? $status : 'unknown',
                'attacks' => (int) $event['attack_count'],
                'started' => $started > 0 ? date('d.m.Y H:i', $started) : '-',
                'expires' => $expires > 0 ? date('d.m.Y H:i', $expires) : '-',
                'finished' => $finished > 0 ? date('d.m.Y H:i', $finished) : '-',
                'remaining_hours' => ($status === 'active' && $expires > 0)
                    ? max(0, (int) ceil(($expires - time()) / 3600))
                    : null,
            ];
        }

        // Read-only fleet snapshot for active/retreating Alien events.
        // A clear snapshot is NOT an authorization to remove a planet.
        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        foreach ($events as &$event) {
            if (!in_array($event['status'], ['active', 'retreating'], true)
                || $event['planet_id'] === '-') {
                continue;
            }
            try {
                $event['fleet_check'] = AlienEventManager::checkPlanetFleets(
                    $universe,
                    (int) $event['planet_id']
                );
            } catch (\Throwable $e) {
                error_log('[ALIEN FLEET CHECK] Event #' . $event['id'] . ': ' . $e->getMessage());
                $event['fleet_check'] = [
                    'verified_alien_planet' => false,
                    'fleet_count' => null,
                    'linked_fleet_event_count' => null,
                    'orphan_fleet_event_count' => null,
                    'snapshot_clear' => false,
                    'message' => self::adminText('alien_admin_php_005'),
                ];
            }
        }
        unset($event);

        // Read-only preview: verify a player's main planet and find a free position.
        // No planet/event is reserved or created by this request.
        $previewPlanetId = 0;
        $previewRequested = isset($_GET['preview_planet_id']);
        $alienPreview = null;
        $alienPreviewStatus = '';

        if ($previewRequested) {
            $raw = $_GET['preview_planet_id'];
            if (!is_scalar($raw) || !preg_match('/^[1-9][0-9]*$/D', (string) $raw)
                || (float) $raw > PHP_INT_MAX) {
                $alienPreviewStatus = 'invalid';
            } else {
                $previewPlanetId = (int) $raw;
                require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
                $alienPreview = AlienEventManager::previewPosition($universe, $previewPlanetId, 5);
                $alienPreviewStatus = is_array($alienPreview) ? 'found' : 'not_found';
            }
        }

        // Read-only NPC detection. No user is created or modified.
        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        $alienNpcId = AlienEventManager::getAlienNpcId($universe);

        // Resume the existing 2Moons PHP session if common.php closed it.
        // Never create an unrelated session; only use the authenticated one.
        $alienSessionActive = $this->openAlienAdminSession();
        $alienTestCsrf = '';
        if ($alienSessionActive) {
            if (!isset($_SESSION['alien_test_csrf'])
                || !is_string($_SESSION['alien_test_csrf'])
                || strlen($_SESSION['alien_test_csrf']) !== 64) {
                $_SESSION['alien_test_csrf'] = bin2hex(random_bytes(32));
            }
            $alienTestCsrf = $_SESSION['alien_test_csrf'];
        }

        // Read-only cleanup eligibility snapshot. The POST handler checks again
        // while holding the two Alien locks. A snapshot grants no delete rights.
        $alienCleanup = ['allowed' => false, 'queues' => 0, 'journals' => 0,
            'message' => self::adminText('alien_admin_php_006')];
        try {
            $alienCleanup = $this->inspectCounterattackCleanup(Database::get(), $universe);
        } catch (\Throwable $e) {
            error_log('[ALIEN CLEANUP PREVIEW] ' . $e->getMessage());
        }

        // Read-only dashboard for the third admin tab. Never changes queue/fleet state.
        $attackStats = [
            'queued' => 0, 'launched' => 0, 'returned' => 0,
            'reviewed' => 0, 'cancelled' => 0, 'attention' => 0,
        ];
        $attackRows = [];
        $attackOverviewError = false;
        try {
            $stats = Database::get()->select(
                "SELECT status, COUNT(*) AS amount
                 FROM uni1_alien_counterattacks
                 WHERE universe = :universe
                 GROUP BY status",
                [':universe' => $universe]
            );
            if (!is_array($stats)) {
                throw new \RuntimeException('Counterattack statistics unavailable');
            }
            foreach ($stats as $stat) {
                $status = (string) $stat['status'];
                $amount = (int) $stat['amount'];
                if (array_key_exists($status, $attackStats)) {
                    $attackStats[$status] += $amount;
                } else {
                    $attackStats['attention'] += $amount;
                }
            }

            // Show true fleet presence separately: a launched journal/status
            // by itself does not prove that the fleet is still airborne.
            $recent = Database::get()->select(
                "SELECT q.id, q.event_id, q.alien_level, q.attack_type,
                        q.target_planet_id, q.status, q.scheduled_at, q.fleet_id,
                        l.phase AS journal_phase,
                        f.fleet_id AS active_fleet_id,
                        f.fleet_start_time, f.fleet_end_time
                 FROM uni1_alien_counterattacks q
                 LEFT JOIN uni1_alien_attack_launches l
                    ON l.universe = q.universe AND l.queue_id = q.id
                 LEFT JOIN %%FLEETS%% f
                    ON f.fleet_universe = q.universe AND f.fleet_id = q.fleet_id
                 WHERE q.universe = :universe
                 ORDER BY q.id DESC
                 LIMIT 30",
                [':universe' => $universe]
            );
            if (!is_array($recent)) {
                throw new \RuntimeException('Counterattack list unavailable');
            }
            $types = [
                'heavy' => self::adminText('alien_admin_attack_type_heavy'),
                'surprise' => self::adminText('alien_admin_attack_type_surprise'),
                'scout' => self::adminText('alien_admin_attack_type_scout'),
                'breach' => self::adminText('alien_admin_attack_type_breach'),
                'retaliation' => self::adminText('alien_admin_attack_type_retaliation'),
            ];
            foreach ($recent as $attack) {
                $status = (string) $attack['status'];
                $type = (string) $attack['attack_type'];
                $scheduled = (int) $attack['scheduled_at'];
                $arrival = (int) ($attack['fleet_start_time'] ?? 0);
                $return = (int) ($attack['fleet_end_time'] ?? 0);
                $attackRows[] = [
                    'id' => (int) $attack['id'],
                    'event_id' => (int) $attack['event_id'],
                    'level' => (int) $attack['alien_level'],
                    'type' => $types[$type] ?? $type,
                    'target_id' => (int) $attack['target_planet_id'],
                    'status' => $status,
                    'journal_phase' => (string) ($attack['journal_phase'] ?? '-'),
                    'fleet_id' => $attack['fleet_id'] === null ? '-' : (string)(int)$attack['fleet_id'],
                    'has_fleet' => $attack['active_fleet_id'] !== null,
                    'scheduled' => $scheduled > 0 ? date('d.m.Y H:i:s', $scheduled) : '-',
                    'arrival' => $arrival > 0 ? date('d.m.Y H:i:s', $arrival) : '-',
                    'return' => $return > 0 ? date('d.m.Y H:i:s', $return) : '-',
                ];
            }
        } catch (\Throwable $e) {
            $attackOverviewError = true;
            error_log('[ALIEN ADMIN OVERVIEW] ' . $e->getMessage());
        }

        // Konfiguration lesen; diese Verwaltungsansicht startet keine Spielaktionen.
        $reactionSettings = $this->loadReactionSettings($universe);
        $bonusSettings = $this->loadBonusSettings($universe);
        $energySabotageSettings = $this->loadEnergySabotageSettings($universe);

        $this->assign([
            'alienAttackCleanup' => $alienCleanup,
            'alienAttackStats' => $attackStats,
            'alienAttackRows' => $attackRows,
            'alienAttackOverviewError' => $attackOverviewError,
            'alienNpcId' => $alienNpcId,
            'alienSessionActive' => $alienSessionActive,
            'alienTestCsrf' => $alienTestCsrf,
            'alienSettingsSaveCsrf' => $alienSessionActive ? CsrfService::issue('alien-settings-save') : '',
            'alienSettingsResetCsrf' => $alienSessionActive ? CsrfService::issue('alien-settings-reset') : '',
            'alienPreview' => $alienPreview,
            'alienPreviewStatus' => $alienPreviewStatus,
            'alienPreviewPlanetId' => $previewPlanetId,
            'alienEvents' => $events,
            'alienSettings' => $settings,
            'alienLiveCounterattacksEnabled' => $liveCounterattacksEnabled,
            'alienReactionSettings' => $reactionSettings,
            'alienBonusSettings' => $bonusSettings,
            'alienEnergySabotageSettings' => $energySabotageSettings,
            'alienLevelProfiles' => AlienEventManager::getLevelProfiles($universe),
            'alienUniverse' => $universe,
        ]);
        $this->display('page.alienPlanets.default.tpl');
    }


    /** Create the dedicated NPC only on a CSRF-authenticated admin POST. */
    public function createAlienNpc(): void
    {
        $this->requirePost();
        $back = [['url' => 'admin.php?page=alienPlanets&mode=show', 'label' => 'Zurueck']];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage('Sicherheitspruefung fehlgeschlagen.', $back);
            return;
        }
        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        try {
            $npcId = AlienEventManager::createAlienNpc((int)Universe::getEmulated());
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage('Alien-NPC erfolgreich erstellt (ID ' . $npcId
                . '). Forschung: 12/12/12. Kein Heimatplanet.', $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN NPC CREATE] ' . $e->getMessage());
            $this->printMessage('Alien-NPC wurde nicht erstellt: '
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /** Manual, CSRF-protected admin test. Never triggered by a GET request. */
    public function createTestPlanet(): void
    {
        global $LNG;
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show',
            'label' => $LNG['uvs_back'] ?? self::adminText('alien_admin_php_001'),
        ]];

        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            error_log('[ALIEN TEST CREATE] Invalid CSRF or inactive admin session.');
            $this->printMessage($LNG['alien_create_invalid'] ?? self::adminText('alien_admin_php_007'), $back);
            return;
        }
        
        
        // Alien-CSRF-Test: Nur Token pruefen, keinen Planeten erstellen.
        if (isset($_POST['alien_csrf_only'])
            && $_POST['alien_csrf_only'] === '1') {

            $this->printMessage(
                self::adminText('alien_admin_php_008'),
                $back
            );
            return;
        }


        // Level selection (1-5), validated server-side; never trust the HTML selector.
        $rawLevel = $_POST['alien_level'] ?? null;
        if (!is_string($rawLevel) || !preg_match('/^[1-5]$/D', $rawLevel)) {
            $this->printMessage(self::adminText('alien_admin_php_009'), $back);
            return;
        }

        $raw = $_POST['home_planet_id'] ?? null;
        if (!is_scalar($raw) || !preg_match('/^[1-9][0-9]*$/D', (string)$raw)
            || (float)$raw > PHP_INT_MAX) {
            $this->printMessage($LNG['alien_create_invalid'] ?? 'Ungueltige Hauptplanet-ID.', $back);
            return;
        }

        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        try {
            $result = AlienEventManager::createTestPlanet(
                (int)Universe::getEmulated(), (int)$raw, (int)$rawLevel
            );
            // One-time token: new token on the next page render.
            unset($_SESSION['alien_test_csrf']);
            $message = sprintf(
                $LNG['alien_create_success'] ?? 'Alien-Planet erstellt: %s (Planet-ID %d, Event-ID %d).',
                $result['coords'], $result['planet_id'], $result['event_id']
            );
            $this->printMessage($message . sprintf(self::adminText('alien_admin_php_created_detail'), (int)$result['alien_level'], (int)$result['defense_strength']), $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN TEST CREATE] ' . $e->getMessage());
            $this->printMessage(
                ($LNG['alien_create_error'] ?? 'Erstellung abgebrochen. Server-Log pruefen.')
                . ' ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'),
                $back
            );
        }
    }

    /** Manual retreat: POST + existing admin session CSRF; no deletion. */
    public function beginAlienRetreat(): void
    {
        global $LNG;
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show',
            'label' => $LNG['uvs_back'] ?? self::adminText('alien_admin_php_001'),
        ]];

        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }

        $rawEvent = $_POST['event_id'] ?? null;
        if (!is_string($rawEvent) || !preg_match('/^[1-9][0-9]*$/D', $rawEvent)
            || (float)$rawEvent > PHP_INT_MAX) {
            $this->printMessage(self::adminText('alien_admin_php_010'), $back);
            return;
        }

        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        try {
            AlienEventManager::beginRetreat((int)Universe::getEmulated(), (int)$rawEvent);
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage(self::adminText('alien_admin_php_011'), $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN RETREAT] ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_012') . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /** CSRF protected, manual Alien removal; normal planet deletion is untouched. */
    public function removeAlienPlanet(): void
    {
        global $LNG;
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show',
            'label' => $LNG['uvs_back'] ?? self::adminText('alien_admin_php_001'),
        ]];

        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }
        $raw = $_POST['event_id'] ?? null;
        if (!is_string($raw) || !preg_match('/^[1-9][0-9]*$/D', $raw)
            || (float)$raw > PHP_INT_MAX) {
            $this->printMessage(self::adminText('alien_admin_php_010'), $back);
            return;
        }

        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        try {
            $result = AlienEventManager::removeRetreatingPlanet(
                (int)Universe::getEmulated(), (int)$raw
            );
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage(
                sprintf(self::adminText('alien_admin_php_remove_done'), (int)$result['planet_id'], $result['coords'], (int)$result['event_id']),
                $back
            );
        } catch (\Throwable $e) {
            error_log('[ALIEN DELETE] ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_013')
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /**
     * Remove only the journal row of a FINISHED Alien event.
     * Never delete any planet, fleet, reward, or counterattack record.
     * The additional locks serialize against Alien planet cleanup and fleet launch.
     */
    public function deleteFinishedEvent(): void
    {
        $this->requirePost();
        $back = [['url' => 'admin.php?page=alienPlanets&mode=show', 'label' => self::adminText('alien_admin_php_001')]];

        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }

        $rawId = $_POST['event_id'] ?? null;
        if (!is_string($rawId) || !preg_match('/^[1-9][0-9]*$/D', $rawId)
            || (float)$rawId > PHP_INT_MAX) {
            $this->printMessage(self::adminText('alien_admin_php_010'), $back);
            return;
        }

        $universe = (int)Universe::getEmulated();
        $eventId = (int)$rawId;
        $db = Database::get();
        $createLock = 'alien-create-u' . $universe;
        $fleetLock = 'alien-fleet-u' . $universe;
        $hasCreateLock = false;
        $hasFleetLock = false;
        $message = '';

        try {
            $locked = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired',
                [':name' => $createLock], 'acquired');
            if ((int)$locked !== 1) {
                throw new RuntimeException(self::adminText('alien_admin_php_019'));
            }
            $hasCreateLock = true;

            $locked = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired',
                [':name' => $fleetLock], 'acquired');
            if ((int)$locked !== 1) {
                throw new RuntimeException(self::adminText('alien_admin_php_020'));
            }
            $hasFleetLock = true;

            $event = $db->selectSingle(
                "SELECT id, planet_id, galaxy, system, planet
                 FROM %%ALIEN_EVENTS%%
                 WHERE id = :eventId AND universe = :universe AND status = 'finished'
                 LIMIT 1",
                [':eventId' => $eventId, ':universe' => $universe]
            );
            if (!is_array($event)) {
                throw new RuntimeException(self::adminText('alien_admin_php_014'));
            }

            $planetId = (int)($event['planet_id'] ?? 0);
            $params = [
                ':universe' => $universe,
                ':planetId' => $planetId,
                ':galaxy' => (int)$event['galaxy'],
                ':system' => (int)$event['system'],
                ':position' => (int)$event['planet'],
            ];
            // Fail closed on any planet remaining at these coordinates,
            // including an accidentally re-used position.
            $planets = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%PLANETS%%
                 WHERE universe = :universe AND
                    (id = :planetId OR (galaxy = :galaxy AND system = :system AND planet = :position))',
                $params, 'amount'
            );
            if ((int)$planets !== 0) {
                throw new RuntimeException(self::adminText('alien_admin_php_015'));
            }

            // Prevent erasing a journal still linked to an in-flight fleet.
            $fleets = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%FLEETS%%
                 WHERE fleet_universe = :universe AND
                   (fleet_start_id = :planetId OR fleet_end_id = :planetId
                    OR (fleet_start_galaxy = :galaxy AND fleet_start_system = :system AND fleet_start_planet = :position AND fleet_start_type = 1)
                    OR (fleet_end_galaxy = :galaxy AND fleet_end_system = :system AND fleet_end_planet = :position AND fleet_end_type = 1))',
                $params, 'amount'
            );
            if ((int)$fleets !== 0) {
                throw new RuntimeException(self::adminText('alien_admin_php_016'));
            }

            // Phase 3D queue entries must never be orphaned, including history.
            // Missing table / SQL error -> refuse deletion instead of ignoring it.
            $counterattacks = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM uni1_alien_counterattacks
                 WHERE universe = :universe AND event_id = :eventId',
                [':universe' => $universe, ':eventId' => $eventId], 'amount'
            );
            if ((int)$counterattacks !== 0) {
                throw new RuntimeException(self::adminText('alien_admin_php_017'));
            }

            $db->delete(
                "DELETE FROM %%ALIEN_EVENTS%%
                 WHERE id = :eventId AND universe = :universe AND status = 'finished'",
                [':eventId' => $eventId, ':universe' => $universe]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException(self::adminText('alien_admin_php_018'));
            }
            error_log('[ALIEN ADMIN CLEANUP] Finished event #' . $eventId . ' removed from event journal.');
            $message = sprintf(self::adminText('alien_admin_php_event_removed'), $eventId);
        } catch (\Throwable $e) {
            error_log('[ALIEN ADMIN CLEANUP] Event #' . $eventId . ': ' . $e->getMessage());
            $message = self::adminText('alien_admin_php_013') . $e->getMessage();
        } finally {
            if ($hasFleetLock) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                        [':name' => $fleetLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN ADMIN CLEANUP] Fleet lock release: ' . $e->getMessage());
                }
            }
            if ($hasCreateLock) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                        [':name' => $createLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN ADMIN CLEANUP] Create lock release: ' . $e->getMessage());
                }
            }
        }
        if (str_contains($message, 'fehlgeschlagen') || str_contains($message, 'verweigert')) {
            $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        }
        $this->printMessage($message, $back);
    }

    /**
     * Read-only, conservative eligibility check for counterattack HISTORY cleanup.
     * A successful snapshot is NOT sufficient for deletion; check again under locks.
     */
    private function inspectCounterattackCleanup($db, int $universe): array
    {
        if ($universe < 1) {
            throw new RuntimeException(self::adminText('alien_admin_php_021'));
        }
        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        $npcId = AlienEventManager::getAlienNpcId($universe);
        if ($npcId === null) {
            throw new RuntimeException(self::adminText('alien_admin_php_022'));
        }

        $count = static function (string $sql, array $params) use ($db): int {
            $value = $db->selectSingle($sql, $params, 'amount');
            if ($value === false || $value === null || !is_numeric($value)) {
                throw new RuntimeException(self::adminText('alien_admin_php_023'));
            }
            return (int)$value;
        };
        $params = [':universe' => $universe];
        $queues = $count('SELECT COUNT(*) AS amount FROM uni1_alien_counterattacks
                          WHERE universe = :universe', $params);
        $journals = $count('SELECT COUNT(*) AS amount FROM uni1_alien_attack_launches
                            WHERE universe = :universe', $params);
        $unsafeQueues = $count(
            "SELECT COUNT(*) AS amount FROM uni1_alien_counterattacks
             WHERE universe = :universe
               AND (status IS NULL OR status NOT IN ('returned','reviewed','cancelled'))",
            $params
        );
        if ($unsafeQueues !== 0) {
            return ['allowed'=>false, 'queues'=>$queues, 'journals'=>$journals,
                'message'=>self::adminText('alien_admin_php_043')];
        }

        // Orphaned or mismatched launch journals are *never* erased automatically.
        // In this project: reviewed -> planned, returned -> returned.
        $unsafeJournals = $count(
            "SELECT COUNT(*) AS amount
             FROM uni1_alien_attack_launches l
             LEFT JOIN uni1_alien_counterattacks q
               ON q.id = l.queue_id AND q.universe = l.universe
             WHERE l.universe = :universe
               AND (q.id IS NULL OR l.phase IS NULL
                    OR NOT (
                        (q.status = 'returned' AND l.phase = 'returned')
                        OR (q.status = 'reviewed' AND l.phase = 'planned')
                        OR (q.status = 'cancelled' AND l.phase IN ('planned','cancelled'))
                    ))",
            $params
        );
        if ($unsafeJournals !== 0) {
            return ['allowed'=>false, 'queues'=>$queues, 'journals'=>$journals,
                'message'=>self::adminText('alien_admin_php_044')];
        }

        // The NPC must have no active fleet anywhere in this universe.
        $npcFleets = $count(
            'SELECT COUNT(*) AS amount FROM %%FLEETS%%
             WHERE fleet_universe = :universe AND fleet_owner = :npcId',
            [':universe'=>$universe, ':npcId'=>$npcId]
        );
        if ($npcFleets !== 0) {
            return ['allowed'=>false, 'queues'=>$queues, 'journals'=>$journals,
                'message'=>self::adminText('alien_admin_php_045')];
        }
        return ['allowed'=>true, 'queues'=>$queues, 'journals'=>$journals,
            'message'=>self::adminText('alien_admin_php_042')];
    }

    /**
     * Explicit, CSRF protected history cleanup. Holds the existing Alien locks
     * in their established order and re-checks all safety preconditions.
     * Does NOT touch event journals, planet records, fleet logs or battle reports.
     */
    public function cleanupCounterattackHistory(): void
    {
        $this->requirePost();
        $back = [['url'=>'admin.php?page=alienPlanets&mode=show&tab=attacks',
                  'label'=>self::adminText('alien_admin_php_002')]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }
        if (($_POST['confirm_counterattack_cleanup'] ?? null) !== '1') {
            $this->printMessage(self::adminText('alien_admin_php_024'), $back);
            return;
        }

        $universe = (int)Universe::getEmulated();
        $db = Database::get();
        $createLock = 'alien-create-u' . $universe;
        $fleetLock = 'alien-fleet-u' . $universe;
        $createLocked = false;
        $fleetLocked = false;
        try {
            $lock = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired',
                [':name'=>$createLock], 'acquired');
            if ((int)$lock !== 1) {
                throw new RuntimeException(self::adminText('alien_admin_php_019'));
            }
            $createLocked = true;
            $lock = $db->selectSingle('SELECT GET_LOCK(:name, 5) AS acquired',
                [':name'=>$fleetLock], 'acquired');
            if ((int)$lock !== 1) {
                throw new RuntimeException(self::adminText('alien_admin_php_020'));
            }
            $fleetLocked = true;

            $snapshot = $this->inspectCounterattackCleanup($db, $universe);
            if (!$snapshot['allowed']) {
                throw new RuntimeException((string)$snapshot['message']);
            }
            $queues = (int)$snapshot['queues'];
            $journals = (int)$snapshot['journals'];
            if ($queues === 0 && $journals === 0) {
                $message = self::adminText('alien_admin_php_025');
            } else {
                // Delete child journals FIRST. If the second statement fails,
                // the remaining queue history can be safely cleaned up later.
                // MyISAM/InnoDB are mixed in this project: do not claim rollback.
                $db->delete(
                    "DELETE l FROM uni1_alien_attack_launches l
                     INNER JOIN uni1_alien_counterattacks q
                       ON q.id = l.queue_id AND q.universe = l.universe
                     WHERE q.universe = :universe
                       AND q.status IN ('returned','reviewed','cancelled')",
                    [':universe'=>$universe]
                );
                $db->delete(
                    "DELETE FROM uni1_alien_counterattacks
                     WHERE universe = :universe
                       AND status IN ('returned','reviewed','cancelled')",
                    [':universe'=>$universe]
                );
                // Confirm no matching rows are left before saying success.
                $remaining = $this->inspectCounterattackCleanup($db, $universe);
                if (!$remaining['allowed'] || $remaining['queues'] !== 0 || $remaining['journals'] !== 0) {
                    throw new RuntimeException(self::adminText('alien_admin_php_026'));
                }
                error_log('[ALIEN ADMIN CLEANUP] universe=' . $universe
                    . ' queues=' . $queues . ' journals=' . $journals);
                $message = sprintf(self::adminText('alien_admin_php_cleanup_done'), $queues, $journals);
            }
            unset($_SESSION['alien_test_csrf']);
        } catch (\Throwable $e) {
            error_log('[ALIEN ADMIN CLEANUP ERROR] universe=' . $universe . ': ' . $e->getMessage());
            $message = self::adminText('alien_admin_php_013')
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        } finally {
            if ($fleetLocked) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                        [':name'=>$fleetLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN ADMIN CLEANUP] Fleet lock release: ' . $e->getMessage());
                }
            }
            if ($createLocked) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:name) AS released',
                        [':name'=>$createLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN ADMIN CLEANUP] Create lock release: ' . $e->getMessage());
                }
            }
        }
        $this->printMessage($message, $back);
    }

    /** Save resources for each level, keeping combat and default defenses unchanged. */
    public function saveLevelProfiles(): void
    {
        $this->requirePost();
        $back = [['url' => 'admin.php?page=alienPlanets&mode=show', 'label' => self::adminText('alien_admin_php_001')]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }
        $universe = (int)Universe::getEmulated();
        require_once ROOT_PATH . 'includes/classes/alien/AlienEventManager.php';
        try {
            $profiles = AlienEventManager::getLevelProfiles($universe);
            foreach ($profiles as $level => &$profile) {
                foreach (['metal', 'crystal', 'deuterium'] as $field) {
                    $raw = $_POST['res_' . $level . '_' . $field] ?? null;
                    if (!is_string($raw) || !preg_match('/^[0-9]{1,10}$/D', $raw)
                        || (float)$raw > 1000000000) {
                        throw new RuntimeException(sprintf(self::adminText('alien_admin_php_invalid_resources'), $level));
                    }
                    $profile[$field] = (int)$raw;
                }
            }
            unset($profile);
            $json = json_encode($profiles, JSON_THROW_ON_ERROR);
            // An alien settings row must already exist (normal admin setup).
            $db = Database::get();
            $exists = $db->selectSingle(
                'SELECT universe FROM %%ALIEN_SETTINGS%% WHERE universe = :universe',
                [':universe' => $universe]
            );
            if (!is_array($exists)) {
                throw new RuntimeException(self::adminText('alien_admin_php_028'));
            }
            $db->update(
                'UPDATE %%ALIEN_SETTINGS%% SET level_profiles = :profiles, updated_at = :now
                 WHERE universe = :universe',
                [':profiles' => $json, ':now' => time(), ':universe' => $universe]
            );
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage(self::adminText('alien_admin_php_027'), $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN PROFILES] ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_029') . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /** Admin-Konfiguration der Alien-Reaktionen lesen. */
    private function loadReactionSettings(int $universe): array
    {
        $settings = [
            'cooldown_minutes' => 10,
            'weights' => self::REACTION_DEFAULT_WEIGHTS,
            'rewards' => self::REACTION_DEFAULT_REWARDS,
        ];
        try {
            $row = Database::get()->selectSingle(
                'SELECT config_json FROM uni1_alien_reaction_settings WHERE universe = :universe',
                [':universe' => $universe]
            );
            if (!is_array($row) || !isset($row['config_json'])) {
                return $settings;
            }
            $decoded = json_decode((string)$row['config_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                return $settings;
            }
            // Verwende nur die bekannten Felder; fehlende Felder behalten Defaults.
            if (isset($decoded['cooldown_minutes']) && is_int($decoded['cooldown_minutes'])
                && $decoded['cooldown_minutes'] >= 2 && $decoded['cooldown_minutes'] <= 30) {
                $settings['cooldown_minutes'] = $decoded['cooldown_minutes'];
            }
            foreach (['weights', 'rewards'] as $group) {
                if (!isset($decoded[$group]) || !is_array($decoded[$group])) {
                    continue;
                }
                foreach ($settings[$group] as $level => $defaults) {
                    if (!isset($decoded[$group][$level]) || !is_array($decoded[$group][$level])) {
                        continue;
                    }
                    foreach ($defaults as $key => $default) {
                        $value = $decoded[$group][$level][$key] ?? null;
                        if (is_int($value) && $value >= 0 && $value <= 1000000000) {
                            $settings[$group][$level][$key] = $value;
                        }
                    }
                }
            }
            return $settings;
        } catch (\Throwable $e) {
            // Ohne SQL-Installation: vorhandene Admin-Seite kann weiterhin angezeigt werden.
            error_log('[ALIEN REACTION CONFIG] Lesen fehlgeschlagen: ' . $e->getMessage());
            return $settings;
        }
    }

    /** Eigene Tabelle; alle fuenf Varianten werden zusammen gespeichert. */
    private function loadBonusSettings(int $universe): array
    {
        $defaults = self::BONUS_DEFAULT_VARIANTS;
        try {
            $row = Database::get()->selectSingle(
                'SELECT config_json FROM uni1_alien_bonus_settings WHERE universe = :universe LIMIT 1',
                [':universe' => $universe]
            );
            if (!is_array($row) || !isset($row['config_json'])) {
                return $defaults;
            }
            $variants = json_decode((string)$row['config_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($variants) || count($variants) !== 5) {
                throw new RuntimeException(self::adminText('alien_admin_php_032'));
            }
            $validated = [];
            foreach ($defaults as $index => $unused) {
                $variant = $variants[$index] ?? null;
                if (!is_array($variant) || !isset($variant['percent'], $variant['hours'])
                    || !is_int($variant['percent']) || !is_int($variant['hours'])
                    || $variant['percent'] < 1 || $variant['percent'] > 200
                    || $variant['hours'] < 1 || $variant['hours'] > 168) {
                    throw new RuntimeException(sprintf(self::adminText('alien_admin_php_invalid_bonus'), $index));
                }
                $validated[$index] = [
                    'percent' => $variant['percent'],
                    'hours' => $variant['hours'],
                ];
            }
            return $validated;
        } catch (\Throwable $e) {
            error_log('[ALIEN BONUS CONFIG] Lesen fehlgeschlagen: ' . $e->getMessage());
            return $defaults;
        }
    }

    /** Bonusvarianten speichern. */
    public function saveBonusSettings(): void
    {
        global $LNG;
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show&tab=bonus',
            'label' => $LNG['alien_bonus_back'] ?? 'Zurueck zum Produktionsbonus',
        ]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }

        try {
            $variants = [];
            foreach (self::BONUS_DEFAULT_VARIANTS as $index => $unused) {
                $variants[$index] = [
                    'percent' => $this->readReactionInt('bonus_percent_' . $index, 1, 200),
                    'hours' => $this->readReactionInt('bonus_hours_' . $index, 1, 168),
                ];
            }
            $json = json_encode($variants, JSON_THROW_ON_ERROR);
            $universe = (int)Universe::getEmulated();
            $db = Database::get();
            $now = time();
            $db->insert(
                'INSERT INTO uni1_alien_bonus_settings (universe, config_json, created_at, updated_at)
                 VALUES (:universe, :config, :created, :updated)
                 ON DUPLICATE KEY UPDATE config_json = VALUES(config_json), updated_at = VALUES(updated_at)',
                [':universe' => $universe, ':config' => $json,
                 ':created' => $now, ':updated' => $now]
            );
            $readback = $db->selectSingle(
                'SELECT config_json FROM uni1_alien_bonus_settings WHERE universe = :universe LIMIT 1',
                [':universe' => $universe]
            );
            if (!is_array($readback) || (string)$readback['config_json'] !== $json) {
                throw new RuntimeException(self::adminText('alien_admin_php_030'));
            }
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage($LNG['alien_bonus_saved'] ?? 'Alien-Bonusvarianten gespeichert.', $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN BONUS CONFIG] Speichern fehlgeschlagen: ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_029') . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /** Separates Admin-Panel: fuenf Sabotagevarianten aus einer eigenen Tabelle. */
    private function loadEnergySabotageSettings(int $universe): array
    {
        $defaults = self::ENERGY_SABOTAGE_DEFAULT_VARIANTS;
        try {
            $row = Database::get()->selectSingle(
                'SELECT config_json FROM uni1_alien_energy_sabotage_settings WHERE universe = :universe LIMIT 1',
                [':universe' => $universe]
            );
            if (!is_array($row) || !isset($row['config_json'])) {
                return $defaults;
            }
            $variants = json_decode((string)$row['config_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($variants) || count($variants) !== 5) {
                throw new RuntimeException(self::adminText('alien_admin_php_031'));
            }
            $validated = [];
            foreach ($defaults as $index => $unused) {
                $variant = $variants[$index] ?? null;
                if (!is_array($variant) || !isset($variant['percent'], $variant['hours'])
                    || !is_int($variant['percent']) || !is_int($variant['hours'])
                    || $variant['percent'] < 1 || $variant['percent'] > 95
                    || $variant['hours'] < 1 || $variant['hours'] > 168) {
                    throw new RuntimeException(sprintf(self::adminText('alien_admin_php_invalid_sabotage'), $index));
                }
                $validated[$index] = [
                    'percent' => $variant['percent'],
                    'hours' => $variant['hours'],
                ];
            }
            return $validated;
        } catch (\Throwable $e) {
            // Auch ohne neue Tabelle bleiben die bisherigen Admin-Reiter erreichbar.
            error_log('[ALIEN ENERGY SABOTAGE CONFIG] Lesen fehlgeschlagen: ' . $e->getMessage());
            return $defaults;
        }
    }

    /** Nur Admin-Speicherung, keine Aktivierung einer Stoerung im Spiel. */
    public function saveEnergySabotageSettings(): void
    {
        global $LNG;
        $LNG->includeData(['alien']);
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show&tab=energySabotage',
            'label' => $LNG['alien_energy_sabotage_back'] ?? 'Zurueck zur Energiesabotage',
        ]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }
        try {
            $variants = [];
            foreach (self::ENERGY_SABOTAGE_DEFAULT_VARIANTS as $index => $unused) {
                $variants[$index] = [
                    'percent' => $this->readReactionInt('energy_sabotage_percent_' . $index, 1, 95),
                    'hours' => $this->readReactionInt('energy_sabotage_hours_' . $index, 1, 168),
                ];
            }
            $json = json_encode($variants, JSON_THROW_ON_ERROR);
            $universe = (int)Universe::getEmulated();
            $db = Database::get();
            $now = time();
            $db->insert(
                'INSERT INTO uni1_alien_energy_sabotage_settings (universe, config_json, created_at, updated_at)
                 VALUES (:universe, :config, :created, :updated)
                 ON DUPLICATE KEY UPDATE config_json = VALUES(config_json), updated_at = VALUES(updated_at)',
                [':universe' => $universe, ':config' => $json,
                 ':created' => $now, ':updated' => $now]
            );
            $readback = $db->selectSingle(
                'SELECT config_json FROM uni1_alien_energy_sabotage_settings WHERE universe = :universe LIMIT 1',
                [':universe' => $universe]
            );
            if (!is_array($readback) || (string)$readback['config_json'] !== $json) {
                throw new RuntimeException(self::adminText('alien_admin_php_030'));
            }
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage(
                $LNG['alien_energy_sabotage_saved'] ?? 'Energiesabotage-Varianten gespeichert.',
                $back
            );
        } catch (\Throwable $e) {
            error_log('[ALIEN ENERGY SABOTAGE CONFIG] Speichern fehlgeschlagen: ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_029')
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    /** CSRF-geschuetzte Konfiguration der Reaktionswahrscheinlichkeiten. */
    public function saveReactionSettings(): void
    {
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show&tab=reactions',
            'label' => self::adminText('alien_admin_php_003'),
        ]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }

        try {
            $cooldown = $this->readReactionInt('cooldown_minutes', 2, 30);
            $weights = [];
            $rewards = [];
            foreach (self::REACTION_DEFAULT_WEIGHTS as $level => $defaults) {
                $weights[$level] = [];
                foreach ($defaults as $type => $_unused) {
                    $weights[$level][$type] = $this->readReactionInt('weight_' . $level . '_' . $type, 0, 100);
                }
                if (array_sum($weights[$level]) !== 100) {
                    throw new RuntimeException(sprintf(self::adminText('alien_admin_php_invalid_weights'), $level));
                }
                $rewards[$level] = [];
                foreach (self::REACTION_DEFAULT_REWARDS[$level] as $field => $_unused) {
                    $rewards[$level][$field] = $this->readReactionInt('reward_' . $level . '_' . $field, 0, 1000000000);
                }
                foreach (['metal', 'crystal', 'deuterium'] as $resourceName) {
                    if ($rewards[$level][$resourceName . '_min'] > $rewards[$level][$resourceName . '_max']) {
                        throw new RuntimeException(sprintf(self::adminText('alien_admin_php_invalid_range'), $level, $resourceName));
                    }
                }
            }
            $json = json_encode([
                'cooldown_minutes' => $cooldown,
                'weights' => $weights,
                'rewards' => $rewards,
            ], JSON_THROW_ON_ERROR);
            $now = time();
            Database::get()->insert(
                'INSERT INTO uni1_alien_reaction_settings (universe, config_json, created_at, updated_at)
                 VALUES (:universe, :config, :created, :updated)
                 ON DUPLICATE KEY UPDATE config_json = VALUES(config_json), updated_at = VALUES(updated_at)',
                [':universe' => (int)Universe::getEmulated(), ':config' => $json,
                 ':created' => $now, ':updated' => $now]
            );
            // Wie bei Bonus und Energiesabotage: Speichern in der Datenbank bestaetigen.
            $readback = Database::get()->selectSingle(
                'SELECT config_json FROM uni1_alien_reaction_settings WHERE universe = :universe LIMIT 1',
                [':universe' => (int)Universe::getEmulated()]
            );
            if (!is_array($readback) || (string)$readback['config_json'] !== $json) {
                throw new RuntimeException(self::adminText('alien_admin_php_030'));
            }
            unset($_SESSION['alien_test_csrf']);
            $this->printMessage(self::adminText('alien_admin_php_033'), $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN REACTION CONFIG] Speichern: ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_029') . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    private function readReactionInt(string $key, int $min, int $max): int
    {
        $raw = $_POST[$key] ?? null;
        if (!is_string($raw) || !preg_match('/^[0-9]{1,10}$/D', $raw)) {
            throw new RuntimeException(self::adminText('alien_admin_php_034') . $key);
        }
        $value = (int)$raw;
        if ($value < $min || $value > $max) {
            throw new RuntimeException(self::adminText('alien_admin_php_035') . $key);
        }
        return $value;
    }

    /** Enable or disable REAL Alien fleets independently from reaction probability.
     * CSRF, admin session, explicit confirmation and fail-closed DB persistence.
     */
    public function saveLiveCounterattacks(): void
    {
        $this->requirePost();
        $back = [[
            'url' => 'admin.php?page=alienPlanets&mode=show',
            'label' => self::adminText('alien_admin_php_004'),
        ]];
        if (!$this->openAlienAdminSession()
            || !isset($_SESSION['alien_test_csrf'])
            || !is_string($_SESSION['alien_test_csrf'])
            || !is_string($_POST['alien_test_csrf'] ?? null)
            || !hash_equals($_SESSION['alien_test_csrf'], $_POST['alien_test_csrf'])) {
            $this->printMessage(self::adminText('alien_admin_php_007'), $back);
            return;
        }
        $raw = $_POST['enable_live_counterattacks'] ?? null;
        if (!is_string($raw) || !in_array($raw, ['0', '1'], true)) {
            $this->printMessage(self::adminText('alien_admin_php_036'), $back);
            return;
        }
        $enabled = (int)$raw;
        $universe = (int)Universe::getEmulated();
        try {
            $db = Database::get();
            // Refuse to enable if any interrupted/uncertain launches remain.
            // These require investigation instead of automated retries.
            if ($enabled === 1) {
                $unsafe = $db->selectSingle(
                    "SELECT COUNT(*) AS amount FROM uni1_alien_attack_launches
                     WHERE universe=:universe AND phase IN ('preparing','ships_added','uncertain')",
                    [':universe' => $universe], 'amount'
                );
                if ((int)$unsafe !== 0) {
                    throw new RuntimeException(self::adminText('alien_admin_php_037'));
                }
            }
            // No implicit creation of an incomplete settings row.
            $existing = $db->selectSingle(
                'SELECT universe FROM %%ALIEN_SETTINGS%% WHERE universe=:universe LIMIT 1',
                [':universe' => $universe]
            );
            if (!is_array($existing)) {
                throw new RuntimeException(self::adminText('alien_admin_php_028'));
            }
            $db->update(
                'UPDATE %%ALIEN_SETTINGS%% SET real_counterattacks_enabled=:enabled,
                 updated_at=:now WHERE universe=:universe',
                [':enabled' => $enabled, ':now' => time(), ':universe' => $universe]
            );
            // Verify persisted value; no success report before a read-back.
            $saved = $db->selectSingle(
                'SELECT real_counterattacks_enabled FROM %%ALIEN_SETTINGS%%
                 WHERE universe=:universe LIMIT 1',
                [':universe' => $universe], 'real_counterattacks_enabled'
            );
            if ((int)$saved !== $enabled) {
                throw new RuntimeException(self::adminText('alien_admin_php_038'));
            }
            unset($_SESSION['alien_test_csrf']);
            error_log('[ALIEN LIVE CONFIG] universe=' . $universe
                . ' real_counterattacks_enabled=' . $enabled);
            $this->printMessage($enabled
                ? self::adminText('alien_admin_php_039')
                : self::adminText('alien_admin_php_040'), $back);
        } catch (\Throwable $e) {
            error_log('[ALIEN LIVE CONFIG] Save failed: ' . $e->getMessage());
            $this->printMessage(self::adminText('alien_admin_php_041')
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), $back);
        }
    }

    public function send(): void
    {
        global $LNG;
        $this->requirePost();
        if (!allowedTo('ShowAlienPlanetsPage') || !CsrfService::checkPost('alien-settings-save')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }

        $new = [];
        foreach (self::LIMITS as $key => [$min, $max]) {
            $raw = $_POST[$key] ?? null;
            if (!is_scalar($raw) || !preg_match('/^\d+$/D', (string) $raw)) {
                $this->printMessage($LNG['alien_admin_invalid'] ?? 'Ungueltige Eingabe.');
                return;
            }
            $value = (int) $raw;
            if ($value < $min || $value > $max) {
                $this->printMessage($LNG['alien_admin_invalid'] ?? 'Ungueltige Eingabe.');
                return;
            }
            $new[$key] = $value;
        }

        foreach (['alien_attacks_enabled', 'sabotage_enabled'] as $key) {
            $raw = $_POST[$key] ?? '0';
            if (!is_string($raw) || !in_array($raw, ['0', '1'], true)) {
                $this->printMessage($LNG['alien_admin_invalid'] ?? 'Ungueltige Eingabe.');
                return;
            }
            $new[$key] = (int)$raw;
        }
        // Hidden legacy columns receive defaults only for newly created settings rows.
        $this->saveSettings($new);
        $this->successMessage();
    }

    public function resetDefaults(): void
    {
        $this->requirePost();
        if (!allowedTo('ShowAlienPlanetsPage') || !CsrfService::checkPost('alien-settings-reset')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }
        $this->saveSettings(self::DEFAULTS, true);
        $this->successMessage();
    }

    /**
     * Keep the existing 2Moons authentication, and resume only its PHP session.
     * The page never starts a new anonymous session or changes Session.class.php.
     */
    private function openAlienAdminSession(): bool
    {
        $session = Session::create();
        if ($session === null || (int) $session->adminAccess !== 1) {
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        // A closed PHP session still has an ID. Reopen that same session only.
        if (session_id() === '' || headers_sent()) {
            return false;
        }

        try {
            return session_start() && session_status() === PHP_SESSION_ACTIVE;
        } catch (\Throwable $e) {
            error_log('[ALIEN CSRF] Unable to resume existing session: ' . $e->getMessage());
            return false;
        }
    }

    private function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new RuntimeException('POST request required.');
        }
    }

    private function saveSettings(array $settings, bool $resetLegacy = false): void
    {
        $universe = (int) Universe::getEmulated();
        // These fields are intentionally absent from the normal settings form.
        // Supply them for INSERT, but never overwrite an existing hidden value on normal save.
        $settings += [
            'players_per_planet' => self::DEFAULTS['players_per_planet'],
            'sabotage_top_rank' => self::DEFAULTS['sabotage_top_rank'],
        ];
        $params = [':universe' => $universe];
        foreach (self::DEFAULTS as $key => $default) {
            if (!isset($settings[$key]) || !is_int($settings[$key])) {
                throw new LogicException('Incomplete Alien settings: ' . $key);
            }
            $params[':' . $key] = $settings[$key];
        }
        $params[':now'] = time();
        $legacyUpdate = $resetLegacy
            ? ', players_per_planet = VALUES(players_per_planet), sabotage_top_rank = VALUES(sabotage_top_rank)'
            : '';

        // Vorhandene Zeile aktualisieren oder je Universum neu anlegen.
        if (!Database::get()->insert(
            'INSERT INTO %%ALIEN_SETTINGS%%
                (universe, event_duration_days, players_per_planet, max_player_attacks,
                 alien_attacks_enabled, sabotage_enabled, sabotage_duration_hours,
                 sabotage_production_loss, sabotage_top_rank, created_at, updated_at)
             VALUES
                (:universe, :event_duration_days, :players_per_planet, :max_player_attacks,
                 :alien_attacks_enabled, :sabotage_enabled, :sabotage_duration_hours,
                 :sabotage_production_loss, :sabotage_top_rank, :now, :now_updated)
             ON DUPLICATE KEY UPDATE
                event_duration_days = VALUES(event_duration_days),
                max_player_attacks = VALUES(max_player_attacks),
                alien_attacks_enabled = VALUES(alien_attacks_enabled),
                sabotage_enabled = VALUES(sabotage_enabled),
                sabotage_duration_hours = VALUES(sabotage_duration_hours),
                sabotage_production_loss = VALUES(sabotage_production_loss),
                updated_at = VALUES(updated_at)' . $legacyUpdate,
            $params + [':now_updated' => $params[':now']]
        )) {
            throw new RuntimeException('Alien settings save failed.');
        }
    }

    private function successMessage(): void
    {
        global $LNG;
        $this->printMessage(
            $LNG['settings_successful'] ?? ($LNG['alien_admin_saved'] ?? 'Gespeichert.'),
            [[
                'url'   => 'admin.php?page=alienPlanets&mode=show',
                'label' => $LNG['uvs_back'] ?? self::adminText('alien_admin_php_001'),
            ]]
        );
    }
}