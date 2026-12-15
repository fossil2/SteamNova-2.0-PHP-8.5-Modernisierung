<?php

class ShowAlienMoonPage extends AbstractGamePage
{
    public static $requireModule = 0;

    function __construct() 
    {
        parent::__construct();
    }

    function show()
    {
        global $USER, $PLANET, $LNG;

        $config = Config::get();
        $db     = Database::get();

        $chance_mode   = $config->alien_moon_chance_mode; // 'global' oder 'package'
        $global_chance = (int) $config->alien_moon_chance;

        // Pakete inklusive effektiver Erfolgschance laden
        $packages = array(
            1 => array(
                'name'   => $LNG['alien_moon_package_small'],
                'cost'   => (int) $config->alien_moon_pkg1_cost,
                'size'   => (int) $config->alien_moon_pkg1_size,
                'chance' => ($chance_mode === 'package') ? (int) $config->alien_moon_pkg1_chance : $global_chance,
            ),
            2 => array(
                'name'   => $LNG['alien_moon_package_medium'],
                'cost'   => (int) $config->alien_moon_pkg2_cost,
                'size'   => (int) $config->alien_moon_pkg2_size,
                'chance' => ($chance_mode === 'package') ? (int) $config->alien_moon_pkg2_chance : $global_chance,
            ),
            3 => array(
                'name'   => $LNG['alien_moon_package_large'],
                'cost'   => (int) $config->alien_moon_pkg3_cost,
                'size'   => (int) $config->alien_moon_pkg3_size,
                'chance' => ($chance_mode === 'package') ? (int) $config->alien_moon_pkg3_chance : $global_chance,
            ),
        );

        $cooldown_sek  = (int) $config->alien_moon_cooldown;
        $cooldown_mode = $config->alien_moon_cooldown_mode;
        $enable_tf     = ((int) $config->alien_moon_tf_enable === 1);
        $tf_metall     = (float) $config->alien_moon_tf_metal;
        $tf_kristall   = (float) $config->alien_moon_tf_crystal;

        $message  = '';
        $msgColor = 'lime';

        $status = HTTP::_GP('status', '');
        if ($status === 'success') {
            $message = $LNG['alien_moon_success'];
            if ($enable_tf) {
                $message = $LNG['alien_moon_success_debris'];
            }
        } elseif ($status === 'fail') {
            $message = $LNG['alien_moon_failed'];
            $msgColor = 'orange';
        }

        $last_used = ($cooldown_mode === 'planet') ? $PLANET['alien_moon_time'] : $USER['alien_moon_time'];
        $time_passed = TIMESTAMP - $last_used;
        $cooldown_remaining = max(0, $cooldown_sek - $time_passed);

        $hasMoon = (!empty($PLANET['id_luna']) && $PLANET['id_luna'] > 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buy_moon'])) {
            $pkgId = (int) HTTP::_GP('package_id', 1);

            if (!isset($packages[$pkgId])) {
                $message = $LNG['alien_moon_invalid_package'];
                $msgColor = 'red';
            } elseif ($PLANET['planet_type'] != 1) {
                $message = $LNG['alien_moon_planet_required'];
                $msgColor = 'red';
            } elseif ($hasMoon) {
                $message = $LNG['alien_moon_already_has_moon'];
                $msgColor = 'red';
            } elseif ($cooldown_remaining > 0) {
                $message = $LNG['alien_moon_cooldown_active'];
                $msgColor = 'red';
            } elseif ($USER['darkmatter'] < $packages[$pkgId]['cost']) {
                $message = $LNG['alien_moon_insufficient_darkmatter'];
                $msgColor = 'red';
            } else {
                $kosten_dm     = (int) $packages[$pkgId]['cost'];
                $mond_size     = (int) $packages[$pkgId]['size'];
                $active_chance = (int) $packages[$pkgId]['chance'];

                // 1. Dunkle Materie abziehen
                $sql = "UPDATE %%USERS%% SET darkmatter = darkmatter - :dm WHERE id = :userId AND darkmatter >= :dm;";
                $db->update($sql, array(
                    ':dm'     => $kosten_dm,
                    ':userId' => $USER['id']
                ));

                if ($db->rowCount() === 0) {
                    HTTP::redirectTo('game.php?page=alienMoon');
                    exit;
                }
                $USER['darkmatter'] -= $kosten_dm;

                // 2. Cooldown setzen
                if ($cooldown_mode === 'planet') {
                    $sql = "UPDATE %%PLANETS%% SET alien_moon_time = :now WHERE id = :planetId AND id_luna = 0;";
                    $db->update($sql, array(':now' => TIMESTAMP, ':planetId' => $PLANET['id']));
                } else {
                    $sql = "UPDATE %%USERS%% SET alien_moon_time = :now WHERE id = :userId;";
                    $db->update($sql, array(':now' => TIMESTAMP, ':userId' => $USER['id']));
                }

                // 3. Optional: Trümmerfeld hinzufügen
                if ($enable_tf) {
                    $sql = "UPDATE %%PLANETS%% SET der_metal = der_metal + :metal, der_crystal = der_crystal + :crystal WHERE id = :planetId;";
                    $db->update($sql, array(
                        ':metal'    => $tf_metall,
                        ':crystal'  => $tf_kristall,
                        ':planetId' => $PLANET['id']
                    ));
                }

                // 4. Würfeln mit aktiver Chance und Mond erstellen
                if (mt_rand(1, 100) <= $active_chance) {
                    $moonId = PlayerUtil::createMoon(
                        $PLANET['universe'],
                        $PLANET['galaxy'],
                        $PLANET['system'],
                        $PLANET['planet'],
                        $USER['id'],
                        'Alien-Mond',
                        20,
                        $mond_size
                    );

                    if (!empty($moonId)) {
                        $sql = "UPDATE %%PLANETS%% SET diameter = :diameter WHERE id = :moonId;";
                        $db->update($sql, array(':diameter' => $mond_size, ':moonId' => $moonId));
                    }

                    HTTP::redirectTo('game.php?page=alienMoon&status=success');
                    exit;
                } else {
                    HTTP::redirectTo('game.php?page=alienMoon&status=fail');
                    exit;
                }
            }
        }

        $formattedPackages = array();
        foreach ($packages as $id => $pkg) {
            $formattedPackages[$id] = array(
                'name'   => $pkg['name'],
                'cost'   => pretty_number($pkg['cost']),
                'size'   => pretty_number($pkg['size']),
                'chance' => $pkg['chance'],
            );
        }

        $coords = $PLANET['galaxy'] . ':' . $PLANET['system'] . ':' . $PLANET['planet'];

        $this->assign(array(
            'moon_intro'         => sprintf($LNG['alien_moon_intro'], '[' . $coords . ']'),
            'moon_cooldown_text' => sprintf($LNG['alien_moon_cooldown_remaining'], pretty_time($cooldown_remaining)),
			'colspan'            => ($chance_mode === 'package') ? 4 : 3,
            'packages'           => $formattedPackages,
            'chance_mode'        => $chance_mode,
            'global_chance'      => $global_chance,
            'enable_tf'          => $enable_tf,
            'tf_metall'          => pretty_number($tf_metall),
            'tf_kristall'        => pretty_number($tf_kristall),
            'cooldown_remaining' => $cooldown_remaining,
            'cooldown_formatted' => pretty_time($cooldown_remaining),
            'has_moon'           => ($hasMoon || $PLANET['planet_type'] != 1),
            'is_planet'          => ($PLANET['planet_type'] == 1),
            'coords'             => $PLANET['galaxy'] . ':' . $PLANET['system'] . ':' . $PLANET['planet'],
            'message'            => $message,
            'msgColor'           => $msgColor,
        ));

        $this->display('page.alienMoon.default.tpl');
    }
}
