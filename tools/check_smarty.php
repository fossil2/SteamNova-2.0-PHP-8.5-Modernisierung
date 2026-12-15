<?php

require_once 'vendor/autoload.php';

if (is_file('includes/GeneralFunctions.php')) {
    require_once 'includes/GeneralFunctions.php';
} else {
    require_once 'includes/classes/GeneralFunctions.php';
}

require_once 'includes/smarty_plugins/modifier.number_format.php';
require_once 'includes/smarty_plugins/modifier.json.php';
require_once 'includes/smarty_plugins/modifier.time.php';
require_once 'includes/smarty_plugins/modifier.auto_version.php';

$smarty = new \Smarty\Smarty();

$smarty->setCaching(\Smarty\Smarty::CACHING_OFF);
$smarty->setForceCompile(true);
$smarty->setCompileCheck(true);
$smarty->setMergeCompiledIncludes(true);

$compileDir = sys_get_temp_dir() . '/steamnova-smarty-check-' . bin2hex(random_bytes(6));
mkdir($compileDir, 0700);

$smarty->setCompileDir($compileDir);

$plugins = [
    'number' => 'smarty_modifier_number_format',
    'json' => 'smarty_modifier_json',
    'time' => 'smarty_modifier_time',
    'auto_version' => 'smarty_modifier_auto_version',
    'sprintf' => 'sprintf',
    'isModuleAvailable' => 'isModuleAvailable',
    'pretty_fly_time' => 'pretty_fly_time',
    'pretty_time' => 'pretty_time',
    'shortly_number' => 'shortly_number',
    'allowedTo' => 'allowedTo',
    'abs' => 'abs',
    'floatval' => 'floatval',
    'array_filter' => 'array_filter',
    'array_sum' => 'array_sum',
    'min' => 'min',
    'date' => 'date',
    'ucwords' => 'ucwords',
    'json_decode' => 'json_decode',
    'is_numeric' => 'is_numeric',
    'php_time' => 'time',
    'range' => 'range',
];

foreach ($plugins as $name => $callback) {
    $smarty->registerPlugin('modifier', $name, $callback);
}

$directories = [
    'login',
    'adm',
    'install',
    'theme/gow',
];

$total = 0;

foreach ($directories as $directory) {
    echo "\n========================================\n";
    echo "PRUEFE: $directory\n";
    echo "========================================\n";

    $smarty->setTemplateDir(
        'styles/templates/' . $directory . '/'
    );

    try {
        $count = $smarty->compileAllTemplates('.tpl', true);
        $total += $count;

        echo "\nKompiliert: $count\n";
    } catch (Throwable $e) {
        echo "\nFEHLER: " . $e->getMessage() . "\n";
    }
}

echo "\n========================================\n";
echo "Insgesamt kompiliert: $total\n";
echo "Pruefung beendet.\n";
echo "========================================\n";

