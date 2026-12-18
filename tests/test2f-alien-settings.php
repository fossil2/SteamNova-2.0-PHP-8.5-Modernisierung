<?php
declare(strict_types=1);

// Isolated controller regression test. Run from game/ via PHP CLI.
// No real database, NPCs, fleets or settings are modified.
define('ROOT_PATH', getcwd() . '/');
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

abstract class AbstractAdminPage
{
    public string $message = '';
    protected function __construct() {}
    protected function printMessage($message, $buttons = []): void
    {
        $this->message = $message;
    }
}

final class Database
{
    private static ?self $instance = null;
    public array $writes = [];
    public bool $success = true;

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    public function insert(string $sql, array $params): bool
    {
        $this->writes[] = [$sql, $params];
        return $this->success;
    }
}

final class Universe
{
    public static function getEmulated(): int { return 1; }
}

final class Session
{
    public static function load(): self { return new self(); }
}

function allowedTo(string $page): bool
{
    return $page === 'ShowAlienPlanetsPage' && $GLOBALS['allowAlienSettings'];
}

final class TestLanguage extends ArrayObject
{
    public function getLanguage(): string { return 'en'; }
}

function ok(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}

require ROOT_PATH . 'includes/pages/adm/ShowAlienPlanetsPage.class.php';

$LNG = new TestLanguage(['settings_successful' => 'Saved', 'uvs_back' => 'Back']);
$allowAlienSettings = true;
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'POST';

$page = new ShowAlienPlanetsPage();
$db = Database::get();
$save = CsrfService::issue('alien-settings-save');
$reset = CsrfService::issue('alien-settings-reset');
$input = [
    'event_duration_days' => '7',
    'max_player_attacks' => '4',
    'sabotage_enabled' => '1',
    'sabotage_duration_hours' => '12',
    'sabotage_production_loss' => '25',
];

$_POST = $input;
$page->send();
ok($db->writes === [], 'Missing CSRF rejected');

$_POST = $input + ['csrfToken' => $reset];
$page->send();
ok($db->writes === [], 'Reset token cannot save settings');

$_POST = ['csrfToken' => $save];
$page->resetDefaults();
ok($db->writes === [], 'Save token cannot reset settings');

$_POST = $input + ['csrfToken' => $save];
$allowAlienSettings = false;
$page->send();
ok($db->writes === [], 'Missing admin permission rejected');
$allowAlienSettings = true;

$_POST = $input + ['csrfToken' => $save, 'alien_attacks_enabled' => ['1']];
$page->send();
ok($db->writes === [], 'Invalid checkbox array rejected');

$_POST = $input + ['csrfToken' => $save];
$page->send();
ok(count($db->writes) === 1 && $page->message === 'Saved', 'Normal form saves without missing-key warnings');
[$sql, $params] = $db->writes[0];
$update = explode('ON DUPLICATE KEY UPDATE', $sql, 2)[1];
ok($params[':universe'] === 1, 'Settings scoped to selected universe');
ok($params[':players_per_planet'] === 5 && $params[':sabotage_top_rank'] === 10,
    'Legacy defaults supplied on insert');
ok(!str_contains($update, 'players_per_planet') && !str_contains($update, 'sabotage_top_rank'),
    'Existing hidden legacy columns preserved on normal save');
ok($params[':alien_attacks_enabled'] === 0 && $params[':sabotage_enabled'] === 1,
    'Checked and unchecked flags saved correctly');
ok($params[':event_duration_days'] === 7 && $params[':max_player_attacks'] === 4
    && $params[':sabotage_duration_hours'] === 12 && $params[':sabotage_production_loss'] === 25,
    'Visible numeric fields saved correctly');
ok(!str_contains($update, 'real_counterattacks_enabled'), 'Real fleet launch switch untouched');

$_POST = ['csrfToken' => $reset];
$page->resetDefaults();
ok(count($db->writes) === 2, 'Scoped reset accepted');
[$sql, $params] = $db->writes[1];
$update = explode('ON DUPLICATE KEY UPDATE', $sql, 2)[1];
ok(str_contains($update, 'players_per_planet = VALUES(players_per_planet)')
    && str_contains($update, 'sabotage_top_rank = VALUES(sabotage_top_rank)')
    && $params[':players_per_planet'] === 5 && $params[':sabotage_top_rank'] === 10,
    'Explicit reset restores hidden defaults too');
ok($params[':event_duration_days'] === 5 && $params[':max_player_attacks'] === 3
    && $params[':sabotage_duration_hours'] === 24 && $params[':sabotage_production_loss'] === 30,
    'Visible defaults restored');

$_POST = $input + ['csrfToken' => $save];
unset($_POST['max_player_attacks']);
$page->send();
ok(count($db->writes) === 2, 'Incomplete form rejected');

$_POST = $input + ['csrfToken' => $save];
$db->success = false;
$failed = false;
try {
    $page->send();
} catch (RuntimeException $e) {
    $failed = $e->getMessage() === 'Alien settings save failed.';
}
ok($failed, 'Failed database write does not report success');

echo "TEST 2F ALIEN SETTINGS PASSED\n";
