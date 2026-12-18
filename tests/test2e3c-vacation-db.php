<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('STEAMNOVA_TEST_DB') !== '1') {
    exit(1);
}
error_reporting(E_ALL);

require 'includes/classes/Database.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Universe.class.php';
require 'includes/classes/security/PasswordService.class.php';
require 'includes/classes/security/VacationService.class.php';

define('ROOT_USER', 1);
define('SESSION_LIFETIME', 7200);

$db = Database::get();
$pdo = $db->getHandle();
function ok(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . "\n";
}

ok($pdo->query('SELECT DATABASE()')->fetchColumn() === 'steamnova_test2c', 'Local test database selected');
ok((int) $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%', [], 'dbVersion') >= 17, 'Database version >= 17');
ok((bool) Config::get(1)->game_disable, 'Local universe open');

$tag = bin2hex(random_bytes(6));
$hash = PasswordService::hashNew('Local vacation password ' . $tag);
$ids = [];
$planetIds = [];
$fleetId = 0;
$create = static function (string $suffix) use ($db, $tag, $hash, &$ids): int {
    $email = $suffix . '-' . $tag . '@example.test';
    $name = 'VacTest' . $suffix . $tag;
    $db->insert(
        'INSERT INTO %%USERS%% (universe,username,email,email_2,password,authlevel,is_bot,is_alien_npc,onlinetime)
         VALUES (1,:name,:email,:perma,:hash,0,0,0,:now)',
        [':name' => $name, ':email' => $email, ':perma' => $email, ':hash' => $hash, ':now' => time()]
    );
    $id = (int) $db->lastInsertId();
    if ($id > ROOT_USER) {
        $ids[$id] = $email;
    }
    return $id;
};
$sid = static function (int $id, int $when) use ($db): string {
    $s = 'test2e3c-' . bin2hex(random_bytes(16));
    $db->insert(
        'INSERT INTO %%SESSION%% (sessionID,userID,userIP,lastonline,created) VALUES (:sid,:id,:ip,:seen,:created)',
        [':sid' => $s, ':id' => $id, ':ip' => '127.0.0.1', ':seen' => $when, ':created' => $when]
    );
    return $s;
};

try {
    $id = $create('Player');
    $other = $create('Other');
    ok(count($ids) === 2, 'Temporary identities created');

    // Use coordinates outside normal galaxy navigation, and never overwrite a planet.
    do {
        $system = random_int(10000, 30000);
    } while ($db->selectSingle('SELECT id FROM %%PLANETS%% WHERE universe=1 AND galaxy=0 AND system=:sys LIMIT 1', [':sys' => $system]));

    $planetName = 'Vac-' . $tag;
    $makePlanet = static function (int $owner, int $position, string $type) use ($db, $planetName, $system, &$planetIds): int {
        $db->insert(
            "INSERT INTO %%PLANETS%% (name,id_owner,universe,galaxy,system,planet,planet_type,last_update,eco_hash,
                metal,crystal,deuterium,metal_perhour,crystal_perhour,deuterium_perhour,energy,energy_used,
                metal_mine_porcent,crystal_mine_porcent,deuterium_sintetizer_porcent,solar_plant_porcent,
                fusion_plant_porcent,solar_satelit_porcent)
             VALUES (:name,:owner,1,0,:sys,:pos,:type,:now,'old-cache',12345,23456,34567,111,222,333,444,555,
                '8','7','6','5','4','3')",
            [':name' => $planetName, ':owner' => $owner, ':sys' => $system, ':pos' => $position, ':type' => $type, ':now' => time() - 300]
        );
        $pid = (int) $db->lastInsertId();
        $planetIds[$pid] = $owner;
        return $pid;
    };
    $home = $makePlanet($id, 1, '1');
    $moon = $makePlanet($id, 1, '3');
    $otherPlanet = $makePlanet($other, 2, '1');
    ok(count($planetIds) === 3, 'Temporary planet, moon and unrelated planet created');

    $valid = $sid($id, time());
    $otherSid = $sid($other, time());
    $expired = $sid($id, time() - SESSION_LIFETIME - 1);
    $change = static fn(bool $start, string $s, int $u = 1): string => VacationService::change($id, $u, $start, $s);
    $state = static fn(): array => $db->selectSingle('SELECT urlaubs_modus,urlaubs_until FROM %%USERS%% WHERE id=:id', [':id' => $id]);
    $planet = static fn(int $pid): array => $db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id=:id', [':id' => $pid]);
    $before = $planet($home);
    $beforeMoon = $planet($moon);
    $unrelated = $planet($otherPlanet);

    ok($change(true, $otherSid) === 'denied', 'Other account session rejected');
    ok($change(true, $expired) === 'denied', 'Expired session rejected');
    ok($change(true, $valid, 2) === 'denied', 'Wrong universe rejected');
    ok($change(false, $valid) === 'unchanged', 'Ending inactive vacation does nothing');
    $db->update('UPDATE %%USERS%% SET is_bot=1 WHERE id=:id', [':id' => $id]);
    ok($change(true, $valid) === 'denied', 'Bot protected');
    $db->update('UPDATE %%USERS%% SET is_bot=0,is_alien_npc=1 WHERE id=:id', [':id' => $id]);
    ok($change(true, $valid) === 'denied', 'Alien NPC protected');
    $db->update('UPDATE %%USERS%% SET is_alien_npc=0,bana=1 WHERE id=:id', [':id' => $id]);
    ok($change(true, $valid) === 'denied', 'Banned account rejected');
    $db->update('UPDATE %%USERS%% SET bana=0,b_tech=:future WHERE id=:id', [':future' => time() + 3600, ':id' => $id]);
    ok($change(true, $valid) === 'busy', 'Active research blocks vacation');
    $db->update('UPDATE %%USERS%% SET b_tech=0 WHERE id=:id', [':id' => $id]);
    $db->update('UPDATE %%PLANETS%% SET b_building=:future WHERE id=:id', [':future' => time() + 3600, ':id' => $home]);
    ok($change(true, $valid) === 'busy', 'Active construction blocks vacation');
    $db->update('UPDATE %%PLANETS%% SET b_building=0 WHERE id=:id', [':id' => $home]);
    $db->update('UPDATE %%PLANETS%% SET b_hangar=1 WHERE id=:id', [':id' => $moon]);
    ok($change(true, $valid) === 'busy', 'Shipyard work on another body blocks vacation');
    $db->update('UPDATE %%PLANETS%% SET b_hangar=0 WHERE id=:id', [':id' => $moon]);

    $db->insert(
        'INSERT INTO %%FLEETS%% (fleet_owner,fleet_mission,fleet_universe,fleet_start_id,fleet_end_id,fleet_start_time,fleet_end_time,fleet_target_owner)
         VALUES (:owner,3,1,:start,:end,:starttime,:endtime,:target)',
        [':owner' => $id, ':start' => $home, ':end' => $moon, ':starttime' => time() + 86400, ':endtime' => time() + 90000, ':target' => $id]
    );
    $fleetId = (int) $db->lastInsertId();
    ok($change(true, $valid) === 'busy', 'Active fleet blocks vacation');
    $db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id=:fid AND fleet_owner=:id', [':fid' => $fleetId, ':id' => $id]);
    $fleetId = 0;
    ok((int) $state()['urlaubs_modus'] === 0 && $planet($home) === $before && $planet($moon) === $beforeMoon, 'Rejected requests leave status and production unchanged');

    $minimum = (int) $db->selectSingle('SELECT vmode_min_time FROM %%CONFIG%% WHERE uni=1', [], 'vmode_min_time');
    $start = time();
    ok($change(true, $valid) === 'activated', 'Vacation activated');
    $vac = $state();
    ok((int) $vac['urlaubs_modus'] === 1 && (int) $vac['urlaubs_until'] >= $start + $minimum
        && (int) $vac['urlaubs_until'] <= time() + $minimum, 'Configured minimum duration respected');
    $percentages = ['metal_mine_porcent','crystal_mine_porcent','deuterium_sintetizer_porcent',
        'solar_plant_porcent','fusion_plant_porcent','solar_satelit_porcent'];
    foreach ([$home, $moon] as $pid) {
        $p = $planet($pid);
        ok((float) $p['metal_perhour'] === 0.0 && (float) $p['crystal_perhour'] === 0.0
            && (float) $p['deuterium_perhour'] === 0.0 && (float) $p['energy'] === 0.0
            && (float) $p['energy_used'] === 0.0 && $p['eco_hash'] === '', 'Production and energy stopped on body ' . $pid);
        foreach ($percentages as $column) {
            ok((string) $p[$column] === '0', 'Production percentage stopped: ' . $column);
        }
        ok((float) $p['metal'] === 12345.0 && (float) $p['crystal'] === 23456.0
            && (float) $p['deuterium'] === 34567.0, 'Existing resource stock preserved');
    }
    ok($change(true, $valid) === 'unchanged' && $state() === $vac, 'Repeated activation does not extend vacation');

    // Exercise both deadlines independently of the actual local configuration.
    $db->update('UPDATE %%USERS%% SET urlaubs_until=:future WHERE id=:id', [':future' => time() + 3600, ':id' => $id]);
    ok($change(false, $valid) === 'too_early' && (int) $state()['urlaubs_modus'] === 1, 'Early vacation end rejected');
    $db->update('UPDATE %%USERS%% SET urlaubs_until=:past WHERE id=:id', [':past' => time() - 1, ':id' => $id]);
    $end = time();
    ok($change(false, $valid) === 'ended', 'Vacation ended after deadline');
    ok((int) $state()['urlaubs_modus'] === 0 && (int) $state()['urlaubs_until'] === 0, 'Vacation flags cleared');
    foreach ([$home, $moon] as $pid) {
        $p = $planet($pid);
        ok((int) $p['last_update'] >= $end && $p['eco_hash'] === '', 'Production resumes from exit time with fresh cache');
        foreach ($percentages as $column) {
            ok((string) $p[$column] === '10', 'Original 100% setting restored: ' . $column);
        }
        ok((float) $p['metal'] === 12345.0 && (float) $p['crystal'] === 23456.0
            && (float) $p['deuterium'] === 34567.0, 'Vacation does not grant resources retroactively');
    }
    ok($planet($otherPlanet) === $unrelated, 'Other player production unaffected');
    ok((bool) $db->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID=:sid', [':sid' => $valid]), 'Player remains logged in');
} finally {
    if ($fleetId > 0) {
        $db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id=:fid AND fleet_owner=:id', [':fid' => $fleetId, ':id' => $id]);
    }
    foreach ($planetIds as $pid => $owner) {
        $db->delete('DELETE FROM %%PLANETS%% WHERE id=:id AND id_owner=:owner', [':id' => $pid, ':owner' => $owner]);
    }
    foreach ($ids as $uid => $email) {
        if ($db->selectSingle('SELECT id FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $email])) {
            $db->delete('DELETE FROM %%SESSION%% WHERE userID=:id', [':id' => $uid]);
            $db->delete('DELETE FROM %%USERS%% WHERE id=:id AND email=:email', [':id' => $uid, ':email' => $email]);
        }
    }
}
echo "TEST 2E3C VACATION DATABASE PASSED\n";
