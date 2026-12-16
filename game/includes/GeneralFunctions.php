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
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.x Koray Karakuş <koraykarakus@yahoo.com>
 * @link https://github.com/jkroepke/2Moons
 * @https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */

function getFactors($USER, $Type = 'basic', $TIME = NULL)
{
    global $resource, $pricelist, $reslist;
    if (empty($TIME))
        $TIME   = TIMESTAMP;

    $bonusList  = BuildFunctions::getBonusList();
    $factor     = ArrayUtil::combineArrayWithSingleElement($bonusList, 0);

    foreach ($reslist['bonus'] as $elementID) {
        $bonus = $pricelist[$elementID]['bonus'];

        if (isset($PLANET[$resource[$elementID]])) {
            $elementLevel = $PLANET[$resource[$elementID]];
        } elseif (isset($USER[$resource[$elementID]])) {
            $elementLevel = $USER[$resource[$elementID]];
        } else {
            continue;
        }

        if (in_array($elementID, $reslist['dmfunc'])) {
            if (DMExtra($elementLevel, $TIME, false, true)) {
                continue;
            }

            foreach ($bonusList as $bonusKey) {
                $factor[$bonusKey]  += $bonus[$bonusKey][0];
            }
        } else {
            foreach ($bonusList as $bonusKey) {
                $factor[$bonusKey]  += $elementLevel * $bonus[$bonusKey][0];
            }
        }
    }

    return $factor;
}

function userStatus($data, $noobprotection = false)
{
    $Array = array();

    if (isset($data['banaday']) && $data['banaday'] > TIMESTAMP) {
        $Array[] = 'banned';
    }

    if (isset($data['urlaubs_modus']) && $data['urlaubs_modus'] == 1) {
        $Array[] = 'vacation';
    }

    if (isset($data['onlinetime']) && $data['onlinetime'] < TIMESTAMP - INACTIVE_LONG) {
        $Array[] = 'longinactive';
    }

    if (isset($data['onlinetime']) && $data['onlinetime'] < TIMESTAMP - INACTIVE) {
        $Array[] = 'inactive';
    }

    if (is_array($noobprotection) && !empty($noobprotection['NoobPlayer'])) {
        $Array[] = 'noob';
    }

    if (is_array($noobprotection) && !empty($noobprotection['StrongPlayer'])) {
        $Array[] = 'strong';
    }

    return $Array;
}

function getLanguage($language = NULL, $userID = NULL)
{
    if (is_null($language) && !is_null($userID)) {
        $user = Database::get()->selectSingle('SELECT lang FROM %%USERS%% WHERE id = :id;', array(
            ':id' => $userID
        ));

        // Bei fehlendem Spieler die Standardsprache von Language verwenden.
        $language = $user['lang'] ?? null;
    }

    $LNG        = new Language($language);
    $LNG->includeData(array('L18N', 'FLEET', 'TECH', 'CUSTOM', 'INGAME'));
    return $LNG;
}

function getPlanets($USER)
{
    if (isset($USER['PLANETS']))
        return $USER['PLANETS'];

    $order = ($USER['planet_sort_order'] ?? 0) == 1 ? "DESC" : "ASC";

    $sql = "SELECT id, id_luna, name, galaxy, system, planet, planet_type, image, b_building, b_building_id, field_current, field_max, temp_max, temp_min, diameter
            FROM %%PLANETS%% WHERE id_owner = :userId AND destruyed = :destruyed ORDER BY ";

    switch ($USER['planet_sort'] ?? 0) {
        case 1:
            $sql    .= 'galaxy ' . $order . ', system ' . $order . ', planet ' . $order . ', planet_type ' . $order;
            break;
        case 2:
            $sql    .= 'name ' . $order;
            break;
        case 0:
        default:
            $sql    .= 'id ' . $order;
            break;
    }

    $planetsResult = Database::get()->select($sql, array(
        ':userId'       => $USER['id'],
        ':destruyed'    => 0
    ));

    $planetsList = array();

    foreach ($planetsResult as $planetRow) {
        $planetsList[$planetRow['id']]  = $planetRow;
    }

    return $planetsList;
}

function normalizeGameTimezone($timezone, $fallback = null): string
{
    static $validTimezones = null;

    if ($validTimezones === null) {
        $validTimezones = array_fill_keys(
            DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
            true
        );
    }

    if (is_string($timezone) && isset($validTimezones[$timezone])) {
        return $timezone;
    }

    if (is_string($fallback) && isset($validTimezones[$fallback])) {
        return $fallback;
    }

    return date_default_timezone_get();
}

