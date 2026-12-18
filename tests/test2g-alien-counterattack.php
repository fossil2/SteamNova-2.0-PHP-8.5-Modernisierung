<?php
declare(strict_types=1);

// Isolated integration test of real reaction, simulation, preflight and queue
// classes. Run from game/ via PHP CLI. No real DB, fleet or account writes.
define('ROOT_PATH', getcwd() . '/');
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

final class Language extends ArrayObject
{
    public function __construct(private string $lang) { parent::__construct([]); }
    public function includeData(array $files): void
    {
        $LNG = [];
        foreach ($files as $file) {
            require ROOT_PATH . 'language/' . $this->lang . '/' . $file . '.php';
        }
        foreach ($LNG as $key => $value) {
            $this[$key] = $value;
        }
    }
    public function offsetGet(mixed $key): mixed
    {
        return $this->offsetExists($key) ? parent::offsetGet($key) : $key;
    }
}

final class PlayerUtil
{
    public static array $messages = [];
    public static function sendMessage(...$arguments): void { self::$messages[] = $arguments; }
}

final class Database
{
    public static self $instance;
    public array $reactions = [];
    public array $queue = [];
    public array $locks = [];
    public bool $enabled = true;
    public bool $settingsExist = true;
    public bool $validTarget = true;
    public bool $activeSource = true;
    public bool $queueFailure = false;
    public bool $queueLockAvailable = true;
    public bool $cooldown = false;
    public string $outcome = 'counterattack';
    public string $lang = 'en';
    private int $affected = 0;

    public static function get(): self { return self::$instance; }
    public function rowCount(): int { return $this->affected; }
    public function lastInsertId(): int { return count($this->queue); }

    public function selectSingle(string $sql, array $params = [], string|false $field = false): mixed
    {
        if (str_contains($sql, 'GET_LOCK(')) {
            if (!$this->queueLockAvailable && $params[':name'] === 'alien-create-u1') {
                return $field ? 0 : ['acquired' => 0];
            }
            $this->locks[$params[':name']] = true;
            return $field ? 1 : ['acquired' => 1];
        }
        if (str_contains($sql, 'RELEASE_LOCK(')) {
            unset($this->locks[$params[':name']]);
            return $field ? 1 : ['released' => 1];
        }
        if (str_contains($sql, 'SELECT e.id, e.alien_type')) {
            return ['id' => 11, 'alien_type' => 1, 'galaxy' => 1, 'system' => 2, 'planet' => 3];
        }
        if (str_contains($sql, 'SELECT `reaction_config` AS config_json')) {
            $weights = [];
            $rewards = [];
            for ($i = 1; $i <= 5; $i++) {
                $weights[$i] = array_fill_keys(['counterattack', 'sabotage', 'bonus', 'resources', 'none'], 0);
                $weights[$i][$this->outcome] = 100;
                $rewards[$i] = array_fill_keys(['metal_min', 'metal_max', 'crystal_min', 'crystal_max', 'deuterium_min', 'deuterium_max'], 0);
            }
            return ['config_json' => json_encode(['cooldown_minutes' => 2, 'weights' => $weights, 'rewards' => $rewards], JSON_THROW_ON_ERROR)];
        }
        if (str_contains($sql, 'SELECT id, lang, is_bot, is_alien_npc')) {
            return ['id' => 2, 'lang' => $this->lang, 'is_bot' => 0, 'is_alien_npc' => 0];
        }
        if (str_contains($sql, 'SELECT id FROM uni1_alien_reaction_test')) {
            return $this->cooldown && $this->reactions ? ['id' => 1] : false;
        }
        if (str_contains($sql, 'SELECT alien_attacks_enabled')) {
            return $this->settingsExist ? ['alien_attacks_enabled' => (int)$this->enabled] : false;
        }
        if (str_contains($sql, 'SELECT p.*, u.is_bot')) {
            if (!$this->validTarget || $params[':planet'] !== 7 || $params[':owner'] !== 2) {
                return false;
            }
            return ['id' => 7, 'galaxy' => 1, 'system' => 2, 'planet' => 4,
                'is_bot' => 0, 'is_alien_npc' => 0, 'urlaubs_modus' => 0, 'light_hunter' => 3];
        }
        if (str_contains($sql, 'SELECT e.id AS event_id')) {
            return ['event_id' => 11, 'event_status' => $this->activeSource ? 'active' : 'retreating',
                'planet_id' => 99, 'event_galaxy' => 1, 'event_system' => 2, 'event_planet' => 3,
                'id_owner' => 100, 'galaxy' => 1, 'system' => 2, 'planet' => 3, 'planet_type' => 1,
                'destruyed' => 0, 'is_alien_npc' => 1, 'is_bot' => 0, 'authlevel' => 0];
        }
        if (str_contains($sql, 'SELECT p.id, u.is_bot')) {
            return ['id' => 7, 'is_bot' => 0, 'is_alien_npc' => 0, 'urlaubs_modus' => 0];
        }
        if (str_contains($sql, 'SELECT COUNT(*) AS amount FROM %%FLEETS%%')) {
            return ['amount' => 0];
        }
        if (str_contains($sql, 'SELECT e.planet_id, e.alien_type')) {
            return ['planet_id' => 99, 'alien_type' => 1];
        }
        if (str_contains($sql, 'SELECT p.id FROM %%PLANETS%%')) {
            return ['id' => 7];
        }
        throw new LogicException('Unexpected select: ' . $sql);
    }

