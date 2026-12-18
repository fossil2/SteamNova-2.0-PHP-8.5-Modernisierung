<?php
declare(strict_types=1);

// Pre/post check for migration 20. Persistent game data is read-only.
// The preflight also executes the actual temporary-table guard without the DROP.
if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
require 'includes/classes/Database.class.php';
require 'includes/classes/alien/AlienConfigStore.php';

function ok(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}
$db = Database::get();
$pdo = $db->getHandle();
ok($pdo->query('SELECT DATABASE()')->fetchColumn() === 'steamnova_test2c', 'Local test database selected');
$version = (int)$db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion');
ok($version === 19 || $version >= 20, 'Database version 19 or later');

$tables = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES
     WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,11)='uni1_alien_'
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_COLUMN);
$expected = ['attack_launches','counterattacks','energy_sabotages','events',
    'production_bonuses','reaction_test','reward_payouts','settings'];
foreach ($expected as $name) {
    ok(in_array('uni1_alien_' . $name, $tables, true), 'Preserved table: ' . $name);
}
foreach (['reaction','bonus','energy_sabotage'] as $section) {
    $old = 'uni1_alien_' . $section . '_settings';
    if ($version === 19) {
        ok(in_array($old, $tables, true), 'Legacy snapshot available: ' . $section);
        $column = $section . '_config';
        $missing = $db->selectSingle(
            "SELECT COUNT(*) AS n FROM `$old` src
             LEFT JOIN %%ALIEN_SETTINGS%% s ON s.universe=src.universe
             WHERE s.universe IS NULL
                OR s.`$column` IS NULL OR JSON_VALID(s.`$column`)<>1
                OR s.`{$column}_created_at` IS NULL OR s.`{$column}_updated_at` IS NULL",
            [], 'n'
        );
        ok((int)$missing === 0, 'Every legacy ' . $section . ' row has central configuration and timestamps');
    } else {
        ok(!in_array($old, $tables, true), 'Legacy snapshot removed: ' . $section);
    }
}

if ($version === 19) {
    // Exercise the precise SQL guard used by the installer, on the real test DB.
    // The marker separates the temporary guard from all persistent DDL.
    $sql = file_get_contents('install/migrations/migration_20.sql');
    $marker = '-- Guard passed.';
    ok(is_string($sql) && substr_count($sql, $marker) === 1, 'Migration guard boundary found');
    $guard = strstr($sql, $marker, true);
    ok(is_string($guard) && !str_contains($guard, 'DROP TABLE')
        && !str_contains($guard, 'UPDATE `%PREFIX%config`'), 'Guard contains no persistent cleanup');
    $stmt = $pdo->query(str_replace('%PREFIX%', 'uni1_', $guard));
    if ($stmt === false) {
        throw new RuntimeException('Migration guard execution failed.');
    }
    while ($stmt->nextRowset()) {}
    $stmt->closeCursor();
    ok(true, 'Actual migration guard passed without deleting tables');
}

$central = $db->select('SELECT * FROM %%ALIEN_SETTINGS%% ORDER BY universe');
foreach ($central as $row) {
    foreach (['reaction','bonus','energy_sabotage'] as $section) {
        $raw = $row[$section . '_config'];
        ok(AlienConfigStore::read($db, (int)$row['universe'], $section) === $raw,
            'Central ' . $section . ' readable for universe ' . $row['universe']);
        if ($raw !== null) {
            ok(is_array(json_decode($raw, true, 512, JSON_THROW_ON_ERROR))
                && $row[$section . '_config_created_at'] !== null
                && $row[$section . '_config_updated_at'] !== null,
                'Central section has JSON and timestamps');
        }
    }
}
if ($version === 20) {
    ok(count($tables) === 8, 'Exactly eight Alien tables remain');
}
if ($version >= 20) {
    ok((int)$db->selectSingle('SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION<>:v',
        [':v' => trim(file_get_contents('install/VERSION'))], 'n') === 0, 'Game version updated');
}
// Compare this digest before and after the migration, without dumping contents.
// The migration never writes the central table.
echo 'ALIEN SETTINGS SHA256: ' . hash('sha256', json_encode($central, JSON_THROW_ON_ERROR)) . PHP_EOL;
echo $version === 19 ? "TEST 3B ALIEN CLEANUP PREFLIGHT PASSED\n" : "TEST 3B ALIEN CLEANUP DATABASE PASSED\n";
