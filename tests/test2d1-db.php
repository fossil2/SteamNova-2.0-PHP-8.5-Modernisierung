<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') { exit(1); }
error_reporting(E_ALL);
require 'includes/classes/Database.class.php';
$db = Database::get();
$pdo = $db->getHandle();
function ok(bool $pass, string $label): void {
    if (!$pass) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'OK: ' . $label . "\n";
}
ok($pdo->query('SELECT DATABASE()')->fetchColumn() === 'steamnova_test2c', 'Local Test 2C database selected');
ok((int) $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 15, 'Database version >= 15');
ok((int) $db->selectSingle("SELECT COUNT(*) AS n FROM %%CRONJOBS%% WHERE class='TrackingCronjob'", [], 'n') === 0, 'Tracking cronjob absent');
$jobs = $db->select('SELECT cronjobID, name, class FROM %%CRONJOBS%% ORDER BY cronjobID');
$classes = array_column($jobs, 'class');
foreach (['ReferralCronjob','StatisticCronjob','DailyCronjob','CleanerCronjob','InactiveMailCronjob','DumpCronjob','AsteroidsCronjob','cron_fleet_engine','cron_bot_economy','cron_bot_actions','cron_ai_alien'] as $class) {
    ok(in_array($class, $classes, true), 'Preserved cronjob: ' . $class);
}
ok(!is_file('includes/classes/cronjob/TrackingCronjob.class.php'), 'Tracking PHP file absent');
ok(!is_file('includes/pages/adm/ShowVertifyPage.class.php'), 'Old upstream comparison absent');
ok(is_file('includes/pages/login/ShowVerifyPage.class.php'), 'New account activation retained');
ok((int)$db->selectSingle("SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION <> :version", [':version' => trim(file_get_contents('install/VERSION'))], 'n') === 0, 'Game version updated');
echo "TEST 2D1 DATABASE PASSED\n";
