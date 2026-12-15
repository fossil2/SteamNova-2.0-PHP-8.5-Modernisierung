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
final class AlienEventManager
{
    // Dedicated image for newly created Alien planets.
    // Keep this value consistent with the planet-image path builder in the theme.
    private const ALIEN_PLANET_IMAGE = 'alien_planet_48';


    /** Configurable level data. Only resource amounts and defense are used at creation. */
    public static function defaultLevelProfiles(): array
    {
        return [
            1 => ['metal' => 5000, 'crystal' => 3000, 'deuterium' => 1000,
                  'defense' => [401 => 20, 402 => 10]],
            2 => ['metal' => 25000, 'crystal' => 15000, 'deuterium' => 5000,
                  'defense' => [401 => 80, 402 => 40, 403 => 10, 407 => 1]],
            3 => ['metal' => 100000, 'crystal' => 60000, 'deuterium' => 20000,
                  'defense' => [401 => 200, 402 => 120, 403 => 40, 404 => 10, 407 => 1, 408 => 1]],
            4 => ['metal' => 400000, 'crystal' => 250000, 'deuterium' => 100000,
                  'defense' => [401 => 600, 402 => 400, 403 => 150, 404 => 60, 406 => 15, 407 => 1, 408 => 1]],
            5 => ['metal' => 1500000, 'crystal' => 900000, 'deuterium' => 350000,
                  'defense' => [401 => 2000, 402 => 1500, 403 => 600, 404 => 250, 406 => 100, 407 => 1, 408 => 1]],
        ];
    }

    public static function getLevelProfiles(int $universe): array
    {
        $row = Database::get()->selectSingle(
            'SELECT level_profiles FROM %%ALIEN_SETTINGS%% WHERE universe = :universe',
            [':universe' => $universe]
        );
        if (!is_array($row) || $row['level_profiles'] === null || $row['level_profiles'] === '') {
            return self::defaultLevelProfiles();
        }
        $saved = json_decode((string)$row['level_profiles'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($saved)) {
            throw new RuntimeException('Alien level profiles are invalid.');
        }
        $profiles = self::defaultLevelProfiles();
        foreach ($profiles as $level => &$profile) {
            if (!isset($saved[$level]) || !is_array($saved[$level])) {
                throw new RuntimeException('Incomplete Alien level profile ' . $level);
            }
            foreach (['metal', 'crystal', 'deuterium'] as $field) {
                $v = $saved[$level][$field] ?? null;
                if (!is_int($v) || $v < 0 || $v > 1000000000) {
                    throw new RuntimeException('Invalid Alien resource profile ' . $level . '/' . $field);
                }
                $profile[$field] = $v;
            }
        }
        unset($profile);
        return $profiles;
    }

    /** Strength 3 = established baseline. Defenses scale, shields stay at most one. */
    public static function defenseForStrength(array $profile, int $strength): array
    {
        $factors = [1 => 0.50, 2 => 0.75, 3 => 1.00, 4 => 1.25, 5 => 1.50];
        if (!isset($factors[$strength])) {
            throw new RuntimeException('Invalid defense strength.');
        }
        $result = [];
        foreach ($profile['defense'] as $id => $amount) {
            $count = in_array((int)$id, [407, 408], true)
                ? min(1, (int)$amount)
                : (int)round((int)$amount * $factors[$strength]);
            if ($count > 0) {
                $result[(int)$id] = $count;
            }
        }
        return $result;
    }

    /**
     * Resolve exactly one dedicated Alien NPC in the selected universe.
     * Returns null if missing or ambiguous; never creates or edits accounts.
     */

    /**
     * Create exactly one dedicated Alien NPC without a home planet.
     * This is a system account, never a normal registration or playable login.
     */
    public static function createAlienNpc(int $universe): int
    {
        if ($universe < 1) {
            throw new RuntimeException('Ungueltiges Universum.');
        }

        $db = Database::get();
        $lockName = 'alien-create-u' . $universe;
        $acquired = $db->selectSingle(
            'SELECT GET_LOCK(:lockName, 5) AS acquired',
            [':lockName' => $lockName], 'acquired'
        );
        if ((int)$acquired !== 1) {
            throw new RuntimeException('Alien-Verwaltung ist beschaeftigt.');
        }

        try {
            // Fail closed on any existing flagged NPC, even if its flags are invalid.
            $marked = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%USERS%%
                 WHERE universe = :universe AND is_alien_npc = 1',
                [':universe' => $universe], 'amount'
            );
            if ((int)$marked !== 0) {
                throw new RuntimeException('Ein gekennzeichneter Alien-NPC existiert bereits. Bitte Daten pruefen.');
            }
            $named = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%USERS%%
                 WHERE universe = :universe AND username = :username',
                [':universe' => $universe, ':username' => 'Alien-Invasion'], 'amount'
            );
            if ((int)$named !== 0) {
                throw new RuntimeException('Der Name Alien-Invasion ist bereits vergeben.');
            }

            // Validate DB schema before the first write: never silently create an incomplete NPC.
            // The SteamNova Database::select() wrapper accepts SELECT statements,
            // not SHOW COLUMNS. Query information_schema using the actual table name.
            $userTable = DB_PREFIX;
            if (substr($userTable, -1) !== '_') {
                $userTable .= '_';
            }
            $userTable .= 'users';
            $description = $db->select(
                'SELECT COLUMN_NAME AS `Field`, IS_NULLABLE AS `Null`,
                        COLUMN_DEFAULT AS `Default`, EXTRA AS `Extra`,
                        CHARACTER_MAXIMUM_LENGTH AS `MaxLength`
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tableName',
                [':tableName' => $userTable]
            );
            if (!is_array($description) || !$description) {
                throw new RuntimeException('Tabellenschema USERS konnte nicht gelesen werden.');
            }
            $columns = [];
            foreach ($description as $field) {
                $columns[(string)$field['Field']] = $field;
            }
            $values = [
                'username' => 'Alien-Invasion',
                'universe' => $universe,
                'authlevel' => 0,
                'is_bot' => 0,
                'is_alien_npc' => 1,
                'id_planet' => 0,
            ];
            foreach (array_keys($values) as $column) {
                if (!isset($columns[$column])) {
                    throw new RuntimeException('Erforderliche NPC-Spalte fehlt: ' . $column);
                }
            }
            // Game technology IDs 109/110/111 (weapons/shields/armor) may have
            // different DB column names in forks: resolve them from the vars map.
            $resource = $GLOBALS['resource'] ?? null;
            if (!is_array($resource)) {
                try {
                    $vars = Cache::get()->getData('vars');
                    if (is_array($vars) && isset($vars['resource']) && is_array($vars['resource'])) {
                        $resource = $vars['resource'];
                    }
                } catch (\Throwable $ignored) {
                    // Error below, without creating an account.
                }
            }
            foreach ([109, 110, 111] as $techId) {
                $column = is_array($resource) ? ($resource[$techId] ?? null) : null;
                if (!is_string($column) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $column)
                    || !isset($columns[$column])) {
                    throw new RuntimeException('Forschungsspalte fuer Technik #' . $techId . ' nicht verfuegbar.');
                }
                $values[$column] = 12;
            }

