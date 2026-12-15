<?php

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke
 * @licence MIT
 * @version 1.8.x Koray Karakuş <koraykarakus@yahoo.com>
 * @link https://github.com/jkroepke/2Moons
 * @link https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */

use Smarty\Smarty;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

class template extends Smarty
{
    protected $window = 'full';
    public $jsscript = array();
    public $script = array();

    public function __construct()
    {
        parent::__construct();
        $this->smartySettings();
    }

   private function smartySettings()
{
    // Eigene SteamNova Smarty-Plugins
    require_once __DIR__ . '/../smarty_plugins/modifier.number_format.php';
    require_once __DIR__ . '/../smarty_plugins/modifier.json.php';
    require_once __DIR__ . '/../smarty_plugins/modifier.time.php';
    require_once __DIR__ . '/../smarty_plugins/modifier.auto_version.php';

    // Smarty-Modifier registrieren
    $this->registerPlugin("modifier", "number", "smarty_modifier_number_format");
    $this->registerPlugin("modifier", "json", "smarty_modifier_json");
    $this->registerPlugin("modifier", "time", "smarty_modifier_time");
    $this->registerPlugin("modifier", "sprintf", "sprintf");
    $this->registerPlugin("modifier", "isModuleAvailable", "isModuleAvailable");
    $this->registerPlugin("modifier", "auto_version", "smarty_modifier_auto_version");

    // SteamNova-Formatierungsfunktionen
    $this->registerPlugin("modifier", "pretty_fly_time", "pretty_fly_time");
    $this->registerPlugin("modifier", "pretty_time", "pretty_time");
    $this->registerPlugin("modifier", "shortly_number", "shortly_number");
    // Weitere SteamNova- und PHP-Funktionen
    $this->registerPlugin("modifier", "allowedTo", "allowedTo");
    $this->registerPlugin("modifier", "abs", "abs");
    $this->registerPlugin("modifier", "floatval", "floatval");
    $this->registerPlugin("modifier", "array_filter", "array_filter");
    $this->registerPlugin("modifier", "array_sum", "array_sum");
    $this->registerPlugin("modifier", "min", "min");
    $this->registerPlugin("modifier", "date", "date");
    $this->registerPlugin("modifier", "ucwords", "ucwords");
    $this->registerPlugin("modifier", "json_decode", "json_decode");
    $this->registerPlugin("modifier", "is_numeric", "is_numeric");

// PHP-Zeitstempel unter eigenem Namen registrieren,
// da "time" bereits unser Zeitformatierungs-Plugin ist.
    $this->registerPlugin("modifier", "php_time", "time");
    $this->registerPlugin("modifier", "range", "range");

    // Smarty-Einstellungen
    // Smarty-Kompilierung
    $this->setForceCompile(false);
    $this->setMergeCompiledIncludes(true);
    $this->setCompileCheck(true);

   // Ausgabe-Cache während der Modernisierung deaktivieren
     $this->setCaching(Smarty::CACHING_OFF);

    // Smarty-Verzeichnisse
    $this->setCompileDir(
        is_writable(CACHE_PATH) ? CACHE_PATH : $this->getTempPath()
    );

    $this->setCacheDir(
        rtrim($this->getCompileDir(), '/\\') . '/templates'
    );

    $this->setTemplateDir('styles/templates/');
}

    private function getTempPath()
    {
        $this->setForceCompile(true);
        $this->setCaching(Smarty::CACHING_OFF);

        require_once 'includes/libs/wcf/BasicFileUtil.class.php';

        return BasicFileUtil::getTempFolder();
    }

    public function assign_vars($var, $nocache = true)
    {
        parent::assign($var, null, false);
    }

    public function loadscript($script)
    {
        $this->jsscript[] = substr($script, 0, -3);
    }

    public function execscript($script)
    {
        $this->script[] = $script;
    }

    private function adm_main()
    {
        global $LNG, $USER;

        $dateTimeServer = new DateTime("now");

        if (isset($USER['timezone'])) {
            try {
                $dateTimeUser = new DateTime(
                    "now",
                    new DateTimeZone($USER['timezone'])
                );
            } catch (Exception $e) {
                $dateTimeUser = $dateTimeServer;
            }
        } else {
            $dateTimeUser = $dateTimeServer;
        }

        $config = Config::get();

        $this->assign_vars(array(
            'scripts'   => $this->script,
            'title'     => $config->game_name . ' - ' . $LNG['adm_cp_title'],
            'fcm_info'  => $LNG['fcm_info'],
            'lang'      => $LNG->getLanguage(),
            'REV'       => substr($config->VERSION, -4),
            'date'      => explode("|", date('Y\|n\|j\|G\|i\|s\|Z', TIMESTAMP)),
            'Offset'    => $dateTimeUser->getOffset() - $dateTimeServer->getOffset(),
            'VERSION'   => $config->VERSION,
            'dpath'     => 'styles/theme/gow/',
            'bodyclass' => 'full'
        ));
    }

    public function show($file)
    {
        global $LNG, $THEME;

        if ($THEME->isCustomTPL($file)) {
            $this->setTemplateDir($THEME->getTemplatePath());
        }

        $tplDir = $this->getTemplateDir();

        if (MODE === 'INSTALL') {
            $this->setTemplateDir($tplDir[0] . 'install/');
        } elseif (MODE === 'ADMIN') {
            $this->setTemplateDir($tplDir[0] . 'adm/');
            $this->adm_main();
        }

        $this->assign_vars(array(
            'scripts'    => $this->jsscript,
            'execscript' => implode("\n", $this->script),
        ));

        $this->assign_vars(array(
            'LNG' => $LNG,
        ), false);

        $this->setCompileId($LNG->getLanguage());

        parent::display($file);
    }

    public function display(
        $template = null,
        $cache_id = null,
        $compile_id = null
    ) {
        global $LNG;

        $this->setCompileId(
            $compile_id ?? $LNG->getLanguage()
        );

        parent::display($template, $cache_id, $compile_id);
    }

    public function gotoside($dest, $time = 3)
    {
        $this->assign_vars(array(
            'gotoinsec' => $time,
            'goto'      => $dest,
        ));
    }

    public function message(
        $mes,
        $dest = false,
        $time = 3,
        $Fatal = false
    ) {
        global $LNG, $THEME;

        $this->assign_vars(array(
            'mes'      => $mes,
            'fcm_info' => $LNG['fcm_info'],
            'Fatal'    => $Fatal,
            'dpath'    => $THEME->getTheme(),
        ));

        $this->gotoside($dest, $time);
        $this->show('error_message_body.tpl');
    }

    public static function printMessage(
        $Message,
        $fullSide = true,
        $redirect = null
    ) {
        $template = new self();

        if (!isset($redirect)) {
            $redirect = array(false, 0);
        }

        $template->message(
            $Message,
            $redirect[0],
            $redirect[1],
            !$fullSide
        );

        exit;
    }
}
