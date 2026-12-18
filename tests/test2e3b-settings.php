<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
error_reporting(E_ALL);
require 'includes/classes/security/SettingsInput.class.php';

function ok(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'OK: ' . $label . "\n";
}

$langs = ['de' => 'Deutsch', 'en' => 'English'];
$themes = ['gow' => 'Galaxy of Wars', 'nova' => 'Nova'];
$post = [
    'timezone' => 'Europe/Berlin',
    'language' => 'en',
    'user_theme' => 'nova',
    'planetSort' => '2',
    'planetOrder' => '1',
    'spycount' => '4294967295',
    'fleetactions' => '99',
    'queueMessages' => '1',
    'galaxySpy' => '1',
];
$read = static fn(array $p, bool $theme = true): ?array =>
    SettingsInput::read($p, $langs, $themes, 'de', 'gow', $theme);

$settings = $read($post);
ok($settings !== null, 'Valid settings accepted');
ok($settings['timezone'] === 'Europe/Berlin' && $settings['language'] === 'en'
    && $settings['theme'] === 'nova', 'Allowed timezone, language and theme retained');
ok($settings['planetSort'] === 2 && $settings['planetOrder'] === 1, 'Sort values are integers');
ok($settings['spycount'] === 4294967295 && $settings['fleetactions'] === 99, 'Maximum valid numeric values retained');
ok($settings['queueMessages'] === 1 && $settings['galaxySpy'] === 1
    && $settings['galaxyMessage'] === 0 && $settings['adminprotection'] === 0
    && $settings['vacation'] === 0, 'Checkboxes normalized; missing flags are off');

foreach ([
    'timezone' => ['x', ['Europe/Berlin'], null],
    'language' => ['unknown', ['de'], null],
    'user_theme' => ['../outside', ['gow'], null],
    'planetSort' => ['3', '-1', ['1'], '1.0'],
    'planetOrder' => ['2', '1e0', ['1']],
    'spycount' => ['0', '-1', '4294967296', '1e2', '1.5', ['1'], '99999999999999999999'],
    'fleetactions' => ['0', '100', '2abc', ['3']],
    'queueMessages' => ['2', ['1'], null],
    'adminprotection' => ['3', ['1'], null],
    'vacation' => ['yes', ['1'], null],
] as $field => $badValues) {
    foreach ($badValues as $bad) {
        $invalid = $post;
        $invalid[$field] = $bad;
        ok($read($invalid) === null, 'Rejected invalid ' . $field);
    }
}
foreach (['timezone', 'planetSort', 'planetOrder', 'spycount', 'fleetactions'] as $required) {
    $missing = $post;
    unset($missing[$required]);
    ok($read($missing) === null, 'Missing ' . $required . ' rejected');
}

$fixedTheme = $post;
$fixedTheme['user_theme'] = '../outside';
ok($read($fixedTheme, false)['theme'] === 'gow', 'Disabled theme change preserves existing theme');
$oneLanguage = $post;
unset($oneLanguage['language']);
ok($read($oneLanguage)['language'] === 'de', 'Omitted language preserves current language');
$minimum = $post;
$minimum['spycount'] = '001';
$minimum['fleetactions'] = '1';
ok($read($minimum)['spycount'] === 1 && $read($minimum)['fleetactions'] === 1, 'Minimum values and leading zeros handled');

$_GET = ['planetSort' => '999', 'adminprotection' => '1'];
$_COOKIE = ['planetOrder' => '3'];
ok($read($post)['planetSort'] === 2 && $read($post)['adminprotection'] === 0, 'GET and cookies not used by parser');
echo "TEST 2E3B SETTINGS PASSED\n";