    public function insert(string $sql, array $params): bool
    {
        $this->affected = 0;
        if (str_contains($sql, 'INSERT IGNORE INTO uni1_alien_reaction_test')) {
            $key = $params[':universe'] . ':' . $params[':report'] . ':' . $params[':attacker'];
            if (!isset($this->reactions[$key])) {
                $this->reactions[$key] = $params;
                $this->affected = 1;
            }
            return true;
        }
        if (str_contains($sql, 'INSERT IGNORE INTO uni1_alien_counterattacks')) {
            if ($this->queueFailure) {
                throw new RuntimeException('Simulated queue failure');
            }
            $key = $params[':universe'] . ':' . $params[':report'] . ':' . $params[':attacker'];
            if (!isset($this->queue[$key])) {
                $this->queue[$key] = $params;
                $this->affected = 1;
            }
            return true;
        }
        throw new LogicException('Unexpected insert: ' . $sql);
    }
}

function ok(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}
function resetFixture(): Database
{
    PlayerUtil::$messages = [];
    return Database::$instance = new Database();
}
function attack(string $report, int $startPlanet = 7): void
{
    AlienReactionTest::afterBattle(
        ['fleet_universe' => 1, 'fleet_end_id' => 99],
        [2 => 'Testplayer'], $report, 'a',
        [3 => ['fleetDetail' => ['fleet_owner' => 2, 'fleet_start_id' => $startPlanet]]]
    );
}
function lastMessage(): string
{
    return (string)(PlayerUtil::$messages[array_key_last(PlayerUtil::$messages)][5] ?? '');
}

require ROOT_PATH . 'includes/classes/alien/AlienReactionTest.php';

$db = resetFixture();
attack('report-a');
ok(count($db->reactions) === 1 && count($db->queue) === 1, '100 percent counterattack creates one queue entry');
$entry = array_values($db->queue)[0];
ok($entry[':universe'] === 1 && $entry[':event'] === 11
    && $entry[':attacker'] === 2 && $entry[':target'] === 7 && $entry[':alienPlanet'] === 99,
    'Correct universe, event and original attacker start planet');
ok($entry[':status'] === 'queued' && $entry[':scheduled'] > $entry[':created'],
    'Counterattack scheduled for cron, never started in reaction handler');
$labels = ['scout' => 'Recon strike', 'retaliation' => 'Retaliation', 'heavy' => 'Heavy strike',
    'breach' => 'Targeted breach', 'surprise' => 'Surprise attack'];
ok(isset($labels[$entry[':attackType']]) && str_contains(lastMessage(), $labels[$entry[':attackType']]),
    'Announced attack type stored in queue');
ok(!$db->locks, 'Player and Alien administration locks released');

attack('report-a');
ok(count($db->queue) === 1 && count(PlayerUtil::$messages) === 1, 'Replay cannot create duplicate queue or message');
$db->cooldown = true;
attack('report-b');
ok(count($db->queue) === 1, 'Player reaction cooldown respected');

$db = resetFixture();
$db->enabled = false;
attack('disabled');
ok(!$db->queue && str_contains(lastMessage(), 'disabled'), 'Normal counterattack switch prevents queue');

$db = resetFixture();
$db->settingsExist = false;
attack('missing-settings');
ok(!$db->queue, 'Missing settings fail closed');

$db = resetFixture();
$db->validTarget = false;
attack('invalid-target');
ok(!$db->queue && str_contains(lastMessage(), 'No counterattack could be scheduled'), 'Invalid target rejected without false success');

$db = resetFixture();
$db->activeSource = false;
attack('invalid-source');
ok(!$db->queue, 'Inactive Alien event rejected during preflight');

$db = resetFixture();
$db->queueFailure = true;
attack('write-failure');
ok(!$db->queue && !$db->locks && str_contains(lastMessage(), 'No counterattack could be scheduled'),
    'Queue failure releases locks and does not report success');

$db = resetFixture();
$db->queueLockAvailable = false;
attack('lock-failure');
ok(!$db->queue && !$db->locks, 'Unavailable administration lock prevents scheduling');

$db = resetFixture();
$db->outcome = 'none';
attack('no-reaction');
ok(!$db->queue && count(PlayerUtil::$messages) === 1, 'Other reactions do not enter counterattack queue');

$db = resetFixture();
$db->lang = 'de';
attack('german');
ok(count($db->queue) === 1 && str_contains(lastMessage(), 'Gegenangriff eingeplant'), 'German notification works');

echo "TEST 2G ALIEN COUNTERATTACK PASSED\n";