function get_timezone_selector()
{
    $timezones = array();

    foreach (DateTimeZone::listIdentifiers() as $identifier) {

        if ($identifier === 'UTC') {
            $timezones['UTC']['UTC'] = 'UTC';
            continue;
        }

        $parts = explode('/', $identifier, 2);

        if (count($parts) !== 2) {
            continue;
        }

        [$region, $city] = $parts;

        $timezones[$region][$identifier] = str_replace(
            ['_', '/'],
            [' ', ' - '],
            $city
        );
    }

    return $timezones;
}

function locale_date_format(
    $format,
    $time,
    $LNG = null,
    ?DateTimeZone $timezone = null
) {
    $LNG ??= $GLOBALS['LNG'] ?? null;

    $timezone ??= new DateTimeZone(
        date_default_timezone_get()
    );

    $date = (new DateTimeImmutable('@' . (int) $time))
        ->setTimezone($timezone);

    $weekDay = (int) $date->format('w');
    $month = (int) $date->format('n') - 1;

    $labels = [
        'D' => $LNG['week_day'][$weekDay] ?? $date->format('D'),
        'M' => $LNG['months'][$month] ?? $date->format('M'),
    ];

    $result = '';

    for ($i = 0, $length = strlen($format); $i < $length; $i++) {

        $char = $format[$i];

        if ($char === '\\' && $i + 1 < $length) {
            $result .= $char . $format[++$i];
            continue;
        }

        $result .= isset($labels[$char])
            ? addcslashes((string) $labels[$char], "A..Za..z\\")
            : $char;
    }

    return $result;
}

function _date(
    $format,
    $time = null,
    $toTimeZone = null,
    $LNG = null
) {
    $time ??= TIMESTAMP;

    $timezone = new DateTimeZone(
        date_default_timezone_get()
    );

    if (is_string($toTimeZone) && $toTimeZone !== '') {
        try {
            $timezone = new DateTimeZone($toTimeZone);
        } catch (Exception $e) {
            // Bei ungueltiger Zeitzone Serverzeitzone verwenden.
        }
    }

    $date = (new DateTimeImmutable('@' . (int) $time))
        ->setTimezone($timezone);

    return $date->format(
        locale_date_format($format, $time, $LNG, $timezone)
    );
}

function ValidateAddress($address)
{
    return filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
}

function message($mes, $dest = "", $time = "3", $topnav = false)
{
    require_once('includes/classes/class.template.php');
    $template = new template();
    $template->message($mes, $dest, $time, !$topnav);
    exit;
}

function CalculateMaxPlanetFields($planet)
{
    global $resource;
    return $planet['field_max'] + ($planet[$resource[33]] * FIELDS_BY_TERRAFORMER) + ($planet[$resource[41]] * FIELDS_BY_MOONBASIS_LEVEL);
}

function pretty_time($seconds)
{
    global $LNG;

    $day    = floor($seconds / 86400);

    $hour   = floor((int)($seconds / 3600) % 24);
    $minute = floor((int)($seconds / 60) % 60);
    $second = floor((int) $seconds % 60);

    $time  = '';

    if ($day > 0) {
        $time .= sprintf('%d%s ', $day, $LNG['short_day']);
    }

    return $time . sprintf(
        '%02d%s %02d%s %02d%s',
        $hour,
        $LNG['short_hour'],
        $minute,
        $LNG['short_minute'],
        $second,
        $LNG['short_second']
    );
}

function pretty_fly_time($seconds)
{

    $hour   = $seconds / 3600;
    $hour = floor($hour);

    $minute = floor($seconds / 60) % 60;
    $second = (int) $seconds % 60;

    return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
}

function GetStartAddressLink($FleetRow, $FleetType = '')
{
    return '<a href="game.php?page=galaxy&amp;galaxy=' . $FleetRow['fleet_start_galaxy'] . '&amp;system=' . $FleetRow['fleet_start_system'] . '" class="' . $FleetType . '">[' . $FleetRow['fleet_start_galaxy'] . ':' . $FleetRow['fleet_start_system'] . ':' . $FleetRow['fleet_start_planet'] . ']</a>';
}

function GetTargetAddressLink($FleetRow, $FleetType = '')
{
    return '<a href="game.php?page=galaxy&amp;galaxy=' . $FleetRow['fleet_end_galaxy'] . '&amp;system=' . $FleetRow['fleet_end_system'] . '" class="' . $FleetType . '">[' . $FleetRow['fleet_end_galaxy'] . ':' . $FleetRow['fleet_end_system'] . ':' . $FleetRow['fleet_end_planet'] . ']</a>';
}

