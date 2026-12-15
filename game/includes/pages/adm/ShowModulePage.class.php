<?php

/**
 * SteamNova 2.0
 * Module Management – PHP 8.5
 * @https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */

class ShowModulePage extends AbstractAdminPage
{
    public function __construct()
    {
        parent::__construct();
    }

    public function show()
    {
        global $LNG;

        $config = Config::get(Universe::getEmulated());
        $module = (string) $config->moduls;

        $module = $module === '' ? [] : explode(';', $module);

        $Modules = [];

        // Verfügbare Module aufbauen
        for ($ID = 0; $ID < MODULE_AMOUNT; $ID++) {

            if (!isset($LNG['modul_'.$ID])) {
                continue;
            }

            $Modules[$ID] = [
                'id'    => $ID,
                'name'  => $LNG['modul_'.$ID],
                'state' => (int) ($module[$ID] ?? 1),
            ];
        }

        // Nach Namen sortieren, Modul-IDs erhalten
        uasort($Modules, static function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        $this->assign([
            'Modules' => $Modules,
        ]);

        $this->display('page.modules.default.tpl');
    }

    public function change()
    {
        global $LNG;

        $type = HTTP::_GP('type', '');
        $id   = HTTP::_GP('id', '');

        // Modul-ID und Aktion validieren
        if (
            (!is_string($id) && !is_int($id))
            || !ctype_digit((string) $id)
            || (int) $id >= MODULE_AMOUNT
            || !in_array($type, ['activate', 'deaktivate'], true)
        ) {
            $this->printMessage(
                $LNG['mod_invalid_request'] ?? 'Invalid module or action.',
                [[
                    'url'   => 'admin.php?page=module&mode=show',
                    'label' => $LNG['uvs_back'],
                ]]
            );

            return;
        }

        $id = (int) $id;

        $config = Config::get(Universe::getEmulated());

        $module = (string) $config->moduls;
        $module = $module === '' ? [] : explode(';', $module);

        // Fehlende Module ergänzen, bestehende Zustände erhalten
        $module = array_pad($module, MODULE_AMOUNT, '1');

        // Gewähltes Modul aktivieren oder deaktivieren
        $module[$id] = $type === 'activate' ? '1' : '0';

        // Konfiguration speichern
        $config->moduls = implode(';', $module);
        $config->save();

        ClearCache();

        $this->printMessage(
            $LNG['settings_successful'],
            [[
                'url'   => 'admin.php?page=module&mode=show',
                'label' => $LNG['uvs_back'],
            ]]
        );
    }
}