            // NPC has no playable login. Legacy SteamNova may store passwords
            // in VARCHAR(32), so a 64-character hexadecimal string will fail.
            // Fail closed on a schema too narrow for a random 128-bit value.
            if (isset($columns['password'])) {
                $passwordMaxLength = $columns['password']['MaxLength'] ?? null;
                if ($passwordMaxLength !== null && (int)$passwordMaxLength < 32) {
                    throw new RuntimeException('Die Passwortspalte ist kuerzer als 32 Zeichen. NPC-Erstellung abgebrochen.');
                }
                $values['password'] = bin2hex(random_bytes(16)); // 32 hex characters
            }
            if (isset($columns['onlinetime'])) {
                $values['onlinetime'] = time();
            }
            if (isset($columns['db_deaktjava'])) {
                $values['db_deaktjava'] = 0;
            }
            if (isset($columns['email'])) {
                $values['email'] = 'alien-npc-u' . $universe . '@example.invalid';
            }
            if (isset($columns['email_2'])) {
                $values['email_2'] = 'alien-npc-u' . $universe . '@example.invalid';
            }

            // Detect mandatory columns that would otherwise yield partial MyISAM writes.
            foreach ($columns as $name => $meta) {
                $isAuto = stripos((string)($meta['Extra'] ?? ''), 'auto_increment') !== false;
                if (!array_key_exists($name, $values)
                    && (string)($meta['Null'] ?? '') === 'NO'
                    && $meta['Default'] === null && !$isAuto) {
                    throw new RuntimeException('Pflichtspalte ohne Standardwert: ' . $name
                        . '. NPC-Erstellung vor der Datenbankaenderung gestoppt.');
                }
            }
            $names = [];
            $placeholders = [];
            $params = [];
            foreach ($values as $name => $value) {
                $names[] = '`' . $name . '`';
                $placeholder = ':npc_' . $name;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $value;
            }
            $db->insert('INSERT INTO %%USERS%% (' . implode(', ', $names)
                . ') VALUES (' . implode(', ', $placeholders) . ')', $params);
            $npcId = (int)$db->lastInsertId();
            if ($npcId < 1 || self::getAlienNpcId($universe) !== $npcId) {
                // Do not delete unknown rows automatically from a non-transactional table.
                throw new RuntimeException('NPC-Kontrolle fehlgeschlagen: Datenbankeintrag pruefen, nicht erneut erstellen.');
            }
            return $npcId;
        } finally {
            try {
                $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
                    [':lockName' => $lockName], 'released');
            } catch (\Throwable $e) {
                error_log('[ALIEN NPC] Lock-Freigabe fehlgeschlagen: ' . $e->getMessage());
            }
        }
    }

    public static function getAlienNpcId(int $universe): ?int
    {
        if ($universe < 1) {
            return null;
        }

        $rows = Database::get()->select(
            'SELECT id FROM %%USERS%%
             WHERE universe = :universe
               AND is_alien_npc = 1
               AND is_bot = 0
               AND authlevel = 0
             ORDER BY id ASC
             LIMIT 2',
            [':universe' => $universe]
        );

        if (count($rows) !== 1) {
            return null;
        }

        $id = (int) $rows[0]['id'];
        return $id > 0 ? $id : null;
    }


    /**
     * One manual alien test, compatible with MyISAM PLANETS and InnoDB ALIEN_EVENTS.
     * Journal-first: never pretend that a MyISAM write can be rolled back.
     * A 'planned' journal is intentionally retained if creation fails or crashes.
     * Admin must inspect and reconcile it before another attempt.
     *
     * @return array{planet_id:int,event_id:int,coords:string,expires_at:int,alien_level:int}
     */
    public static function createTestPlanet(int $universe, int $homePlanetId, int $alienLevel = 1): array
    {
        if ($universe < 1 || $homePlanetId < 1) {
            throw new RuntimeException('Invalid universe or home planet ID.');
        }
        if ($alienLevel < 1 || $alienLevel > 5) {
            throw new RuntimeException('Alien level must be between 1 and 5.');
        }

        $db = Database::get();
        $lockName = 'alien-create-u' . $universe;
        $acquired = $db->selectSingle(
            'SELECT GET_LOCK(:lockName, 5) AS acquired',
            [':lockName' => $lockName], 'acquired'
        );
        if ((int)$acquired !== 1) {
            throw new RuntimeException('Another Alien creation is in progress.');
        }

        try {
            $npcId = self::getAlienNpcId($universe);
            if ($npcId === null) {
                throw new RuntimeException('Alien NPC missing or ambiguous.');
            }
            $home = $db->selectSingle(
                'SELECT p.id, p.id_owner FROM %%PLANETS%% p
                 INNER JOIN %%USERS%% u ON u.id = p.id_owner
                 WHERE p.id = :homeId AND p.universe = :universe
                   AND u.universe = :uUniverse AND u.id_planet = p.id
                   AND p.planet_type = 1 AND u.is_bot = 0 AND u.is_alien_npc = 0
                 LIMIT 1',
                [':homeId' => $homePlanetId, ':universe' => $universe, ':uUniverse' => $universe]
            );
            if (!is_array($home)) {
                throw new RuntimeException('A normal player home planet is required.');
            }
            $existing = $db->selectSingle(
                "SELECT COUNT(*) AS amount FROM %%ALIEN_EVENTS%%
                 WHERE universe = :universe AND status IN ('planned', 'active', 'retreating')",
                [':universe' => $universe], 'amount'
            );
            if ((int)$existing > 0) {
                throw new RuntimeException('An unfinished or unreconciled Alien event exists. Inspect it first.');
            }

            $pos = self::previewPosition($universe, $homePlanetId, 5);
            if ($pos === null) {
                throw new RuntimeException('No free nearby coordinates found.');
            }
            // Recheck at the point of use. The database UNIQUE index is the final guard.
            if (!PlayerUtil::isPositionFree($universe, $pos['galaxy'], $pos['system'], $pos['planet'])) {
                throw new RuntimeException('Selected planet position is no longer free.');
            }

            $settings = $db->selectSingle(
                'SELECT event_duration_days FROM %%ALIEN_SETTINGS%% WHERE universe = :universe',
                [':universe' => $universe]
            );
            $days = is_array($settings) ? (int)$settings['event_duration_days'] : 0;
            if ($days < 1 || $days > 30) {
                throw new RuntimeException('Alien settings missing or invalid.');
            }
            $now = time();
            $expires = $now + 86400 * $days;
            $coords = $pos['galaxy'] . ':' . $pos['system'] . ':' . $pos['planet'];

            // Five random defense strengths (no ships). Read all config before any MyISAM write.
            $profiles = self::getLevelProfiles($universe);
            $profile = $profiles[$alienLevel];
            $defenseStrength = random_int(1, 5);
            $defenseColumns = self::resolveEquipmentColumns(
                self::defenseForStrength($profile, $defenseStrength)
            );

            // DURABLE JOURNAL FIRST. This row survives a process crash or failed MyISAM INSERT.
            $db->insert(
                "INSERT INTO %%ALIEN_EVENTS%%
                 (universe, planet_id, target_user_id, galaxy, system, planet,
                  alien_type, defense_strength, status, attack_count, created_at, started_at, expires_at, finished_at)
                 VALUES (:universe, NULL, :ownerId, :galaxy, :system, :planet,
                         :alienLevel, :defenseStrength, 'planned', 0, :created, 0, :expires, 0)",
                [':universe' => $universe, ':alienLevel' => $alienLevel, ':defenseStrength' => $defenseStrength, ':ownerId' => (int)$home['id_owner'],
                 ':galaxy' => (int)$pos['galaxy'], ':system' => (int)$pos['system'],
                 ':planet' => (int)$pos['planet'], ':created' => $now, ':expires' => $expires]
            );
            $eventId = (int)$db->lastInsertId();
            if ($eventId < 1) {
                throw new RuntimeException('Event journal could not be created.');
            }

            // Do not automatically delete an NPC planet on any subsequent failure:
            // MyISAM has no rollback. Leave 'planned' as a recovery marker instead.
            $planetId = (int)PlayerUtil::createPlanet(
                (int)$pos['galaxy'], (int)$pos['system'], (int)$pos['planet'],
                $universe, $npcId, 'Alien-Invasion', false, 0
            );
            if ($planetId < 1) {
                throw new RuntimeException('Planet creation returned no ID; inspect planned event #' . $eventId);
            }
            // Link the MyISAM planet to the durable journal BEFORE equipping it.
            // A failure during equipment assignment leaves a PLANNED event with
            // a planet ID, so an administrator can inspect/reconcile it safely.
            $db->update(
                "UPDATE %%ALIEN_EVENTS%% SET planet_id = :planetId
                 WHERE id = :eventId AND universe = :universe AND status = 'planned' AND planet_id IS NULL",
                [':planetId' => $planetId, ':eventId' => $eventId, ':universe' => $universe]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Planet journal linking failed; inspect planned event #' . $eventId);
            }

            // A single guarded MyISAM UPDATE assigns the full initial garrison.
            // It does not add to existing values, and never touches other planets.
            self::equipNewAlienPlanet($db, $universe, $npcId, $planetId, $defenseColumns,
                $profile);

            $db->update(
                "UPDATE %%ALIEN_EVENTS%% SET status = 'active', started_at = :started
                 WHERE id = :eventId AND universe = :universe AND planet_id = :planetId
                   AND status = 'planned'",
                [':planetId' => $planetId, ':started' => $now,
                 ':eventId' => $eventId, ':universe' => $universe]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Event activation failed; inspect planned event #' . $eventId);
            }
            return ['planet_id' => $planetId, 'event_id' => $eventId,
                    'coords' => $coords, 'expires_at' => $expires, 'alien_level' => $alienLevel, 'defense_strength' => $defenseStrength];
        } finally {
            try {
                $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
                    [':lockName' => $lockName], 'released');
            } catch (\Throwable $lockReleaseError) {
                error_log('[ALIEN] Could not release named creation lock: ' . $lockReleaseError->getMessage());
            }
        }
    }


    /**
     * Resolve unit IDs through the existing game's $resource map.
     * We do not assume that database column names are identical in all forks.
     * @param array<int,int> $equipment
     * @return array<string,int> Column => amount
     */
    private static function resolveEquipmentColumns(array $equipment): array
    {
        $resource = $GLOBALS['resource'] ?? null;
        if (!is_array($resource)) {
            // Admin pages can run without the game page's resource globals.
            // Read only from the already registered vars cache, if present.
            try {
                $vars = Cache::get()->getData('vars');
                if (is_array($vars) && isset($vars['resource']) && is_array($vars['resource'])) {
                    $resource = $vars['resource'];
                }
            } catch (\Throwable $e) {
                // Below we reject missing mappings safely before creating a planet.
            }
        }
        if (!is_array($resource)) {
            throw new RuntimeException('Ship/defense resource map unavailable; no Alien planet was created.');
        }

        $columns = [];
        foreach ($equipment as $unitId => $quantity) {
            $column = $resource[$unitId] ?? null;
            if (!is_string($column) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $column)) {
                throw new RuntimeException('Missing or invalid resource column for unit #' . $unitId . '.');
            }
            if (isset($columns[$column]) || $quantity < 1) {
                throw new RuntimeException('Duplicate resource column or invalid quantity for #' . $unitId . '.');
            }
            $columns[$column] = $quantity;
        }
        return $columns;
    }

    /**
     * One conditional update: no partial equipment assignment, no double-add.
     * A created planet is expected to have zero ships and defenses.
     * @param array<string,int> $equipmentColumns
     */
    private static function equipNewAlienPlanet($db, int $universe, int $npcId,
        int $planetId, array $equipmentColumns, array $profile): void
    {
        if (!$equipmentColumns) {
            throw new RuntimeException('Alien defense is empty.');
        }
        $set = [];
        $where = [];
        $params = [':planetId' => $planetId, ':universe' => $universe, ':npcId' => $npcId];
        $n = 0;
        foreach ($equipmentColumns as $column => $quantity) {
            $param = ':equipment' . $n++;
            $set[] = '`' . $column . '` = ' . $param;
            $where[] = '`' . $column . '` = 0';
            $params[$param] = $quantity;
        }
        foreach (['metal', 'crystal', 'deuterium'] as $field) {
            $set[] = '`' . $field . '` = :' . $field;
            $params[':' . $field] = (int)$profile[$field];
        }
        // Assign the Alien picture together with the initial equipment.
        // This keeps the planet linked to the durable event journal first.
        $set[] = '`image` = :alienImage';
        $params[':alienImage'] = self::ALIEN_PLANET_IMAGE;
        $sql = 'UPDATE %%PLANETS%% SET ' . implode(', ', $set)
             . ' WHERE id = :planetId AND universe = :universe'
             . ' AND id_owner = :npcId AND planet_type = 1'
             . ' AND ' . implode(' AND ', $where);
        $db->update($sql, $params);
        if ((int)$db->rowCount() !== 1) {
            throw new RuntimeException('Alien equipment assignment failed; planned event and planet require inspection.');
        }
    }

    /**
     * Find an unused normal-planet position near a player's HOME planet.
     * A result is a suggestion, not an exclusive reservation.
     *
     * @return array{universe:int,galaxy:int,system:int,planet:int,home_planet_id:int,distance_systems:int}|null
     */
    public static function previewPosition(int $universe, int $homePlanetId, int $systemRadius = 5): ?array
    {
        if ($universe < 1 || $homePlanetId < 1) {
            return null;
        }

        $db = Database::get();
        $home = $db->selectSingle(
            'SELECT p.id, p.galaxy, p.system, p.planet
             FROM %%PLANETS%% p
             INNER JOIN %%USERS%% u ON u.id_planet = p.id AND u.id = p.id_owner
             WHERE p.id = :planetId AND p.universe = :universe
               AND u.universe = :universeUser AND p.planet_type = 1
             LIMIT 1',
            [':planetId' => $homePlanetId, ':universe' => $universe, ':universeUser' => $universe]
        );
        if (!is_array($home)) {
            return null;
        }

        $config = Config::get($universe);
        $maxSystem = (int)$config->max_system;
        $maxPlanet = (int)$config->max_planets;
        $galaxy = (int)$home['galaxy'];
        $homeSystem = (int)$home['system'];
        $radius = min(max(0, $systemRadius), 25);

        $offsets = [0];
        for ($distance = 1; $distance <= $radius; $distance++) {
            $offsets[] = $distance;
            $offsets[] = -$distance;
        }

        foreach ($offsets as $offset) {
            $system = $homeSystem + $offset;
            if ($system < 1 || $system > $maxSystem) {
                continue;
            }

            // Read occupied planets in this system in one query.
            $occupied = $db->select(
                'SELECT planet FROM %%PLANETS%%
                 WHERE universe = :universe AND galaxy = :galaxy
                   AND system = :system AND planet_type = 1',
                [':universe' => $universe, ':galaxy' => $galaxy, ':system' => $system]
            );
            $unavailable = [];
            foreach ($occupied as $row) {
                $unavailable[(int)$row['planet']] = true;
            }

            // Planned/active/retreating events reserve their selected positions.
            $reserved = $db->select(
                "SELECT planet FROM %%ALIEN_EVENTS%%
                 WHERE universe = :universe AND galaxy = :galaxy
                   AND system = :system AND status IN ('planned', 'active', 'retreating')",
                [':universe' => $universe, ':galaxy' => $galaxy, ':system' => $system]
            );
            foreach ($reserved as $row) {
                $unavailable[(int)$row['planet']] = true;
            }

            $positions = range(1, $maxPlanet);
            shuffle($positions);
            foreach ($positions as $position) {
                if (isset($unavailable[$position])) {
                    continue;
                }
                if (!PlayerUtil::checkPosition($universe, $galaxy, $system, $position)) {
                    continue;
                }

                return [
                    'universe' => $universe,
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'planet' => $position,
                    'home_planet_id' => $homePlanetId,
                    'distance_systems' => abs($offset),
                ];
            }
        }

        return null;
    }


    /**
     * Read-only fleet snapshot for a dedicated Alien NPC planet.
     * IMPORTANT: A clear snapshot is NOT permission to delete the planet:
     * new launches must first be blocked on the server and concurrent
     * fleet event processing coordinated with the eventual cleanup.
     *
     * @return array{planet_id:int,universe:int,verified_alien_planet:bool,
     *   linked_event_count:int,fleet_count:int,linked_fleet_event_count:int,
     *   orphan_fleet_event_count:int,snapshot_clear:bool,
     *   sample_fleet_ids:array<int,int>,message:string}
     */
    public static function checkPlanetFleets(int $universe, int $planetId): array
    {
        $result = [
            'planet_id' => $planetId,
            'universe' => $universe,
            'verified_alien_planet' => false,
            'linked_event_count' => 0,
            'fleet_count' => 0,
            'linked_fleet_event_count' => 0,
            'orphan_fleet_event_count' => 0,
            'snapshot_clear' => false,
            'sample_fleet_ids' => [],
            'message' => 'Planet not verified.',
        ];

        if ($universe < 1 || $planetId < 1) {
            $result['message'] = 'Invalid universe or planet ID.';
            return $result;
        }

        $npcId = self::getAlienNpcId($universe);
        if ($npcId === null) {
            $result['message'] = 'Dedicated Alien NPC missing or ambiguous.';
            return $result;
        }

        $db = Database::get();
        $planet = $db->selectSingle(
            'SELECT p.id, p.galaxy, p.system, p.planet
             FROM %%PLANETS%% p
             WHERE p.id = :planetId AND p.universe = :universe
               AND p.planet_type = 1 AND p.id_owner = :npcId
             LIMIT 1',
            [':planetId' => $planetId, ':universe' => $universe, ':npcId' => $npcId]
        );
        if (!is_array($planet)) {
            $result['message'] = 'Planet does not belong to the Alien NPC.';
            return $result;
        }

        $eventCount = $db->selectSingle(
            "SELECT COUNT(*) AS amount FROM %%ALIEN_EVENTS%%
             WHERE universe = :universe AND planet_id = :planetId
               AND status IN ('planned', 'active', 'retreating')
               AND galaxy = :galaxy AND system = :system AND planet = :position",
            [':universe' => $universe, ':planetId' => $planetId,
             ':galaxy' => (int)$planet['galaxy'],
             ':system' => (int)$planet['system'],
             ':position' => (int)$planet['planet']],
            'amount'
        );
        $result['linked_event_count'] = (int)$eventCount;
        if ($result['linked_event_count'] !== 1) {
            $result['message'] = 'No unique unfinished Alien event matches this planet.';
            return $result;
        }
        $result['verified_alien_planet'] = true;

        // Match BOTH planet IDs and coordinates. Left join counts linked
        // events without accidentally hiding fleets that have no event row.
        $fleets = $db->select(
            'SELECT f.fleet_id, e.fleetID AS linked_event_id
             FROM %%FLEETS%% f
             LEFT JOIN %%FLEETS_EVENT%% e ON e.fleetID = f.fleet_id
             WHERE f.fleet_universe = :universe
               AND (
                    f.fleet_start_id = :startId
                 OR f.fleet_end_id = :endId
                 OR (f.fleet_start_galaxy = :sg AND f.fleet_start_system = :ss
                     AND f.fleet_start_planet = :sp AND f.fleet_start_type = 1)
                 OR (f.fleet_end_galaxy = :eg AND f.fleet_end_system = :es
                     AND f.fleet_end_planet = :ep AND f.fleet_end_type = 1)
               )
             ORDER BY f.fleet_id',
            [':universe' => $universe,
             ':startId' => $planetId, ':endId' => $planetId,
             ':sg' => (int)$planet['galaxy'], ':ss' => (int)$planet['system'],
             ':sp' => (int)$planet['planet'],
             ':eg' => (int)$planet['galaxy'], ':es' => (int)$planet['system'],
             ':ep' => (int)$planet['planet']]
        );
        foreach ($fleets as $fleet) {
            $result['fleet_count']++;
            if ($fleet['linked_event_id'] !== null) {
                $result['linked_fleet_event_count']++;
            }
            if (count($result['sample_fleet_ids']) < 10) {
                $result['sample_fleet_ids'][] = (int)$fleet['fleet_id'];
            }
        }

        // Orphan events have no matching fleet, so they cannot be assigned
        // to this planet. Report them as an additional conservative warning.
        $orphans = $db->selectSingle(
            'SELECT COUNT(*) AS amount
             FROM %%FLEETS_EVENT%% e
             LEFT JOIN %%FLEETS%% f ON f.fleet_id = e.fleetID
             WHERE f.fleet_id IS NULL',
            [],
            'amount'
        );
        $result['orphan_fleet_event_count'] = (int)$orphans;
        $result['snapshot_clear'] = $result['fleet_count'] === 0
            && $result['orphan_fleet_event_count'] === 0;
        $result['message'] = $result['snapshot_clear']
            ? 'Snapshot clear; removal is NOT authorized until launches are blocked.'
            : 'Fleet entries or orphan events require investigation.';

        return $result;
    }

    /**
     * Put an Alien event into retreat. No planet/fleet is deleted.
     * New fleet launches are blocked in ShowFleetStep3Page for retreating events.
     * NOTE: Central FleetFunctions::sendFleet callers still need a guard.
     */
    public static function beginRetreat(int $universe, int $eventId): void
    {
        if ($universe < 1 || $eventId < 1) {
            throw new RuntimeException('Invalid Alien event.');
        }
        $db = Database::get();
        $lockName = 'alien-create-u' . $universe;
        $acquired = $db->selectSingle(
            'SELECT GET_LOCK(:lockName, 5) AS acquired',
            [':lockName' => $lockName], 'acquired'
        );
        if ((int)$acquired !== 1) {
            throw new RuntimeException('Alien event is currently busy.');
        }
        try {
            $npcId = self::getAlienNpcId($universe);
            if ($npcId === null) {
                throw new RuntimeException('Alien NPC not uniquely identified.');
            }
            $event = $db->selectSingle(
                "SELECT e.id, e.planet_id, e.galaxy, e.system, e.planet
                 FROM %%ALIEN_EVENTS%% e
                 JOIN %%PLANETS%% p ON p.id = e.planet_id
                 WHERE e.id = :event AND e.universe = :universe
                   AND e.status = 'active' AND p.universe = :planetUniverse
                   AND p.id_owner = :npcId AND p.planet_type = 1
                   AND p.galaxy = e.galaxy AND p.system = e.system AND p.planet = e.planet
                 LIMIT 1",
                [':event' => $eventId, ':universe' => $universe,
                 ':planetUniverse' => $universe, ':npcId' => $npcId]
            );
            if (!is_array($event) || (int)$event['planet_id'] < 1) {
                throw new RuntimeException('No matching active Alien planet/event exists.');
            }
            $db->update(
                "UPDATE %%ALIEN_EVENTS%% SET status = 'retreating'
                 WHERE id = :event AND universe = :universe AND planet_id = :planetId
                   AND status = 'active'",
                [':event' => $eventId, ':universe' => $universe,
                 ':planetId' => (int)$event['planet_id']]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Event retreat change did not affect exactly one record.');
            }
            // Phase 3D: queued simulations are invalid once retreat has begun.
            // Same alien-create lock prevents simultaneous new queue entries.
            $db->update(
                "UPDATE uni1_alien_counterattacks SET status = 'cancelled'
                 WHERE universe = :universe AND event_id = :event AND status = 'queued'",
                [':universe' => $universe, ':event' => $eventId]
            );
        } finally {
            try {
                $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
                    [':lockName' => $lockName], 'released');
            } catch (\Throwable $error) {
                error_log('[ALIEN RETREAT] Could not release lock: ' . $error->getMessage());
            }
        }
    }


    /**
     * Remove only an isolated retreating Alien planet. Never delete the NPC.
     * PLANETS is MyISAM: deliberately DELETE first and mark the durable
     * InnoDB journal finished afterwards. A failed journal update can be
     * completed by retrying this operation after inspecting coordinates.
     */
    public static function removeRetreatingPlanet(int $universe, int $eventId): array
    {
        if ($universe < 1 || $eventId < 1) {
            throw new RuntimeException('Ungueltiges Alien-Ereignis.');
        }

        $db = Database::get();
        // Creation also uses this lock. Acquire creation before fleet lock.
        $createLock = 'alien-create-u' . $universe;
        $fleetLock  = 'alien-fleet-u' . $universe;
        $hasCreateLock = false;
        $hasFleetLock  = false;

        try {
            $acquired = $db->selectSingle('SELECT GET_LOCK(:lockName, 5) AS acquired',
                [':lockName' => $createLock], 'acquired');
            if ((int)$acquired !== 1) {
                throw new RuntimeException('Alien-Verwaltung ist beschaeftigt.');
            }
            $hasCreateLock = true;

            $acquired = $db->selectSingle('SELECT GET_LOCK(:lockName, 5) AS acquired',
                [':lockName' => $fleetLock], 'acquired');
            if ((int)$acquired !== 1) {
                throw new RuntimeException('Flottenverwaltung ist beschaeftigt.');
            }
            $hasFleetLock = true;

            $npcId = self::getAlienNpcId($universe);
            if ($npcId === null) {
                throw new RuntimeException('Alien-NPC nicht eindeutig vorhanden.');
            }

            $event = $db->selectSingle(
                "SELECT id, planet_id, galaxy, system, planet, status
                 FROM %%ALIEN_EVENTS%%
                 WHERE id = :eventId AND universe = :universe AND status = 'retreating'
                 LIMIT 1",
                [':eventId' => $eventId, ':universe' => $universe]
            );
            if (!is_array($event) || (int)$event['planet_id'] < 1) {
                throw new RuntimeException('Ereignis ist nicht im Rueckzug oder hat keinen Planeten.');
            }
            $planetId = (int)$event['planet_id'];
            $coords = (int)$event['galaxy'] . ':' . (int)$event['system'] . ':' . (int)$event['planet'];

            // The event must be unique for that planet, regardless of status.
            $eventCount = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%ALIEN_EVENTS%% WHERE universe = :universe AND planet_id = :planetId',
                [':universe' => $universe, ':planetId' => $planetId], 'amount'
            );
            if ((int)$eventCount !== 1) {
                throw new RuntimeException('Mehrere Alien-Ereignisse zum Planeten gefunden.');
            }

            $planet = $db->selectSingle(
                'SELECT id, id_owner, planet_type, universe, galaxy, system, planet, id_luna
                 FROM %%PLANETS%% WHERE id = :planetId LIMIT 1',
                [':planetId' => $planetId]
            );

            $coordsParams = [':universe' => $universe,
                ':galaxy' => (int)$event['galaxy'],
                ':system' => (int)$event['system'],
                ':position' => (int)$event['planet']];

            if (!is_array($planet)) {
                // Crash recovery: the MyISAM delete may have succeeded while
                // the InnoDB event journal update failed. Do not delete anything.
                $other = $db->selectSingle(
                    'SELECT COUNT(*) AS amount FROM %%PLANETS%%
                     WHERE universe = :universe AND galaxy = :galaxy AND system = :system AND planet = :position',
                    $coordsParams, 'amount'
                );
                if ((int)$other !== 0) {
                    throw new RuntimeException('Planet fehlt, aber Position ist belegt. Manuelle Pruefung notwendig.');
                }
            } else {
                if ((int)$planet['universe'] !== $universe
                    || (int)$planet['id_owner'] !== $npcId
                    || (int)$planet['planet_type'] !== 1
                    || (int)$planet['galaxy'] !== (int)$event['galaxy']
                    || (int)$planet['system'] !== (int)$event['system']
                    || (int)$planet['planet'] !== (int)$event['planet']) {
                    throw new RuntimeException('Planet stimmt nicht eindeutig mit Alien-NPC und Ereignis ueberein.');
                }
                // Never remove a moon or a potentially referenced planet in this version.
                if ((int)$planet['id_luna'] !== 0) {
                    throw new RuntimeException('Alien-Planet hat einen Mond. Loeschung aus Sicherheitsgruenden gesperrt.');
                }
                $moons = $db->selectSingle(
                    'SELECT COUNT(*) AS amount FROM %%PLANETS%%
                     WHERE universe = :universe AND galaxy = :galaxy AND system = :system
                       AND planet = :position AND planet_type = 3',
                    $coordsParams, 'amount'
                );
                if ((int)$moons !== 0) {
                    throw new RuntimeException('Mond an Alien-Koordinaten vorhanden. Loeschung gesperrt.');
                }
            }

            // Reject deletion if *any* account points at this planet as home.
            $homeReferences = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%USERS%% WHERE id_planet = :planetId',
                [':planetId' => $planetId], 'amount'
            );
            if ((int)$homeReferences !== 0) {
                throw new RuntimeException('Planet wird als Hauptplanet referenziert. Loeschung gesperrt.');
            }

            // Phase 3D: never remove an Alien source with an unfinished
            // counterattack. A queued attack must be cancelled by retreat first.
            $pending = $db->selectSingle(
                "SELECT COUNT(*) AS amount FROM uni1_alien_counterattacks
                 WHERE universe = :universe AND event_id = :event
                   AND status NOT IN ('cancelled', 'finished', 'reviewed', 'returned')",
                [':universe' => $universe, ':event' => $eventId], 'amount'
            );
            if ((int)$pending !== 0) {
                throw new RuntimeException('Alien-Gegenangriff noch offen. Loeschung gesperrt.');
            }

            // Even crash-recovery must check fleets by ID and coordinates.
            $flightCount = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%FLEETS%% f
                 WHERE f.fleet_universe = :universe AND (
                       f.fleet_start_id = :startId OR f.fleet_end_id = :endId
                    OR (f.fleet_start_galaxy = :sg AND f.fleet_start_system = :ss
                        AND f.fleet_start_planet = :sp AND f.fleet_start_type = 1)
                    OR (f.fleet_end_galaxy = :eg AND f.fleet_end_system = :es
                        AND f.fleet_end_planet = :ep AND f.fleet_end_type = 1))',
                [':universe' => $universe, ':startId' => $planetId, ':endId' => $planetId,
                 ':sg' => (int)$event['galaxy'], ':ss' => (int)$event['system'],
                 ':sp' => (int)$event['planet'], ':eg' => (int)$event['galaxy'],
                 ':es' => (int)$event['system'], ':ep' => (int)$event['planet']],
                'amount'
            );
            if ((int)$flightCount !== 0) {
                throw new RuntimeException('Es gibt noch Flotten zu oder von diesem Alien-Planeten.');
            }

            // Conservatively abort on any orphaned fleet-event record.
            $orphans = $db->selectSingle(
                'SELECT COUNT(*) AS amount FROM %%FLEETS_EVENT%% e
                 LEFT JOIN %%FLEETS%% f ON f.fleet_id = e.fleetID
                 WHERE f.fleet_id IS NULL', [], 'amount'
            );
            if ((int)$orphans !== 0) {
                throw new RuntimeException('Verwaiste Flottenereignisse vorhanden. Erst untersuchen.');
            }

            if (is_array($planet)) {
                // Narrow deletion: ONE explicit Alien NPC planet, no account or event.
                $db->delete(
                    'DELETE FROM %%PLANETS%% WHERE id = :planetId AND universe = :universe
                     AND id_owner = :npcId AND planet_type = 1
                     AND galaxy = :galaxy AND system = :system AND planet = :position',
                    [':planetId' => $planetId, ':npcId' => $npcId] + $coordsParams
                );
                if ((int)$db->rowCount() !== 1) {
                    throw new RuntimeException('Planet wurde nicht eindeutig geloescht. Ereignis bleibt im Rueckzug.');
                }
            }

            // MyISAM delete is already permanent. On an error here, the event
            // stays retreating and the admin may safely retry journal recovery.
            $db->update(
                "UPDATE %%ALIEN_EVENTS%% SET status = 'finished', finished_at = :finished
                 WHERE id = :eventId AND universe = :universe AND planet_id = :planetId
                   AND status = 'retreating'",
                [':finished' => time(), ':eventId' => $eventId,
                 ':universe' => $universe, ':planetId' => $planetId]
            );
            if ((int)$db->rowCount() !== 1) {
                throw new RuntimeException('Planet entfernt, Ereignisabschluss fehlgeschlagen. Bitte erneut pruefen.');
            }

            return ['event_id' => $eventId, 'planet_id' => $planetId,
                'coords' => $coords, 'recovered' => !is_array($planet)];
        } finally {
            if ($hasFleetLock) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
                        [':lockName' => $fleetLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN DELETE] Fleet lock release failed: ' . $e->getMessage());
                }
            }
            if ($hasCreateLock) {
                try {
                    $db->selectSingle('SELECT RELEASE_LOCK(:lockName) AS released',
                        [':lockName' => $createLock], 'released');
                } catch (\Throwable $e) {
                    error_log('[ALIEN DELETE] Creation lock release failed: ' . $e->getMessage());
                }
            }
        }
    }
}