function BuildPlanetAddressLink($CurrentPlanet)
{
    return '<a href="game.php?page=galaxy&amp;galaxy=' . $CurrentPlanet['galaxy'] . '&amp;system=' . $CurrentPlanet['system'] . '">[' . $CurrentPlanet['galaxy'] . ':' . $CurrentPlanet['system'] . ':' . $CurrentPlanet['planet'] . ']</a>';
}

function pretty_number($n, $dec = 0)
{
    return number_format(floatToString($n, $dec), $dec, ',', '.');
}

function GetUserByID($userId, $GetInfo = "*")
{
    if (is_array($GetInfo)) {
        $GetOnSelect = implode(', ', $GetInfo);
    } else {
        $GetOnSelect = $GetInfo;
    }

    $sql = 'SELECT ' . $GetOnSelect . ' FROM %%USERS%% WHERE id = :userId';

    $User = Database::get()->selectSingle($sql, array(
        ':userId'   => $userId
    ));

    return $User;
}

function makebr($text)
{
    return nl2br($text, false);
}

function CheckNoobProtec($OwnerPlayer, $TargetPlayer, $Player)
{
    $config = Config::get();
    if (
        $config->noobprotection == 0
        || $config->noobprotectiontime == 0
        || $config->noobprotectionmulti == 0
        || $Player['banaday'] > TIMESTAMP
        || $Player['onlinetime'] < TIMESTAMP - INACTIVE
    ) {
        return array('NoobPlayer' => false, 'StrongPlayer' => false);
    }

    return array(
        'NoobPlayer' => (
            /* WAHR:
                Wenn Spieler mehr als 25000 Punkte hat UND
                Wenn ZielSpieler weniger als 80% der Punkte des Spieler hat.
                ODER weniger als 5.000 hat.
            */
            // Addional Comment: Letzteres ist eigentlich sinnfrei, bitte testen.a
            ($TargetPlayer['total_points'] <= $config->noobprotectiontime) && // Default: 25.000
            ($OwnerPlayer['total_points'] > $TargetPlayer['total_points'] * $config->noobprotectionmulti)),
        'StrongPlayer' => (
            /* WAHR:
                Wenn Spieler weniger als 5000 Punkte hat UND
                Mehr als das funfache der eigende Punkte hat
            */
            ($OwnerPlayer['total_points'] < $config->noobprotectiontime) && // Default: 5.000
            ($OwnerPlayer['total_points'] * $config->noobprotectionmulti < $TargetPlayer['total_points'])),
    );
}

function shortly_number($number, $decial = NULL)
{
    $negate = $number < 0 ? -1 : 1;
    $number = abs($number);
    $unit   = array("", "K", "M", "B", "T", "Q", "Q+", "S", "S+", "O", "N");
    $key    = 0;

    if ($number >= 1000000) {
        ++$key;
        while ($number >= 1000000) {
            ++$key;
            $number = $number / 1000000;
        }
    } elseif ($number >= 1000) {
        ++$key;
        $number = $number / 1000;
    }

    $decial = !is_numeric($decial) ? ((int) (((int) $number != $number) && $key != 0 && $number != 0 && $number < 100)) : $decial;
    return pretty_number($negate * $number, $decial) . '&nbsp;' . $unit[$key];
}

function floatToString($number, $Pro = 0, $output = false)
{
    return $output ? str_replace(",", ".", sprintf("%." . $Pro . "f", $number)) : sprintf("%." . $Pro . "f", $number);
}

function isModuleAvailable($ID)
{
    // Ungültige Modul-IDs abfangen
    if (!is_int($ID) && !(is_string($ID) && ctype_digit($ID))) {
        return false;
    }

    $ID = (int) $ID;

    // Modulbereich überprüfen
    if ($ID < 0 || $ID >= MODULE_AMOUNT) {
        return false;
    }

    $modules = explode(';', (string) Config::get()->moduls);

    // Neue gültige Module standardmäßig aktivieren
    return ($modules[$ID] ?? 1) == 1;
}

function ClearCache()
{
    $DIRS   = array('cache/', 'cache/templates/');
    foreach ($DIRS as $DIR) {
        $FILES = array_diff(scandir($DIR), array('..', '.', '.htaccess'));
        foreach ($FILES as $FILE) {
            if (is_dir(ROOT_PATH . $DIR . $FILE))
                continue;

            unlink(ROOT_PATH . $DIR . $FILE);
        }
    }


    $template = new template();
    $template->clearAllCache();


    require_once 'includes/classes/Cronjob.class.php';
    Cronjob::reCalculateCronjobs();

    $sql    = 'UPDATE %%PLANETS%% SET eco_hash = :ecoHash;';
    Database::get()->update($sql, array(
        ':ecoHash'  => ''
    ));
    clearstatcache();

    $config     = Config::get();
    $version    = explode('.', $config->VERSION);
    $config->VERSION    = $version[0] . '.' . $version[1] . '.' . 'git';
    $config->save();
}

