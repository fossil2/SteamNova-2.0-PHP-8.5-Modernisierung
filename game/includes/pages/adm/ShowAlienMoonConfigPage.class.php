<?php
/**
 * ADDON MOD AlienMoon
 **/
class ShowAlienMoonConfigPage extends AbstractAdminPage
{
    public function __construct()
    {
        parent::__construct();
    }

    public function show()
    {
        global $LNG;

        $config = Config::get(Universe::getEmulated());
		$message = '';

        if (!empty($_POST)) {
            $config_before = array(
                'alien_moon_chance_mode'   => $config->alien_moon_chance_mode,
                'alien_moon_chance'        => $config->alien_moon_chance,
                'alien_moon_pkg1_cost'     => $config->alien_moon_pkg1_cost,
                'alien_moon_pkg1_size'     => $config->alien_moon_pkg1_size,
                'alien_moon_pkg1_chance'   => $config->alien_moon_pkg1_chance,
                'alien_moon_pkg2_cost'     => $config->alien_moon_pkg2_cost,
                'alien_moon_pkg2_size'     => $config->alien_moon_pkg2_size,
                'alien_moon_pkg2_chance'   => $config->alien_moon_pkg2_chance,
                'alien_moon_pkg3_cost'     => $config->alien_moon_pkg3_cost,
                'alien_moon_pkg3_size'     => $config->alien_moon_pkg3_size,
                'alien_moon_pkg3_chance'   => $config->alien_moon_pkg3_chance,
                'alien_moon_cooldown'      => $config->alien_moon_cooldown,
                'alien_moon_cooldown_mode' => $config->alien_moon_cooldown_mode,
                'alien_moon_tf_enable'     => $config->alien_moon_tf_enable,
                'alien_moon_tf_metal'      => $config->alien_moon_tf_metal,
                'alien_moon_tf_crystal'    => $config->alien_moon_tf_crystal,
            );

            $config_after = array(
                'alien_moon_chance_mode'   => HTTP::_GP('alien_moon_chance_mode', 'global'),
                'alien_moon_chance'        => max(1, min(100, HTTP::_GP('alien_moon_chance', 100))),
                'alien_moon_pkg1_cost'     => HTTP::_GP('alien_moon_pkg1_cost', 2500),
                'alien_moon_pkg1_size'     => max(1000, min(9999, HTTP::_GP('alien_moon_pkg1_size', 4500))),
                'alien_moon_pkg1_chance'   => max(1, min(100, HTTP::_GP('alien_moon_pkg1_chance', 100))),
                'alien_moon_pkg2_cost'     => HTTP::_GP('alien_moon_pkg2_cost', 5000),
                'alien_moon_pkg2_size'     => max(1000, min(9999, HTTP::_GP('alien_moon_pkg2_size', 6500))),
                'alien_moon_pkg2_chance'   => max(1, min(100, HTTP::_GP('alien_moon_pkg2_chance', 100))),
                'alien_moon_pkg3_cost'     => HTTP::_GP('alien_moon_pkg3_cost', 10000),
                'alien_moon_pkg3_size'     => max(1000, min(9999, HTTP::_GP('alien_moon_pkg3_size', 8800))),
                'alien_moon_pkg3_chance'   => max(1, min(100, HTTP::_GP('alien_moon_pkg3_chance', 100))),
                'alien_moon_cooldown'      => HTTP::_GP('alien_moon_cooldown', 24) * 3600,
                'alien_moon_cooldown_mode' => HTTP::_GP('alien_moon_cooldown_mode', 'account'),
                'alien_moon_tf_enable'     => isset($_POST['alien_moon_tf_enable']) ? 1 : 0,
                'alien_moon_tf_metal'      => HTTP::_GP('alien_moon_tf_metal', 300000),
                'alien_moon_tf_crystal'    => HTTP::_GP('alien_moon_tf_crystal', 100000),
            );

            foreach ($config_after as $key => $value) {
                $config->$key = $value;
            }
            $config->save();

            // Admin-Log schreiben
            $LOG = new Log(3);
            $LOG->target = 0;
            $LOG->old    = $config_before;
            $LOG->new    = $config_after;
            $LOG->save();
			
			$message = $LNG['ad_personal_succes'];
        }

        $this->assign(array(
            'message'                  => $message,
            'alien_moon_chance_mode'   => $config->alien_moon_chance_mode,
            'alien_moon_chance'        => $config->alien_moon_chance,
            'alien_moon_pkg1_cost'     => $config->alien_moon_pkg1_cost,
            'alien_moon_pkg1_size'     => $config->alien_moon_pkg1_size,
            'alien_moon_pkg1_chance'   => $config->alien_moon_pkg1_chance,
            'alien_moon_pkg2_cost'     => $config->alien_moon_pkg2_cost,
            'alien_moon_pkg2_size'     => $config->alien_moon_pkg2_size,
            'alien_moon_pkg2_chance'   => $config->alien_moon_pkg2_chance,
            'alien_moon_pkg3_cost'     => $config->alien_moon_pkg3_cost,
            'alien_moon_pkg3_size'     => $config->alien_moon_pkg3_size,
            'alien_moon_pkg3_chance'   => $config->alien_moon_pkg3_chance,
            'alien_moon_cooldown'      => round($config->alien_moon_cooldown / 3600, 2),
            'alien_moon_cooldown_mode' => $config->alien_moon_cooldown_mode,
            'alien_moon_tf_enable'     => $config->alien_moon_tf_enable,
            'alien_moon_tf_metal'      => $config->alien_moon_tf_metal,
            'alien_moon_tf_crystal'    => $config->alien_moon_tf_crystal,
        ));

        $this->display('AlienMoonConfigPage.tpl');
    }
}