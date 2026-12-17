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
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 * @https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */

define('MODE', 'INSTALL');
define('ROOT_PATH', str_replace('\\', '/', dirname(dirname(__FILE__))) . '/');
set_include_path(ROOT_PATH);
chdir(ROOT_PATH);

require 'includes/common.php';
$THEME->setUserTheme('gow');
$LNG = new Language;
$LNG->getUserAgentLanguage();
$LNG->includeData(array('L18N', 'INGAME', 'INSTALL', 'CUSTOM'));

$mode = HTTP::_GP('mode', '');

$template = new template();
$template->setCaching(false);
$template->assign(array(
    'lang'       => $LNG->getLanguage(),
    'Selector'   => $LNG->getAllowedLangs(false),
    'title'      => $LNG['title_install'] . ' &bull; 2Moons',
    'header'     => $LNG['menu_install'],
    'canUpgrade' => file_exists('includes/config.php') && filesize('includes/config.php') !== 0
));

$enableInstallToolFile = 'includes/ENABLE_INSTALL_TOOL';
$quickStartFile        = 'includes/FIRST_INSTALL';
// If include/FIRST_INSTALL is present and can be deleted, automatically create include/ENABLE_INSTALL_TOOL
if (is_file($quickStartFile) && is_writeable($quickStartFile) && unlink($quickStartFile)) {
    @touch($enableInstallToolFile);
}
// Only allow Install Tool access if the file "include/ENABLE_INSTALL_TOOL" is found
if (is_file($enableInstallToolFile) && (time() - filemtime($enableInstallToolFile) > 3600)) {
    $content      = file_get_contents($enableInstallToolFile);
    $verifyString = 'KEEP_FILE';
    if (trim($content) !== $verifyString) {
        // Delete the file if it is older than 3600s (1 hour)
        unlink($enableInstallToolFile);
    }
}
if (!is_file($enableInstallToolFile)) {

    switch ($mode) {
        case 'upgrade':
            $message = $LNG->getTemplate('locked_upgrade');
        break;
        default:
            $message = $LNG->getTemplate('locked_install');
        break;
    }
    $template->message($message, false, 0, true);
    exit;
}
$language = HTTP::_GP('lang', '');

if (!empty($language) && in_array($language, $LNG->getAllowedLangs())) {
    setcookie('lang', $language);
}

/** Read the real installed version. A failed read is not a version-zero database. */
function readInstallerDbVersion(): int
{
    $version = Database::get()->selectSingle('SELECT dbVersion FROM %%SYSTEM%%;', array(), 'dbVersion');
    $number = filter_var($version, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
    if ($version === false || $version === null || $number === false) {
        throw new RuntimeException('Cannot determine installed database version.');
    }
    return $number;
}

/** Build one ordered, complete migration plan for preview and execution. */
function getInstallerMigrationPlan(int $current, int $target, ?string $directory = null): array
{
    if ($current < 0 || $current > $target) {
        throw new RuntimeException('Unsupported installed database version.');
    }
    if ($current === $target) {
        return array();
    }
    $directory = $directory ?? ROOT_PATH . 'install/migrations/';
    $plan = array();
    foreach (new DirectoryIterator($directory) as $file) {
        if (!$file->isFile() || !preg_match('/^migration_([1-9][0-9]*)\.(sql|php)$/D', $file->getFilename(), $match)) {
            continue;
        }
        $number = (int) $match[1];
        if ($number <= $current || $number > $target) {
            continue;
        }
        if ($match[2] !== 'sql') {
            throw new RuntimeException('PHP migration requires explicit implementation: ' . $file->getFilename());
        }
        $sql = file_get_contents($file->getPathname());
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Cannot read migration: ' . $file->getFilename());
        }
        $plan[$number] = array('path' => $file->getPathname(), 'sql' => $sql);
    }
    for ($number = $current + 1; $number <= $target; ++$number) {
        if (!isset($plan[$number])) {
            throw new RuntimeException('Missing migration_' . $number . '.sql. Upgrade cancelled.');
        }
    }
    ksort($plan, SORT_NUMERIC);
    return $plan;
}