function allowedTo($side)
{
    global $USER;

    // During admin login, $USER may be false or not initialized yet.
    // Never grant permissions without a valid user array.
    if (!is_array($USER)) {
        return false;
    }

    // Full administrator privileges.
    if (isset($USER['authlevel']) && (int)$USER['authlevel'] === AUTH_ADM) {
        return true;
    }

    // Rights may be missing or false before login.
    return isset($USER['rights'])
        && is_array($USER['rights'])
        && isset($USER['rights'][$side])
        && (int)$USER['rights'][$side] === 1;
}

function isactiveDMExtra($Extra, $Time)
{
    return $Time - $Extra <= 0;
}

function DMExtra($Extra, $Time, $true, $false)
{
    return isactiveDMExtra($Extra, $Time) ? $true : $false;
}

function getRandomString()
{
    return bin2hex(random_bytes(16));
}

function isVacationMode($USER)
{
    return ($USER['urlaubs_modus'] ?? 0) == 1;
}

function clearGIF()
{
    header('Cache-Control: no-cache');
    header('Content-type: image/gif');
    header('Content-length: 43');
    header('Expires: 0');
    echo ("\x47\x49\x46\x38\x39\x61\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\x00\x00\x00\x21\xF9\x04\x01\x00\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3B");
    exit;
}

/*
 * Handler for exceptions
 *
 * @param object
 * @return Exception
 */
