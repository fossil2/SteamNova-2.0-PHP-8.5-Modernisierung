<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
require 'includes/classes/Database.class.php';
require 'includes/classes/alien/AlienConfigStore.php';
require 'includes/classes/alien/AlienReactionTest.php';
require 'includes/classes/alien/AlienProductionBonus.php';
require 'includes/classes/alien/AlienEnergySabotage.php';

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
ok($version >= 19, 'Database version >= 19');
ok((int)$db->selectSingle('SELECT COUNT(*) AS n FROM %%CONFIG%% WHERE VERSION<>:v',
    [':v' => trim(file_get_contents('install/VERSION'))], 'n') === 0, 'Game version updated');

$sections = ['reaction', 'bonus', 'energy_sabotage'];
// Run immediately after migration 19, BEFORE changing admin settings.
// The legacy tables are a migration snapshot, not live write targets.
if ($version === 19) {
    foreach ($sections as $section) {
        $column = $section . '_config';
        $legacy = 'uni1_alien_' . $section . '_settings';
        $rows = $db->select("SELECT universe, config_json, created_at, updated_at FROM `$legacy`");
        foreach ($rows as $old) {
            $new = $db->selectSingle(
                "SELECT `$column` AS config_json, `{$column}_created_at` AS created_at,
                    `{$column}_updated_at` AS updated_at FROM %%ALIEN_SETTINGS%% WHERE universe=:universe",
                [':universe' => (int)$old['universe']]
            );
            ok(is_array($new) && $new['config_json'] === $old['config_json']
                && (string)$new['created_at'] === (string)$old['created_at']
                && (string)$new['updated_at'] === (string)$old['updated_at'],
                "Migrated $section data and timestamps, universe " . $old['universe']);
        }
        ok(true, "Legacy $section snapshot readable; " . count($rows) . ' rows checked');
    }
}

// Use unused synthetic universes. All writes are InnoDB and rolled back.
$uni = 2000000000;
$other = 2000000001;
foreach ([$uni, $other] as $u) {
    ok(!$db->selectSingle('SELECT universe FROM %%ALIEN_SETTINGS%% WHERE universe=:u', [':u'=>$u]),
        'Synthetic test universe unused');
}
$weights = $rewards = $bonus = $sabotage = [];
for ($i=1; $i<=5; $i++) {
    $weights[$i] = ['counterattack'=>100,'sabotage'=>0,'bonus'=>0,'resources'=>0,'none'=>0];
    $rewards[$i] = array_fill_keys(['metal_min','metal_max','crystal_min','crystal_max','deuterium_min','deuterium_max'], 0);
    $bonus[$i] = ['percent'=>42,'hours'=>3];
    $sabotage[$i] = ['percent'=>33,'hours'=>2];
}
$reactionJson = json_encode(['cooldown_minutes'=>7,'weights'=>$weights,'rewards'=>$rewards], JSON_THROW_ON_ERROR);
$bonusJson = json_encode($bonus, JSON_THROW_ON_ERROR);
$sabotageJson = json_encode($sabotage, JSON_THROW_ON_ERROR);
$rollback = new RuntimeException('Intentional fixture rollback');
try {
    $db->transaction(function ($db) use ($uni,$other,$reactionJson,$bonusJson,$sabotageJson,$rollback): void {
        ok(AlienConfigStore::read($db,$uni,'reaction') === null, 'Absent configuration remains absent');
        AlienConfigStore::save($db,$uni,'reaction',$reactionJson);
        ok(AlienConfigStore::read($db,$uni,'reaction') === $reactionJson, 'First section creates central row');
        ok(AlienConfigStore::read($db,$uni,'bonus') === null, 'Unconfigured section stays NULL');

        $db->update('UPDATE %%ALIEN_SETTINGS%% SET alien_attacks_enabled=0,
            real_counterattacks_enabled=1, reaction_config_created_at=1 WHERE universe=:u', [':u'=>$uni]);
        AlienConfigStore::save($db,$uni,'bonus',$bonusJson);
        AlienConfigStore::save($db,$uni,'energy_sabotage',$sabotageJson);
        AlienConfigStore::save($db,$other,'bonus',$sabotageJson);
        ok(AlienConfigStore::read($db,$uni,'reaction') === $reactionJson
            && AlienConfigStore::read($db,$uni,'bonus') === $bonusJson
            && AlienConfigStore::read($db,$uni,'energy_sabotage') === $sabotageJson
            && AlienConfigStore::read($db,$other,'bonus') === $sabotageJson,
            'Sections and universes isolated');

        $row = $db->selectSingle('SELECT alien_attacks_enabled,real_counterattacks_enabled,
            reaction_config_created_at FROM %%ALIEN_SETTINGS%% WHERE universe=:u', [':u'=>$uni]);
        ok((int)$row['alien_attacks_enabled'] === 0 && (int)$row['real_counterattacks_enabled'] === 1,
            'Existing general and real launch switches preserved');

        $changed = json_decode($reactionJson,true,512,JSON_THROW_ON_ERROR);
        $changed['cooldown_minutes'] = 8;
        AlienConfigStore::save($db,$uni,'reaction',json_encode($changed,JSON_THROW_ON_ERROR));
        ok((int)$db->selectSingle('SELECT reaction_config_created_at FROM %%ALIEN_SETTINGS%% WHERE universe=:u',
            [':u'=>$uni], 'reaction_config_created_at') === 1, 'Section creation time preserved on update');
        ok(AlienConfigStore::read($db,$uni,'bonus') === $bonusJson
            && AlienConfigStore::read($db,$uni,'energy_sabotage') === $sabotageJson,
            'Reaction save does not overwrite effects configuration');

        $method = new ReflectionMethod(AlienReactionTest::class, 'loadSettings');
        $settings = $method->invoke(null,$db,$uni);
        ok($settings['source'] === 'admin' && $settings['cooldown_minutes'] === 8
            && $settings['weights'][1]['counterattack'] === 100,
            'Reaction engine reads centralized configuration');
        $b = AlienProductionBonus::chooseVariant($db,$uni);
        $s = AlienEnergySabotage::chooseVariant($db,$uni);
        ok($b['percent'] === 42 && $b['hours'] === 3, 'Production bonus reads centralized configuration');
        ok($s['percent'] === 33 && $s['hours'] === 2, 'Energy sabotage reads centralized configuration');

        $rejected = false;
        try {
            AlienConfigStore::save($db,$uni,'invalid',$bonusJson);
        } catch (InvalidArgumentException $e) { $rejected = true; }
        ok($rejected, 'Unknown section rejected');
        $rejected = false;
        try {
            AlienConfigStore::save($db,$uni,'bonus','not-json');
        } catch (JsonException $e) { $rejected = true; }
        ok($rejected && AlienConfigStore::read($db,$uni,'bonus') === $bonusJson,
            'Invalid JSON cannot overwrite saved configuration');
        throw $rollback;
    });
    throw new RuntimeException('Unexpected fixture commit');
} catch (RuntimeException $e) {
    if ($e !== $rollback) {
        throw $e;
    }
}
foreach ([$uni, $other] as $u) {
    ok(!$db->selectSingle('SELECT universe FROM %%ALIEN_SETTINGS%% WHERE universe=:u', [':u'=>$u]),
        'Temporary fixture fully rolled back');
}
echo "TEST 3A ALIEN CONFIG DATABASE PASSED\n";