switch ($mode) {
    case 'upgrade':
        $dbVersion = readInstallerDbVersion();
        $fileList = getInstallerMigrationPlan($dbVersion, DB_VERSION_REQUIRED);
        $updates = array();

        foreach ($fileList as $migration) {
            $updates[$migration['path']] = makebr(str_replace('%PREFIX%', DB_PREFIX, $migration['sql']));
        }

        $template->assign_vars(array(
            'file_revision' => DB_VERSION_REQUIRED,
            'sql_revision'  => $dbVersion,
            'updates'       => $updates,
            'header'        => $LNG['menu_upgrade']
        ));
        $template->show('ins_update.tpl');
        break;

    case 'doupgrade':
        // Serialize installer upgrades. The game must be in maintenance mode.
        $upgradeLock = fopen($enableInstallToolFile, 'r');
        if ($upgradeLock === false) {
            throw new RuntimeException('Cannot open installer activation file.');
        }
        try {
            if (!flock($upgradeLock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another installer upgrade is running.');
            }

            $db = Database::get();
            $dbVersion = readInstallerDbVersion();
            $fileList = getInstallerMigrationPlan($dbVersion, DB_VERSION_REQUIRED);
            $revision = $dbVersion;

            if ($fileList !== array()) {
                // Validate the entire migration plan before creating the backup.
                $sqlTableRaw = $db->nativeQuery('SHOW TABLE STATUS;');
                $dbTables = array();
                foreach ($sqlTableRaw as $table) {
                    if (str_starts_with($table['Name'], DB_PREFIX)) {
                        $dbTables[] = $table['Name'];
                    }
                }
                if ($dbTables === array()) {
                    throw new RuntimeException('No tables found for backup.');
                }

                $fileName = '2MoonsBackup_' . date('Y_m_d_H_i_s', TIMESTAMP)
                    . '_' . bin2hex(random_bytes(6)) . '.sql';
                $filePath = ROOT_PATH . 'includes/backups/' . $fileName;
                require_once ROOT_PATH . 'includes/classes/SQLDumper.class.php';
                $dump = new SQLDumper();
                if (!$dump->dumpTablesToFile($dbTables, $filePath)) {
                    throw new RuntimeException('Backup failed. Upgrade cancelled.');
                }

                $activeMigration = 'database version update';
                try {
                    foreach ($fileList as $number => $migration) {
                        $activeMigration = basename($migration['path']);
                        $sql = str_replace('%PREFIX%', DB_PREFIX, $migration['sql']);
                        // Run the trusted SQL file as a batch and consume every result.
                        // An error in a later statement must abort the upgrade too.
                        $statement = $db->getHandle()->query($sql);
                        if ($statement === false) {
                            throw new RuntimeException('Migration execution failed.');
                        }
                        while ($statement->nextRowset()) {
                            // Consume all statement results, including delayed SQL errors.
                        }
                        $statement->closeCursor();
                        unset($statement);
                        $revision = $number;
                    }

                    $activeMigration = 'database version update';
                    if ($revision !== DB_VERSION_REQUIRED || !$db->update(
                        'UPDATE %%SYSTEM%% SET dbVersion = :version;',
                        array(':version' => $revision)
                    ) || readInstallerDbVersion() !== $revision) {
                        throw new RuntimeException('Cannot confirm new database version.');
                    }
                } catch (Throwable $upgradeError) {
                    // Release any remaining statement before restoring on the same connection.
                    if (isset($statement)) {
                        try {
                            $statement->closeCursor();
                        } catch (Throwable $cursorError) {
                            // The restore attempt below will report connection failures.
                        }
                        unset($statement);
                    }
                    error_log('Installer upgrade failed in ' . $activeMigration . ': ' . $upgradeError->getMessage());
                    try {
                        if (!$dump->restoreDatabase($filePath) || readInstallerDbVersion() !== $dbVersion) {
                            throw new RuntimeException('Backup restore could not be verified.');
                        }
                    } catch (Throwable $restoreError) {
                        error_log('Installer backup restore failed: ' . $restoreError->getMessage());
                        throw new RuntimeException('Upgrade and automatic restore failed. Keep the game offline. Backup: ' . $fileName, 0, $restoreError);
                    }
                    throw new RuntimeException('Upgrade failed in ' . $activeMigration . '. Backup restored; database version verified. Keep the game offline until checked. Backup: ' . $fileName, 0, $upgradeError);
                }

                ClearCache();
            }

            $template->assign_vars(array(
                'update'   => $fileList !== array(),
                'revision' => $revision,
                'header'   => $LNG['menu_upgrade'],
            ));
            $template->show('ins_doupdate.tpl');
            unlink($enableInstallToolFile);
        } finally {
            fclose($upgradeLock);
        }
        break;
    case 'install':
        $step = HTTP::_GP('step', 0);
        $directories = array('cache/', 'cache/templates/', 'cache/sessions/', 'includes/');

        // Recheck write permissions before later installation steps.
        // Hiding the Continue button alone does not prevent direct requests.
        if ($step >= 3 && $step <= 8) {
            clearstatcache();
            foreach ($directories as $dir) {
                $path = ROOT_PATH . $dir;
                if (!is_dir($path) || !is_writable($path)) {
                    HTTP::redirectTo('index.php?mode=install&step=2');
                    exit;
                }
            }

            // The configuration file must be writable until it has been created.
            if ($step <= 4) {
                $configPath = ROOT_PATH . 'includes/config.php';
                if (!is_file($configPath) || !is_writable($configPath)) {
                    HTTP::redirectTo('index.php?mode=install&step=2');
                    exit;
                }
            }
        }

        switch ($step) {
            case 1:
                if (isset($_POST['post'])) {
                    if (isset($_POST['accept'])) {
                        HTTP::redirectTo('index.php?mode=install&step=2');
                    }
                    else {
                        $template->assign(array(
                            'accept' => false,
                        ));
                    }
                }
                $template->show('ins_license.tpl');
                break;
            case 2:
                $error = $permissionError = false;

                if (version_compare(PHP_VERSION, "8.5.0", ">="))
                {
                    $PHP = "<span class=\"text-success\">" . $LNG['reg_yes'] . ", v" . PHP_VERSION . "</span>";
                }
                else
                {
                    $PHP   = "<span class=\"text-danger\">" . $LNG['reg_no'] . ", v" . PHP_VERSION . "</span>";
                    $error = true;
                }

                if (class_exists('PDO') && in_array('mysql', PDO::getAvailableDrivers()))
                {
                    $pdo = "<span class=\"text-success\">" . $LNG['reg_yes'] . "</span>";
                }
                else
                {
                    $pdo   = "<span class=\"text-danger\">" . $LNG['reg_no'] . "</span>";
                    $error = true;
                }

                if (function_exists('json_encode'))
                {
                    $json = "<span class=\"text-success\">" . $LNG['reg_yes'] . "</span>";
                }
                else
                {
                    $json  = "<span class=\"text-danger\">" . $LNG['reg_no'] . "</span>";
                    $error = true;
                }

                if (function_exists('ini_set'))
                {
                    $iniset = "<span class=\"text-success\">" . $LNG['reg_yes'] . "</span>";
                }
                else
                {
                    $iniset = "<span class=\"text-danger\">" . $LNG['reg_no'] . "</span>";
                    $error  = true;
                }

                if (!ini_get('register_globals'))
                {
                    $global = "<span class=\"text-success\">" . $LNG['reg_yes'] . "</span>";
                }
                else
                {
                    $global = "<span class=\"text-danger\">" . $LNG['reg_no'] . "</span>";
                    $error  = true;
                }

                if (!extension_loaded('gd'))
                {
                    $gdlib = "<span class=\"text-danger\">" . $LNG['reg_no'] . "</span>";
                }
                else
                {
                    $gdVerion = '0.0.0';
                    if (function_exists('gd_info')) {
                        $temp  = gd_info();
                        $match = array();
                        if (preg_match('!([0-9]+\.[0-9]+(?:\.[0-9]+)?)!', $temp['GD Version'], $match)) {
                            if (preg_match('/^[0-9]+\.[0-9]+$/', $match[1])) {
                                $match[1] .= '.0';
                            }
                            $gdVerion = $match[1];
                        }
                    }
                    $gdlib = "<span class=\"text-success\">" . $LNG['reg_yes'] . ", v" . $gdVerion . "</span>";
                }

                clearstatcache();

                $configPath = ROOT_PATH . 'includes/config.php';
                if (is_file($configPath) || (!file_exists($configPath) && @touch($configPath)))
                {

                    if (is_writable($configPath))
                    {
                        $chmod = "<span class=\"text-success\"> - " . $LNG['reg_writable'] . "</span>";
                    }
                    else
                    {
                        $chmod = " - <span class=\"text-danger\">" . $LNG['reg_not_writable'] . "</span>";
                        $error = true;
                        $permissionError = true;
                    }

                    $config = "<tr><td class=\"transparent left\"><p>" . sprintf($LNG['reg_file'], 'includes/config.php') . "</p></td><td class=\"transparent\"><span class=\"text-success\">" . $LNG['reg_found'] . "</span>" . $chmod . "</td></tr>";
                }
                else
                {
                    $config = "<tr><td class=\"transparent left\"><p>" . sprintf($LNG['reg_file'], 'includes/config.php') . "</p></td><td class=\"transparent\"><span class=\"text-danger\">" . $LNG['reg_not_found'] . "</span></td></tr>";
                    $error  = true;
                    $permissionError = true;
                }

                $dirs = "";

                foreach ($directories as $dir)
                {
                    $path = ROOT_PATH . $dir;

                    if (is_dir($path) || @mkdir($path, 0755, true))
                    {
                        if (is_writable($path))
                        {
                            $chmod = "<span class=\"text-success\"> - " . $LNG['reg_writable'] . "</span>";
                        }
                        else
                        {
                            $chmod = " - <span class=\"text-danger\">" . $LNG['reg_not_writable'] . "</span>";
                            $error = true;
                            $permissionError = true;
                        }

                        $dirs .= "<tr><td class=\"transparent left\"><p>" .
                            sprintf($LNG['reg_dir'], $dir) .
                            "</p></td><td class=\"transparent\"><span class=\"text-success\">" .
                            $LNG['reg_found'] . "</span>" . $chmod . "</td></tr>";
                    }
                    else
                    {
                        $dirs .= "<tr><td class=\"transparent left\"><p>" .
                            sprintf($LNG['reg_dir'], $dir) .
                            "</p></td><td class=\"transparent\"><span class=\"text-danger\">" .
                            $LNG['reg_not_found'] . "</span></td></tr>";

                        $error = true;
                        $permissionError = true;
                    }
                }

                if ($error == false)
                {
                    $done = '
                    <tr class="noborder"><td colspan="2" class="transparent">
                        <a class="btn btn-primary text-white w-100 my-2 p-1" href="index.php?mode=install&step=3">
                            ' . $LNG['continue'] . '
                        </a>
                    </td>
                    </tr>';
                }
                else
                {
                    $done = '';
                }

                $template->assign(array(
                    'dir'    => $dirs,
                    'json'   => $json,
                    'done'   => $done,
                    'config' => $config,
                    'gdlib'  => $gdlib,
                    'PHP'    => $PHP,
                    'pdo'    => $pdo,
                    'permissionError' => $permissionError,
                    'iniset' => $iniset,
                    'global' => $global
                ));

                $template->show('ins_req.tpl');
                break;
            case 3:

          $template->assign(array(
              'host'     => getenv('DB_HOST'),
              'user'     => getenv('DB_USER'),
              'dbname'   => getenv('DB_NAME'),
          ));

                $template->show('ins_form.tpl');

                break;
            case 4:
                $host   = HTTP::_GP('host', '');
                $port   = HTTP::_GP('port', 3306);
                $user   = HTTP::_GP('user', '', true);
                $userpw = $_POST['passwort'] ?? '';
                if (!is_string($userpw)) {
                    throw new RuntimeException('Invalid database password input.');
                }
                $dbname = HTTP::_GP('dbname', '', true);
                $prefix = HTTP::_GP('prefix', 'uni1_');

                $template->assign(array(
                    'host'   => $host,
                    'port'   => $port,
                    'user'   => $user,
                    'dbname' => $dbname,
                    'prefix' => $prefix,
                ));

                if (empty($dbname)) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_db_no_dbname'],));

                    $template->show('ins_step4.tpl');
                    exit;
                }

                if ($prefix !== 'uni1_') {
                    $template->assign([
                        'class' => 'fatalerror',
                        'message' => 'SteamNova Test 1 requires table prefix uni1_.',
                    ]);
                    $template->show('ins_step4.tpl');
                    exit;
                }

                if (strlen($prefix) > 36) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_db_too_long'],
                    ));

                    $template->show('ins_step4.tpl');
                    exit;
                }

                if (strspn($prefix, '-./\\') !== 0) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_prefix_invalid'],
                    ));

                    $template->show('ins_step4.tpl');

                    exit;
                }

                if (preg_match('!^[0-9]!', $prefix) !== 0) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_prefix_invalid'],
                    ));

                    $template->show('ins_step4.tpl');
                    exit;
                }

                if (is_file(ROOT_PATH . "includes/config.php") && filesize(ROOT_PATH . "includes/config.php") != 0) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_config_exists'],
                    ));

                    $template->show('ins_step4.tpl');

                    exit;
                }
                @touch(ROOT_PATH . "includes/config.php");
                if (!is_writable(ROOT_PATH . "includes/config.php")) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_conf_op_fail'],
                    ));

                    $template->show('ins_step4.tpl');
                    exit;
                }
                $database                 = array();
                $database['host']         = $host;
                $database['port']         = $port;
                $database['user']         = $user;
                $database['userpw']       = $userpw;
                $database['databasename'] = $dbname;
                $database['tableprefix']  = $prefix;
                $blowfish = bin2hex(random_bytes(11));
                // Generate valid PHP literals, including passwords containing quotes or backslashes.
                $configSource = "<?php\n\n" . '$database = ' . var_export($database, true) . ";\n"
                    . '$salt = ' . var_export($blowfish, true) . ";\n";
                if (file_put_contents(ROOT_PATH . 'includes/config.php', $configSource, LOCK_EX) === false) {
                    throw new RuntimeException('Cannot write database configuration.');
                }
                try {
                    Database::get();
                }
                catch (Exception $e) {

                    $template->assign(array(
                        'class'   => 'fatalerror',
                        'message' => $LNG['step2_db_con_fail'] . '</p><p>' . $e->getMessage(),
                    ));

                    $template->show('ins_step4.tpl');

                    unlink(ROOT_PATH . 'includes/config.php');
                    exit;
                }
                @touch(ROOT_PATH . "includes/error.log");

                $template->assign(array(
                    'class'   => 'noerror',
                    'message' => $LNG['step2_db_done'],
                ));

                $template->show('ins_step4.tpl');
                exit;
                break;
            case 5:
                $template->show('ins_step5.tpl');
                break;
            case 6:
                $db = Database::get();
                $installSQL = file_get_contents(ROOT_PATH . 'install/install.sql');
                $installVersion = trim(file_get_contents(ROOT_PATH . 'install/VERSION'));
                $installRevision = 0;
                try {
                    if ($installSQL === false || trim($installSQL) === '' || $installVersion === '') {
                        throw new RuntimeException('Installation files missing or empty.');
                    }
                    if (DB_PREFIX !== 'uni1_') {
                        throw new RuntimeException('Test 1 requires prefix uni1_.');
                    }
                    if ($db->getHandle()->query('SHOW TABLES')->fetchColumn() !== false) {
                        throw new RuntimeException('Test 1 requires a completely empty database. No existing tables were changed.');
                    }
                    $sql = str_replace(
                        ['%PREFIX%', '%VERSION%', '%REVISION%', '%DB_VERSION%'],
                        [DB_PREFIX, $installVersion, $installRevision, DB_VERSION_REQUIRED],
                        $installSQL
                    );
                    $statement = $db->getHandle()->query($sql);
                    if ($statement === false) {
                        throw new RuntimeException('SQL installation failed.');
                    }
                    while ($statement->nextRowset()) {
                        // Consume every SQL result to detect errors in later statements.
                    }
                    $statement->closeCursor();
                    unset($statement);
                    if (readInstallerDbVersion() !== DB_VERSION_REQUIRED) {
                        throw new RuntimeException('Cannot confirm installed database version.');
                    }

                    $config = Config::get(Universe::current());
                    $config->timezone           = @date_default_timezone_get();
                    $config->lang               = $LNG->getLanguage();
                    $config->OverviewNewsText   = $LNG['sql_welcome'] . $installVersion;
                    $config->uni_name           = $LNG['fcm_universe'] . ' ' . Universe::current();
                    $config->close_reason       = $LNG['sql_close_reason'];
                    $config->moduls             = implode(';', array_fill(0, MODULE_AMOUNT, 1));

                    unset($installSQL, $installRevision, $installVersion);

                    $config->save();

                    HTTP::redirectTo('index.php?mode=install&step=7');
                }
                catch (Throwable $e) {
                    require 'includes/config.php';
                    error_log('Fresh installation failed: ' . $e->getMessage());
                    $error = 'Installation failed. Check includes/error.log. Do not retry on a partially installed database.';
                    $template->assign(array(
                        'host'    => $database['host'],
                        'port'    => $database['port'],
                        'user'    => $database['user'],
                        'dbname'  => $database['databasename'],
                        'prefix'  => $database['tableprefix'],
                        'class'   => 'fatalerror',
                        'message' => $LNG['step3_db_error'] . '</p><p>' . $error,
                    ));
                    $template->show('ins_step4.tpl');
                    exit;
                }
                break;
            case 7:
                require_once ROOT_PATH . 'includes/classes/security/CsrfService.class.php';

        $template->assign(array(
            'name'     => getenv('ADMIN_NAME'),
            'mail'     => getenv('ADMIN_MAIL'),
            'csrfToken' => CsrfService::issue('install-admin'),
        ));

                $template->show('ins_acc.tpl');
                break;
            case 8:
                $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
                require_once ROOT_PATH . 'includes/classes/security/CsrfService.class.php';
                $password = PasswordService::readPost('password');
                $password2 = PasswordService::readPost('password2');
                $mail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
                // Load installation configuration.
                require 'includes/config.php';
                require 'includes/vars.php';

                $validCsrf = CsrfService::checkPost('install-admin');
                $passwordError = PasswordService::validateNew($password);
                if (!$validCsrf || !PlayerUtil::isNameValid($username) || !PlayerUtil::isMailValid($mail) || strlen($mail) > 64 || $passwordError !== null || $password !== $password2) {
                    $de = $LNG->getLanguage() === 'de';
                    $message = $de ? 'Ungültige Eingabe. Bitte Angaben prüfen.' : 'Invalid input. Please check your entries.';
                    if ($validCsrf && $passwordError !== null) {
                        $message = $de ? 'Das Passwort muss 15 bis 128 Zeichen lang sein.' : 'The password must contain 15 to 128 characters.';
                    } elseif ($validCsrf && $password !== $password2) {
                        $message = $de ? 'Die Passwörter stimmen nicht überein.' : 'The passwords do not match.';
                    }
                    $template->assign(array(
                        'message'   => $message,
                        'username'  => $username,
                        'mail'      => $mail,
                    ));
                    $template->show('ins_step8error.tpl');
                    exit;
                }

                $hashPassword = PasswordService::hashNew($password);
                list($userId, $planetId) = Database::get()->transaction(static function (Database $db) use ($username,$hashPassword,$mail,$LNG) {
                    $db->selectSingle('SELECT uni FROM %%CONFIG%% WHERE uni=:uni FOR UPDATE', [':uni'=>ROOT_UNI]);
                    if ($db->selectSingle('SELECT id FROM %%USERS%% LIMIT 1')) { throw new RuntimeException('Administrator setup requires an empty user table.'); }
                    return PlayerUtil::createPlayer(Universe::current(), $username, $hashPassword, $mail, $LNG->getLanguage(), 1, 1, 2, NULL, AUTH_ADM);
                });

                $session = Session::load();
                $session->authenticate((int) $userId, (int) $planetId);
                $session->elevateAdmin();

                @unlink($enableInstallToolFile);
                $template->show('ins_step8.tpl');
                break;
        }
        break;
    default:
        $template->assign(array(
            'intro_text'    => $LNG['intro_text'],
            'intro_welcome' => $LNG['intro_welcome'],
            'intro_install' => $LNG['intro_install'],
        ));
        $template->show('ins_intro.tpl');
        break;
}