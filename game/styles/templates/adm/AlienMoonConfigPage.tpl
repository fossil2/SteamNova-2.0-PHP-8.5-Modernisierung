{block name="content"}
<div class="bg-black w-75 text-white p-3 my-3 mx-auto fs-12">
<center>

<form action="" method="post">
<table width="75%" cellpadding="2" cellspacing="2">
    <tr>
        <th colspan="2">{$LNG.alien_moon_admin_title}</th>
    </tr>
    {if !empty($message)}
    <tr>
        <td colspan="2" style="color: lime; font-weight: bold; text-align: center; padding: 8px;">
            {$message}
        </td>
    </tr>
    {/if}
    <tr>
        <td style="width: 45%;">{$LNG.alien_moon_admin_chance_mode}</td>
        <td>
            <select name="alien_moon_chance_mode">
                <option value="global" {if $alien_moon_chance_mode == 'global'}selected{/if}>{$LNG.alien_moon_admin_chance_global_mode}</option>
                <option value="package" {if $alien_moon_chance_mode == 'package'}selected{/if}>{$LNG.alien_moon_admin_chance_package_mode}</option>
            </select>
        </td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_chance_global}</td>
        <td><input name="alien_moon_chance" type="number" min="1" max="100" value="{$alien_moon_chance}" size="8"> %</td>
    </tr>
    <tr>
        <td><b>{$LNG.alien_moon_admin_package_small}:</b><br><small>{$LNG.alien_moon_admin_package_fields}</small></td>
        <td>
            <input name="alien_moon_pkg1_cost" type="number" min="0" value="{$alien_moon_pkg1_cost}" size="8"> DM | 
            <input name="alien_moon_pkg1_size" type="number" min="1000" max="9999" value="{$alien_moon_pkg1_size}" size="6"> km | 
            <input name="alien_moon_pkg1_chance" type="number" min="1" max="100" value="{$alien_moon_pkg1_chance}" size="5"> %
        </td>
    </tr>
    <tr>
        <td><b>{$LNG.alien_moon_admin_package_medium}:</b><br><small>{$LNG.alien_moon_admin_package_fields}</small></td>
        <td>
            <input name="alien_moon_pkg2_cost" type="number" min="0" value="{$alien_moon_pkg2_cost}" size="8"> DM | 
            <input name="alien_moon_pkg2_size" type="number" min="1000" max="9999" value="{$alien_moon_pkg2_size}" size="6"> km | 
            <input name="alien_moon_pkg2_chance" type="number" min="1" max="100" value="{$alien_moon_pkg2_chance}" size="5"> %
        </td>
    </tr>
    <tr>
        <td><b>{$LNG.alien_moon_admin_package_large}:</b><br><small>{$LNG.alien_moon_admin_package_fields}</small></td>
        <td>
            <input name="alien_moon_pkg3_cost" type="number" min="0" value="{$alien_moon_pkg3_cost}" size="8"> DM | 
            <input name="alien_moon_pkg3_size" type="number" min="1000" max="9999" value="{$alien_moon_pkg3_size}" size="6"> km | 
            <input name="alien_moon_pkg3_chance" type="number" min="1" max="100" value="{$alien_moon_pkg3_chance}" size="5"> %
        </td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_cooldown_hours}</td>
        <td><input name="alien_moon_cooldown" type="number" min="0" step="0.5" value="{$alien_moon_cooldown}" size="10"> Std.</td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_cooldown_mode}</td>
        <td>
            <select name="alien_moon_cooldown_mode">
                <option value="account" {if $alien_moon_cooldown_mode == 'account'}selected{/if}>{$LNG.alien_moon_admin_cooldown_account}</option>
                <option value="planet" {if $alien_moon_cooldown_mode == 'planet'}selected{/if}>{$LNG.alien_moon_admin_cooldown_planet}</option>
            </select>
        </td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_debris_enabled}</td>
        <td><input name="alien_moon_tf_enable" type="checkbox" value="1" {if $alien_moon_tf_enable == 1}checked{/if}> {$LNG.mod_change_active}</td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_debris_metal}</td>
        <td><input name="alien_moon_tf_metal" type="number" min="0" value="{$alien_moon_tf_metal}" size="15"></td>
    </tr>
    <tr>
        <td>{$LNG.alien_moon_admin_debris_crystal}</td>
        <td><input name="alien_moon_tf_crystal" type="number" min="0" value="{$alien_moon_tf_crystal}" size="15"></td>
    </tr>
    <tr>
        <td colspan="2" style="text-align: center;">
            <input type="submit" value="{$LNG.se_save_parameters|escape}">
        </td>
    </tr>
</table>
</form>

</center>
</div>

{/block}