function exceptionHandler($exception)
{
    /** @var $exception ErrorException|Exception */

    if (!headers_sent()) {
        if (!class_exists('HTTP', false)) {
            require_once('includes/classes/HTTP.class.php');
        }

        HTTP::sendHeader('HTTP/1.1 503 Service Unavailable');
    }

    if (method_exists($exception, 'getSeverity')) {
        $errno  = $exception->getSeverity();
    } else {
        $errno  = E_USER_ERROR;
    }

    $errorType = array(
        E_ERROR             => 'ERROR',
        E_WARNING           => 'WARNING',
        E_PARSE             => 'PARSING ERROR',
        E_NOTICE            => 'NOTICE',
        E_CORE_ERROR        => 'CORE ERROR',
        E_CORE_WARNING      => 'CORE WARNING',
        E_COMPILE_ERROR     => 'COMPILE ERROR',
        E_COMPILE_WARNING   => 'COMPILE WARNING',
        E_USER_ERROR        => 'USER ERROR',
        E_USER_WARNING      => 'USER WARNING',
        E_USER_NOTICE       => 'USER NOTICE',
        E_RECOVERABLE_ERROR => 'RECOVERABLE ERROR',
        E_DEPRECATED        => 'DEPRECATED ERROR',
        E_USER_DEPRECATED   => 'USER DEPRECATED',
    );

    $errorName = $errorType[$errno] ?? ('UNKNOWN ERROR (' . $errno . ')');

    if (file_exists(ROOT_PATH . 'install/VERSION')) {
        $VERSION    = file_get_contents(ROOT_PATH . 'install/VERSION') . ' (FILE)';
    } else {
        $VERSION    = 'UNKNOWN';
    }
    $gameName   = '-';

    if (MODE !== 'INSTALL') {
        try {
            $config     = Config::get();
            $gameName   = $config->game_name;
            $VERSION    = $config->VERSION;
        } catch (ErrorException $e) {
        }
    }


    $DIR        = MODE == 'INSTALL' ? '..' : '.';
    ob_start();
    echo '<!DOCTYPE html>
<!--[if lt IE 7 ]> <html lang="de" class="no-js ie6"> <![endif]-->
<!--[if IE 7 ]>    <html lang="de" class="no-js ie7"> <![endif]-->
<!--[if IE 8 ]>    <html lang="de" class="no-js ie8"> <![endif]-->
<!--[if IE 9 ]>    <html lang="de" class="no-js ie9"> <![endif]-->
<!--[if (gt IE 9)|!(IE)]><!--> <html lang="de" class="no-js"> <!--<![endif]-->
<head>
    <title>' . $gameName . ' - Error</title>
    <meta http-equiv="content-type" content="text/html; charset=UTF-8">
    <link rel="stylesheet" type="text/css" href="' . $DIR . '/styles/resource/css/base/boilerplate.css?v=' . $VERSION . '">
    <link rel="stylesheet" type="text/css" href="' . $DIR . '/styles/resource/css/ingame/main.css?v=' . $VERSION . '">
    <link rel="stylesheet" type="text/css" href="' . $DIR . '/styles/resource/css/base/jquery.css?v=' . $VERSION . '">
    <link rel="stylesheet" type="text/css" href="' . $DIR . '/styles/theme/gow/formate.css?v=' . $VERSION . '">
    <link rel="shortcut icon" href="./favicon.ico" type="image/x-icon">
    <script type="text/javascript">
    var ServerTimezoneOffset = -3600;
    var serverTime  = new Date(2012, 2, 12, 14, 43, 36);
    var startTime   = serverTime.getTime();
    var localTime   = serverTime;
    var localTS     = startTime;
    var Gamename    = document.title;
    var Ready       = "Fertig";
    var Skin        = "' . $DIR . '/styles/theme/gow/";
    var Lang        = "de";
    var head_info   = "Information";
    var auth        = 3;
    var days        = ["So","Mo","Di","Mi","Do","Fr","Sa"]
    var months      = ["Jan","Feb","Mar","Apr","Mai","Jun","Jul","Aug","Sep","Okt","Nov","Dez"] ;
    var tdformat    = "[M] [D] [d] [H]:[i]:[s]";
    var queryString = "";
    var relativeTime = Math.floor(Date.now() / 1000);

    setInterval(function() {
    if(relativeTime < Math.floor(Date.now() / 1000)) {
        serverTime.setSeconds(serverTime.getSeconds()+1);
        relativeTime++;
    }
    }, 1);
    </script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/jquery.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/jquery.ui.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/jquery.cookie.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/jquery.fancybox.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/jquery.validationEngine.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/base/tooltip.js?v=2123"></script>
    <script type="text/javascript" src="' . $DIR . '/scripts/game/base.js?v=2123"></script>
</head>
<body id="overview" class="full">
<table class="table table-striped text-white fs-12">
    <tr>
        <th>Unknown error</th>
    </tr>
    <tr>
        <td class="left">
            <b>Message: </b>' . $exception->getMessage() . '<br>
            <b>File: </b>' . $exception->getFile() . '<br>
            <b>Line: </b>' . $exception->getLine() . '<br>
            <b>URL: </b>' . PROTOCOL . HTTP_HOST . $_SERVER['REQUEST_URI'] . '<br>
            <b>PHP-Version: </b>' . PHP_VERSION . '<br>
            <b>PHP-API: </b>' . php_sapi_name() . '<br>
            <b>2Moons Version: </b>' . $VERSION . '<br>
            <b>Debug Backtrace:</b><br>' . makebr(htmlspecialchars($exception->getTraceAsString())) . '
        </td>
    </tr>
</table>
</body>
</html>';

    echo str_replace(array('\\', ROOT_PATH, substr(ROOT_PATH, 0, 15)), array('/', '/', 'FILEPATH '), ob_get_clean());

    $errorText = date("[d-M-Y H:i:s]", TIMESTAMP) . ' ' . $errorName . ': "' . strip_tags($exception->getMessage()) . "\"\r\n";
    $errorText  .= 'File: ' . $exception->getFile() . ' | Line: ' . $exception->getLine() . "\r\n";
    $errorText  .= 'URL: ' . PROTOCOL . HTTP_HOST . $_SERVER['REQUEST_URI'] . ' | Version: ' . $VERSION . "\r\n";
    $errorText  .= "Stack trace:\r\n";
    $errorText  .= str_replace(ROOT_PATH, '/', htmlspecialchars(str_replace('\\', '/', $exception->getTraceAsString()))) . "\r\n";

    if (is_writable('includes/error.log')) {
        file_put_contents('includes/error.log', $errorText, FILE_APPEND);
    }

    /* Debug via Support Ticket */
    global $USER;
    if (isset($USER) && is_array($USER)) {
        $ErrSource = $USER['id'] ?? 1;
        $ErrName = $USER['username'] ?? 'System';
    } else {
        $ErrSource = 1;
        $ErrName = 'System';
    }
    require 'includes/classes/class.SupportTickets.php';
    $ticketObj  = new SupportTickets;
    $ticketID = $ticketObj->createTicket($ErrSource, '1', $errorName);
    $ticketObj->createAnswer($ticketID, $ErrSource, $ErrName, $errorName, $errorText, 0);
}
/*
 *
 * @throws ErrorException
 *
 * @return bool If its an hidden error.
 *
 */
function errorHandler($errno, $errstr, $errfile, $errline)
{
    if (!($errno & error_reporting())) {
        return false;
    }

    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
}