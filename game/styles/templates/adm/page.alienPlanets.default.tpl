{block name="content"}
<div class="mx-auto my-3 p-3 fs-12" style="width: min(96%, 760px); background:#101014; border:2px solid #00345c; box-shadow:0 0 10px rgba(0,75,135,.65); border-radius:7px; color:#d8d8d8;">
    <h3 style="color:#ffd600; margin-bottom:8px;">{$LNG.alien_admin_title}</h3>
    <p style="color:#b9cfe2;">{$LNG.alien_admin_intro}</p>
    <p style="color:#8ecfff;">{$LNG.alien_admin_universe}: {$alienUniverse}</p>

    {* Navigation only: existing POST forms and server actions remain unchanged. *}
    {literal}
    <style>
        .alien-admin-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:18px 0; }
        .alien-admin-tabs button { background:#0c1c2b; color:#b9cfe2; border:1px solid #005080; border-radius:5px; padding:10px 16px; font-weight:700; cursor:pointer; }
        .alien-admin-tabs button[aria-selected="true"] { background:#123b61; color:#ffd600; border-color:#1682bd; box-shadow:0 0 7px rgba(0,117,190,.35); }
        .alien-admin-tabs button:focus-visible { outline:2px solid #ffd600; outline-offset:2px; }
        .alien-admin-pane[hidden] { display:none !important; }
    </style>
    {/literal}
    <div class="alien-admin-tabs" role="tablist" aria-label="Alien-Administration">
        <button id="alien-tab-manage" type="button" role="tab" aria-controls="alien-pane-manage" aria-selected="true" tabindex="0">{$LNG.alien_admin_ui_1_alien_verwaltung|escape:'html'}</button>
        <button id="alien-tab-reactions" type="button" role="tab" aria-controls="alien-pane-reactions" aria-selected="false" tabindex="-1">{$LNG.alien_admin_ui_2_alien_reaktionen|escape:'html'}</button>
        <button id="alien-tab-attacks" type="button" role="tab" aria-controls="alien-pane-attacks" aria-selected="false" tabindex="-1">{$LNG.alien_admin_ui_3_gegenangriffe|escape:'html'}</button>
        <button id="alien-tab-bonus" type="button" role="tab" aria-controls="alien-pane-bonus" aria-selected="false" tabindex="-1">4. {$LNG.alien_bonus_tab|escape:'html'}</button>
        <button id="alien-tab-energy-sabotage" type="button" role="tab" aria-controls="alien-pane-energy-sabotage" aria-selected="false" tabindex="-1">5. {$LNG.alien_energy_sabotage_tab|escape:'html'}</button>
    </div>
    <section id="alien-pane-manage" class="alien-admin-pane" role="tabpanel" aria-labelledby="alien-tab-manage">

    {* Separate, default-off live launch setting. Different from the legacy
       "Alien-Gegenangriffe" reaction checkbox below! *}
    <div style="background:#0c1c2b; border:1px solid #005080; border-radius:6px; padding:14px; margin:14px 0 20px;">
        <h4 style="color:#ffd600; margin:0 0 8px;">{$LNG.alien_admin_ui_echte_alien_gegenangriffe|escape:'html'}</h4>
        <p style="color:#b9cfe2;">{$LNG.alien_admin_ui_erlaubt_automatische_echte_flottenstarts_durch_den_alie|escape:'html'}</p>
        <p>Status:
            {if $alienLiveCounterattacksEnabled}
                <strong style="color:#8effae;">{$LNG.alien_admin_ui_aktiv_echte_flotten_erlaubt|escape:'html'}</strong>
            {else}
                <strong style="color:#ffbe80;">{$LNG.alien_admin_ui_aus_nur_simulation|escape:'html'}</strong>
            {/if}
        </p>
        {if $alienTestCsrf != ''}
            <form action="?page=alienPlanets&amp;mode=saveLiveCounterattacks" method="post"
                  onsubmit="return confirm('{$LNG.alien_admin_confirm_live|escape:'javascript'}');">
                <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                <input type="hidden" name="enable_live_counterattacks" value="{if $alienLiveCounterattacksEnabled}0{else}1{/if}">
                <button class="btn {if $alienLiveCounterattacksEnabled}btn-outline-warning{else}btn-outline-success{/if} btn-sm" type="submit">
                    {if $alienLiveCounterattacksEnabled}{$LNG.alien_admin_ui_echte_gegenangriffe_deaktivieren|escape:'html'}{else}{$LNG.alien_admin_ui_echte_gegenangriffe_aktivieren|escape:'html'}{/if}
                </button>
            </form>
        {else}
            <p style="color:#ffbe80;">{$LNG.alien_admin_ui_admin_sitzung_nicht_verfuegbar_schalter_gesperrt|escape:'html'}</p>
        {/if}
        <p style="font-size:11px; color:#8ea4b9; margin:10px 0 0;">{$LNG.alien_admin_ui_der_normale_gegenangriff_schalter_unten_regelt_die_reak|escape:'html'}</p>
    </div>

    {if $alienSettingsSaveCsrf != '' && $alienSettingsResetCsrf != ''}
    <form action="?page=alienPlanets&amp;mode=send" method="post">
        <input type="hidden" name="csrfToken" value="{$alienSettingsSaveCsrf|escape:'html'}">
        <table class="table table-dark table-sm fs-12" style="width:100%; border-color:#00345c;">
            <tbody>
                <tr><td><label for="event_duration_days">{$LNG.alien_admin_duration}</label></td><td><input class="form-control form-control-sm bg-dark text-white" type="number" min="1" max="30" required id="event_duration_days" name="event_duration_days" value="{$alienSettings.event_duration_days}"></td></tr>
                <tr><td><label for="max_player_attacks">{$LNG.alien_admin_max_attacks}</label></td><td><input class="form-control form-control-sm bg-dark text-white" type="number" min="1" max="50" required id="max_player_attacks" name="max_player_attacks" value="{$alienSettings.max_player_attacks}"></td></tr>
                <tr><td><label for="alien_attacks_enabled">{$LNG.alien_admin_counterattacks}</label></td><td><input type="checkbox" id="alien_attacks_enabled" name="alien_attacks_enabled" value="1" {if $alienSettings.alien_attacks_enabled}checked="checked"{/if}></td></tr>
                <tr><td><label for="sabotage_enabled">{$LNG.alien_admin_sabotage}</label></td><td><input type="checkbox" id="sabotage_enabled" name="sabotage_enabled" value="1" {if $alienSettings.sabotage_enabled}checked="checked"{/if}></td></tr>
                <tr><td><label for="sabotage_duration_hours">{$LNG.alien_admin_sabotage_hours}</label></td><td><input class="form-control form-control-sm bg-dark text-white" type="number" min="1" max="168" required id="sabotage_duration_hours" name="sabotage_duration_hours" value="{$alienSettings.sabotage_duration_hours}"></td></tr>
                <tr><td><label for="sabotage_production_loss">{$LNG.alien_admin_loss_percent}</label></td><td><input class="form-control form-control-sm bg-dark text-white" type="number" min="1" max="100" required id="sabotage_production_loss" name="sabotage_production_loss" value="{$alienSettings.sabotage_production_loss}"></td></tr>
            </tbody>
        </table>
        <button type="submit" class="btn btn-primary" style="background:#123b61; border-color:#00558c; color:#fff;">{$LNG.alien_admin_save}</button>
    </form>

    <form action="?page=alienPlanets&amp;mode=resetDefaults" method="post" class="mt-3" onsubmit="return confirm('{$LNG.alien_admin_reset_confirm|escape:'javascript'}');">
        <input type="hidden" name="csrfToken" value="{$alienSettingsResetCsrf|escape:'html'}">
        <button type="submit" class="btn btn-outline-warning btn-sm">{$LNG.alien_admin_reset}</button>
    </form>
    {/if}
    <p class="mt-3" style="color:#a9bfd1;">{$LNG.alien_admin_note}</p>

    <h4 style="color:#ffd600; margin-top:25px;">{$LNG.alien_admin_ui_rohstoff_standards_je_alien_stufe|escape:'html'}</h4>
    <p style="color:#b9cfe2;">{$LNG.alien_admin_ui_fuenf_zufaellige_verteidigungsstaerken_50_75_100_125_15|escape:'html'}</p>
    {if $alienTestCsrf != ''}
    <form action="?page=alienPlanets&amp;mode=saveLevelProfiles" method="post">
        <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
        <table class="table table-dark table-sm fs-12" style="width:100%; border-color:#00345c;">
            <thead><tr><th>{$LNG.alien_admin_ui_alien_stufe|escape:'html'}</th><th>{$LNG.alien_admin_ui_metall|escape:'html'}</th><th>{$LNG.alien_admin_ui_kristall|escape:'html'}</th><th>{$LNG.alien_admin_ui_deuterium|escape:'html'}</th></tr></thead>
            <tbody>
                {foreach from=$alienLevelProfiles key=level item=profile}
                <tr>
                    <td>{$LNG.alien_admin_level|escape:'html'} {$level}</td>
                    <td><input class="form-control form-control-sm bg-dark text-white" type="number" min="0" max="1000000000" required name="res_{$level}_metal" value="{$profile.metal}"></td>
                    <td><input class="form-control form-control-sm bg-dark text-white" type="number" min="0" max="1000000000" required name="res_{$level}_crystal" value="{$profile.crystal}"></td>
                    <td><input class="form-control form-control-sm bg-dark text-white" type="number" min="0" max="1000000000" required name="res_{$level}_deuterium" value="{$profile.deuterium}"></td>
                </tr>
                {/foreach}
            </tbody>
        </table>
        <button class="btn btn-primary btn-sm" style="background:#123b61; border-color:#00558c;" type="submit">{$LNG.alien_admin_ui_rohstoff_standards_speichern|escape:'html'}</button>
    </form>
    {/if}

    {* Alien NPC recognition: display only, no database writes. *}
    <h4 style="color:#ffd600; margin-top:28px; margin-bottom:10px;">{$LNG.alien_npc_title}</h4>
    <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;">
        {if $alienNpcId !== null}
            <span style="color:#8effae; font-weight:700;">{$LNG.alien_npc_found}</span>
            <span style="color:#e3edf7;"> — {$LNG.alien_npc_id}: <strong>{$alienNpcId}</strong></span>
        {else}
            <span style="color:#ffad80;">{$LNG.alien_npc_missing}</span>
            {if $alienTestCsrf != ''}
                <form action="?page=alienPlanets&amp;mode=createAlienNpc" method="post" class="mt-3"
                      onsubmit="return confirm('Alien-NPC fuer dieses Universum wirklich erstellen?');">
                    <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                    <button class="btn btn-outline-success btn-sm" type="submit">Alien-NPC erstellen</button>
                </form>
            {else}
                <p style="color:#ffad80;">Admin-Sitzung nicht verfuegbar. Erstellung gesperrt.</p>
            {/if}
        {/if}
    </div>
    <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_npc_note}</p>

    {* Read-only coordinate preview. Uses GET; performs no data changes. *}
    <h4 style="color:#ffd600; margin-top:28px; margin-bottom:10px;">{$LNG.alien_preview_title}</h4>
    <p style="color:#b9cfe2;">{$LNG.alien_preview_intro}</p>
    <form action="" method="get" class="mb-3">
        <input type="hidden" name="page" value="alienPlanets">
        <input type="hidden" name="mode" value="show">
        <label for="preview_planet_id" style="color:#8ecfff;">{$LNG.alien_preview_planet_id}</label>
        <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
            <input id="preview_planet_id" name="preview_planet_id" type="number" min="1" step="1" required
                   class="form-control form-control-sm bg-dark text-white" style="width:180px;"
                   value="{if $alienPreviewPlanetId > 0}{$alienPreviewPlanetId}{/if}">
            <button class="btn btn-primary btn-sm" style="background:#123b61; border-color:#00558c;"
                    type="submit">{$LNG.alien_preview_search}</button>
        </div>
    </form>
    {if $alienPreviewStatus == 'found'}
        <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px; margin-bottom:12px;">
            <div style="color:#8effae; font-weight:700;">{$LNG.alien_preview_found}</div>
            <div style="color:#e3edf7; margin-top:5px;">
                {$LNG.alien_preview_coords}:
                <strong>{$alienPreview.galaxy}:{$alienPreview.system}:{$alienPreview.planet}</strong>
            </div>
            <div style="color:#b9cfe2;">{$LNG.alien_preview_distance}: {$alienPreview.distance_systems}</div>
        </div>
    {elseif $alienPreviewStatus == 'not_found'}
        <p style="color:#ffad80;">{$LNG.alien_preview_not_found}</p>
    {elseif $alienPreviewStatus == 'invalid'}
        <p style="color:#ffad80;">{$LNG.alien_preview_invalid}</p>
    {/if}
    <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_preview_note}</p>

    {* Manual test creation: server validates home ID, CSRF and NPC; journal-first MyISAM creation. *}
    <h4 style="color:#ffd600; margin-top:28px; margin-bottom:10px;">{$LNG.alien_create_title}</h4>
    <p style="color:#b9cfe2;">{$LNG.alien_create_intro}</p>
    {if $alienNpcId !== null && $alienTestCsrf != ''}
        <form action="?page=alienPlanets&amp;mode=createTestPlanet" method="post"
              onsubmit="return confirm('{$LNG.alien_create_confirm|escape:'javascript'}');">
            <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
            <label for="alien_level" style="color:#8ecfff; display:block; margin-bottom:5px;">{$LNG.alien_admin_ui_alien_stufe|escape:'html'}</label>
            <select id="alien_level" name="alien_level" required class="form-control form-control-sm bg-dark text-white" style="max-width:340px; margin-bottom:12px;">
                <option value="1">{$LNG.alien_admin_level_1|escape:'html'}</option>
                <option value="2">{$LNG.alien_admin_level_2|escape:'html'}</option>
                <option value="3">{$LNG.alien_admin_level_3|escape:'html'}</option>
                <option value="4">{$LNG.alien_admin_level_4|escape:'html'}</option>
                <option value="5">{$LNG.alien_admin_level_5|escape:'html'}</option>
            </select>
            <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_admin_ui_neuer_planet_keine_schiffe_zufaellige_verteidigungsstae|escape:'html'}</p>
            <label for="home_planet_id" style="color:#8ecfff;">{$LNG.alien_preview_planet_id}</label>
            <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
                <input id="home_planet_id" name="home_planet_id" type="number" min="1" step="1" required
                       class="form-control form-control-sm bg-dark text-white" style="width:180px;"
                       value="{if $alienPreviewPlanetId > 0}{$alienPreviewPlanetId}{/if}">
                <button type="submit" class="btn btn-outline-warning btn-sm">{$LNG.alien_create_button}</button>
            </div>
        </form>
        
        
        {* CSRF-Sicherheitstest ohne Planetenerstellung *}
        <form action="?page=alienPlanets&amp;mode=createTestPlanet"
              method="post" class="mt-2">

            <input type="hidden"
                   name="alien_test_csrf"
                   value="{$alienTestCsrf|escape:'html'}">

            <input type="hidden"
                   name="alien_csrf_only"
                   value="1">

            <button type="submit"
                    class="btn btn-primary btn-sm"
                    style="background:#123b61; border-color:#00558c;">
                CSRF-Sicherheit testen
            </button>
        </form>

        
    {elseif $alienNpcId === null}
        <p style="color:#ffad80;">{$LNG.alien_create_missing_npc}</p>
    {else}
        <p style="color:#ffad80;">{$LNG.alien_create_missing_session}</p>
    {/if}
    <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_create_warning}</p>

    <h4 style="color:#ffd600; margin-top:28px; margin-bottom:10px;">{$LNG.alien_events_title}</h4>
    <p style="color:#b9cfe2;">{$LNG.alien_events_intro}</p>
    <div style="width:100%; overflow-x:auto;">
        <table class="table table-dark table-sm fs-12" style="width:100%; min-width:680px; border-color:#00345c;">
            <thead>
                <tr style="color:#ffd600;">
                    <th scope="col">{$LNG.alien_events_id}</th>
                    <th scope="col">{$LNG.alien_events_coords}</th>
                    <th scope="col">{$LNG.alien_events_type}</th>
                    <th scope="col">{$LNG.alien_admin_ui_verteidigung|escape:'html'}</th>
                    <th scope="col">{$LNG.alien_events_status}</th>
                    <th scope="col">{$LNG.alien_events_attacks}</th>
                    <th scope="col">{$LNG.alien_events_expires}</th>
                    <th scope="col">{$LNG.alien_events_remaining}</th>
                    <th scope="col">{$LNG.alien_admin_ui_aktion|escape:'html'}</th>
                </tr>
            </thead>
            <tbody>
                {if empty($alienEvents)}
                    <tr><td colspan="9" style="text-align:center; padding:14px; color:#b9cfe2;">{$LNG.alien_events_empty}</td></tr>
                {else}
                    {foreach $alienEvents as $event}
                        <tr>
                            <td>{$event.id}</td>
                            <td>{$event.coords|escape}</td>
                            <td>{if $event.type == 1}{$LNG.alien_admin_level_name_1|escape:'html'}{elseif $event.type == 2}{$LNG.alien_admin_level_name_2|escape:'html'}{elseif $event.type == 3}{$LNG.alien_admin_level_name_3|escape:'html'}{elseif $event.type == 4}{$LNG.alien_admin_level_name_4|escape:'html'}{elseif $event.type == 5}{$LNG.alien_admin_level_name_5|escape:'html'}{else}{$LNG.alien_events_unknown} ({$event.type}){/if}</td>
                            <td>{if $event.defense_strength > 0}{$LNG.alien_admin_strength|escape:'html'} {$event.defense_strength}{else}{$LNG.alien_admin_legacy|escape:'html'}{/if}</td>
                            <td>{if $event.status == 'planned'}{$LNG.alien_events_planned}{elseif $event.status == 'active'}{$LNG.alien_events_active}{elseif $event.status == 'retreating'}{$LNG.alien_events_retreating}{elseif $event.status == 'finished'}{$LNG.alien_events_finished}{else}{$LNG.alien_events_unknown}{/if}</td>
                            <td>{$event.attacks} / {$alienSettings.max_player_attacks}</td>
                            <td>{$event.expires|escape}</td>
                            <td>{if isset($event.remaining_hours)}{$event.remaining_hours} {$LNG.alien_events_hours}{else}–{/if}</td>
                            <td>
                                {if $event.status == 'finished' && $alienTestCsrf != ''}
                                    <form action="?page=alienPlanets&amp;mode=deleteFinishedEvent" method="post"
                                          onsubmit="return confirm('{$LNG.alien_admin_confirm_finished|escape:'javascript'}');"
                                          style="margin:0;">
                                        <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                                        <input type="hidden" name="event_id" value="{$event.id}">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">{$LNG.alien_admin_ui_loeschen|escape:'html'}</button>
                                    </form>
                                {else}
                                    &ndash;
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                {/if}
            </tbody>
        </table>
    </div>
    <p style="color:#8ea4b9; font-size:11px; margin-bottom:0;">{$LNG.alien_events_readonly}</p>
    {* Alien fleet checks are snapshots only. They never delete or change records. *}
    <h4 style="color:#ffd600; margin-top:24px; margin-bottom:10px;">{$LNG.alien_admin_ui_alien_flottenpr_fung|escape:'html'}</h4>
    {assign var='hasAlienFleetChecks' value=false scope='local'}
    {foreach $alienEvents as $event}
        {if isset($event.fleet_check)}
            {assign var='hasAlienFleetChecks' value=true scope='local'}
            <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px; margin-bottom:12px;">
                <div style="color:#8ecfff; font-weight:700; margin-bottom:8px;">
                    Event #{$event.id} &middot; Planet-ID {$event.planet_id} &middot; {$event.coords|escape}
                </div>
                {if $event.fleet_check.verified_alien_planet}
                    <div>{$LNG.alien_admin_fleet_verified|escape:'html'} <strong style="color:#8effae;">{$LNG.alien_admin_ui_ja|escape:'html'}</strong></div>
                    <div>{$LNG.alien_admin_fleet_count|escape:'html'} <strong>{$event.fleet_check.fleet_count}</strong></div>
                    <div>{$LNG.alien_admin_ui_zugeh_rige_flottenereignisse|escape:'html'} <strong>{$event.fleet_check.linked_fleet_event_count}</strong></div>
                    <div>{$LNG.alien_admin_ui_verwaiste_flottenereignisse_gesamt|escape:'html'} <strong>{$event.fleet_check.orphan_fleet_event_count}</strong></div>
                    {if $event.fleet_check.snapshot_clear}
                        <div style="color:#8effae; margin-top:6px;">{$LNG.alien_admin_ui_momentaufnahme_keine_hindernisse_gefunden|escape:'html'}</div>
                    {else}
                        <div style="color:#ffad80; margin-top:6px;">{$LNG.alien_admin_ui_pr_fung_nicht_frei_flotten_ereignisse_untersuchen|escape:'html'}</div>
                    {/if}
                {else}
                    <div style="color:#ffad80;">{$LNG.alien_admin_ui_pr_fung_nicht_erfolgreich_planet_ereignis_oder_server_l|escape:'html'}</div>
                {/if}
                {if $event.status == 'active' && $alienTestCsrf != ''}
                    <form action="?page=alienPlanets&amp;mode=beginAlienRetreat" method="post" class="mt-2"
                          onsubmit="return confirm('{$LNG.alien_admin_confirm_retreat|escape:'javascript'}');">
                        <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                        <input type="hidden" name="event_id" value="{$event.id}">
                        <button type="submit" class="btn btn-outline-warning btn-sm">{$LNG.alien_admin_ui_rueckzug_starten_ohne_loeschung|escape:'html'}</button>
                    </form>
                {/if}
                {if $event.status == 'retreating' && $event.fleet_check.snapshot_clear && $event.fleet_check.verified_alien_planet && $alienTestCsrf != ''}
                    <form action="?page=alienPlanets&amp;mode=removeAlienPlanet" method="post" class="mt-2"
                          onsubmit="return confirm('{$LNG.alien_admin_confirm_remove|escape:'javascript'}');">
                        <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                        <input type="hidden" name="event_id" value="{$event.id}">
                        <button type="submit" class="btn btn-outline-danger btn-sm">{$LNG.alien_admin_ui_alien_planet_sicher_entfernen|escape:'html'}</button>
                    </form>
                {/if}
                <div style="color:#a9bfd1; margin-top:8px; font-size:11px;">
                    Entfernen nur im Rueckzug und nach erneuter serverseitiger Sicherheitspruefung.
                    Planeten mit Mond oder aktiven Flotten werden nicht geloescht.
                </div>
            </div>
        {/if}
    {/foreach}
    {if empty($hasAlienFleetChecks)}
        <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_admin_ui_keine_aktiven_oder_sich_zur_ckziehenden_alien_planeten_|escape:'html'}</p>
    {/if}

    </section>
    <section id="alien-pane-reactions" class="alien-admin-pane" role="tabpanel" aria-labelledby="alien-tab-reactions" hidden>
        <h4 style="color:#ffd600; margin-top:8px;">{$LNG.alien_reactions_heading|escape:'html'}</h4>
        <p style="color:#b9cfe2;">{$LNG.alien_reactions_intro|escape:'html'}</p>
        {if $alienTestCsrf != ''}
            <form action="?page=alienPlanets&amp;mode=saveReactionSettings" method="post" id="alien-reactions-form">
                <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px; margin:12px 0 18px;">
                    <label for="alien_cooldown_minutes" style="color:#8ecfff; display:block; margin-bottom:6px;">Sperrzeit zwischen Reaktionen (Minuten)</label>
                    <input class="form-control form-control-sm bg-dark text-white" type="number" id="alien_cooldown_minutes" name="cooldown_minutes" min="2" max="30" step="1" required value="{$alienReactionSettings.cooldown_minutes|escape:'html'}" style="width:140px;">
                    <p style="font-size:11px; color:#8ea4b9; margin:8px 0 0;">Pro Spieler kann innerhalb dieser Zeit h&ouml;chstens eine Alien-Reaktion ausgel&ouml;st werden. Erlaubt: 2 bis 30 Minuten.</p>
                </div>
                <h4 style="color:#ffd600; margin-top:20px;">{$LNG.alien_reactions_weights_heading|escape:'html'}</h4>
                <p style="font-size:11px; color:#b9cfe2;">{$LNG.alien_reactions_weights_note|escape:'html'}</p>
                <div style="overflow-x:auto;">
                    <table class="table table-dark table-sm fs-12" style="width:100%; min-width:690px; border-color:#00345c;">
                        <thead><tr>
                            <th>{$LNG.alien_admin_ui_stufe|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_counterattack|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_sabotage|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_bonus|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_resources|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_none|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_sum|escape:'html'}</th>
                        </tr></thead>
                        <tbody>
                        {foreach from=$alienReactionSettings.weights key=level item=w}
                            <tr class="alien-weight-row">
                                <td>{$LNG.alien_admin_ui_stufe|escape:'html'} {$level}</td>
                                <td><input class="form-control form-control-sm bg-dark text-white alien-weight" type="number" name="weight_{$level}_counterattack" min="0" max="100" step="1" required value="{$w.counterattack}" style="min-width:76px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white alien-weight" type="number" name="weight_{$level}_sabotage" min="0" max="100" step="1" required value="{$w.sabotage}" style="min-width:76px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white alien-weight" type="number" name="weight_{$level}_bonus" min="0" max="100" step="1" required value="{$w.bonus}" style="min-width:76px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white alien-weight" type="number" name="weight_{$level}_resources" min="0" max="100" step="1" required value="{$w.resources}" style="min-width:76px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white alien-weight" type="number" name="weight_{$level}_none" min="0" max="100" step="1" required value="{$w.none}" style="min-width:76px;"></td>
                                <td><strong class="alien-weight-sum" aria-live="polite">100 %</strong></td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <h4 style="color:#ffd600; margin-top:23px;">{$LNG.alien_reactions_rewards_heading|escape:'html'}</h4>
                <p style="font-size:11px; color:#b9cfe2;">{$LNG.alien_reactions_rewards_note|escape:'html'}</p>
                <div style="overflow-x:auto;">
                    <table class="table table-dark table-sm fs-12" style="width:100%; min-width:780px; border-color:#00345c;">
                        <thead><tr>
                            <th>{$LNG.alien_admin_ui_stufe|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_metal_min|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_metal_max|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_crystal_min|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_crystal_max|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_deuterium_min|escape:'html'}</th>
                            <th>{$LNG.alien_reactions_deuterium_max|escape:'html'}</th>
                        </tr></thead>
                        <tbody>
                        {foreach from=$alienReactionSettings.rewards key=level item=r}
                            <tr>
                                <td>{$LNG.alien_admin_ui_stufe|escape:'html'} {$level}</td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_metal_min" min="0" max="1000000000" step="1" required value="{$r.metal_min}" style="min-width:112px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_metal_max" min="0" max="1000000000" step="1" required value="{$r.metal_max}" style="min-width:112px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_crystal_min" min="0" max="1000000000" step="1" required value="{$r.crystal_min}" style="min-width:112px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_crystal_max" min="0" max="1000000000" step="1" required value="{$r.crystal_max}" style="min-width:112px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_deuterium_min" min="0" max="1000000000" step="1" required value="{$r.deuterium_min}" style="min-width:112px;"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white" type="number" name="reward_{$level}_deuterium_max" min="0" max="1000000000" step="1" required value="{$r.deuterium_max}" style="min-width:112px;"></td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary btn-sm" type="submit" id="alien-reactions-save" style="background:#123b61; border-color:#00558c; margin-top:12px;">{$LNG.alien_reactions_save|escape:'html'}</button>
                <p style="color:#ffbe80; font-size:11px; margin-top:10px;" id="alien-reactions-error" role="alert" hidden>{$LNG.alien_reactions_invalid_sum|escape:'html'}</p>
            </form>
        {else}
            <p style="color:#ffbe80;">{$LNG.alien_bonus_session_missing|escape:'html'}</p>
        {/if}
    </section>
    <section id="alien-pane-attacks" class="alien-admin-pane" role="tabpanel" aria-labelledby="alien-tab-attacks" hidden>
        <h4 style="color:#ffd600; margin-top:8px;">{$LNG.alien_admin_ui_alien_gegenangriffe_bersicht|escape:'html'}</h4>
        <p style="color:#b9cfe2;">{$LNG.alien_admin_ui_aktuelle_warteschlange_und_die_letzten_30_gegenangriffe|escape:'html'} {$alienUniverse}. {$LNG.alien_admin_ui_die_liste_ist_nur_zur_ansicht_die_gesonderte_bereinigun|escape:'html'}</p>
        {if $alienAttackOverviewError}
            <p style="color:#ff997d;">{$LNG.alien_admin_ui_die_gegenangriffe_konnten_nicht_vollstaendig_geladen_we|escape:'html'}</p>
        {else}
            <div class="alien-attack-stats" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(125px,1fr)); gap:9px; margin:14px 0 20px;">
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_wartend|escape:'html'}</div><strong style="color:#ffd600; font-size:22px;">{$alienAttackStats.queued}</strong></div>
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_gestartet|escape:'html'}</div><strong style="color:#8ecfff; font-size:22px;">{$alienAttackStats.launched}</strong></div>
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_abgeschlossen|escape:'html'}</div><strong style="color:#8effae; font-size:22px;">{$alienAttackStats.returned}</strong></div>
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_simulation|escape:'html'}</div><strong style="color:#d8d8d8; font-size:22px;">{$alienAttackStats.reviewed}</strong></div>
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_abgebrochen|escape:'html'}</div><strong style="color:#ffbe80; font-size:22px;">{$alienAttackStats.cancelled}</strong></div>
                <div style="background:#0c1c2b; border:1px solid #005080; border-radius:5px; padding:12px;"><div style="color:#b9cfe2;">{$LNG.alien_admin_ui_pruefen|escape:'html'}</div><strong style="color:#ff997d; font-size:22px;">{$alienAttackStats.attention}</strong></div>
            </div>
            <p style="font-size:11px; color:#8ea4b9;">{$LNG.alien_admin_ui_gestartet_zaehlt_den_queue_status_launched_nicht_zwinge|escape:'html'}</p>
            <div style="overflow-x:auto;">
              <table class="table table-dark table-sm fs-12" style="width:100%; min-width:840px; border-color:#00345c;">
                <thead><tr><th>{$LNG.alien_admin_th_queue|escape:'html'}</th><th>{$LNG.alien_admin_th_event|escape:'html'}</th><th>{$LNG.alien_admin_th_type|escape:'html'}</th><th>{$LNG.alien_admin_th_target|escape:'html'}</th><th>{$LNG.alien_admin_th_status|escape:'html'}</th><th>{$LNG.alien_admin_th_journal|escape:'html'}</th><th>{$LNG.alien_admin_th_fleet|escape:'html'}</th><th>{$LNG.alien_admin_th_present|escape:'html'}</th><th>{$LNG.alien_admin_th_scheduled|escape:'html'}</th><th>{$LNG.alien_admin_th_arrival|escape:'html'}</th><th>{$LNG.alien_admin_th_return|escape:'html'}</th></tr></thead>
                <tbody>
                  {foreach $alienAttackRows as $attack}
                    <tr>
                      <td>{$attack.id}</td>
                      <td>{$attack.event_id}</td>
                      <td>{$attack.type|escape:'html'} / {$attack.level}</td>
                      <td>{$attack.target_id}</td>
                      <td>{$attack.status|escape:'html'}</td>
                      <td>{$attack.journal_phase|escape:'html'}</td>
                      <td>{$attack.fleet_id|escape:'html'}</td>
                      <td>{if $attack.has_fleet}<span style="color:#8effae;">{$LNG.alien_admin_ui_ja|escape:'html'}</span>{else}Nein{/if}</td>
                      <td>{$attack.scheduled}</td>
                      <td>{$attack.arrival}</td>
                      <td>{$attack.return}</td>
                    </tr>
                  {foreachelse}
                    <tr><td colspan="11" style="color:#8ea4b9;">{$LNG.alien_admin_ui_noch_keine_gegenangriffe_vorhanden|escape:'html'}</td></tr>
                  {/foreach}
                </tbody>
              </table>
            </div>
        {/if}
        <div style="background:#0c1c2b; border:1px solid #005080; border-radius:6px; padding:14px; margin-top:22px;">
            <h4 style="color:#ffd600; margin:0 0 8px;">{$LNG.alien_admin_ui_alte_gegenangriffe_bereinigen|escape:'html'}</h4>
            <p style="color:#b9cfe2;">{$LNG.alien_admin_ui_entfernt_nur_abgeschlossene_gegenangriffe_und_ihre_star|escape:'html'} {$alienUniverse}. {$LNG.alien_admin_ui_kampfberichte_flottenlogs_alien_ereignisse_und_planeten|escape:'html'}</p>
            <p style="color:#b9cfe2;">{$LNG.alien_admin_cleanup_entries|escape:'html'} <strong>{$alienAttackCleanup.queues}</strong> · {$LNG.alien_admin_cleanup_journals|escape:'html'} <strong>{$alienAttackCleanup.journals}</strong></p>
            {if $alienAttackCleanup.allowed && $alienTestCsrf != '' && !$alienAttackOverviewError}
                <form action="?page=alienPlanets&amp;mode=cleanupCounterattackHistory" method="post"
                      onsubmit="return confirm('{$LNG.alien_admin_confirm_cleanup|escape:'javascript'}');">
                    <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                    <input type="hidden" name="confirm_counterattack_cleanup" value="1">
                    <button class="btn btn-outline-danger btn-sm" type="submit">{$LNG.alien_admin_ui_alte_eintraege_loeschen|escape:'html'}</button>
                </form>
                <p style="color:#8effae; font-size:11px; margin-top:8px;">{$LNG.alien_admin_ui_keine_offenen_gegenangriffe_gefunden_vor_der_loeschung_|escape:'html'}</p>
            {else}
                <button class="btn btn-outline-danger btn-sm" type="button" disabled="disabled">{$LNG.alien_admin_ui_bereinigung_gesperrt|escape:'html'}</button>
                <p style="color:#ffbe80; font-size:11px; margin-top:8px;">{$alienAttackCleanup.message|escape:'html'}</p>
            {/if}
        </div>
    </section>
    <section id="alien-pane-bonus" class="alien-admin-pane" role="tabpanel" aria-labelledby="alien-tab-bonus" hidden>
        <h4 style="color:#ffd600; margin-top:8px;">{$LNG.alien_bonus_heading|escape:'html'}</h4>
        <p style="color:#b9cfe2;">{$LNG.alien_bonus_intro|escape:'html'}</p>
        <div style="background:#0c1c2b; border:1px solid #005080; border-radius:6px; padding:12px; margin-bottom:15px;">
            <span style="color:#ffbe80;">{$LNG.alien_bonus_not_live|escape:'html'}</span>
        </div>
        {if $alienTestCsrf != ''}
            <form action="?page=alienPlanets&amp;mode=saveBonusSettings" method="post">
                <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                <div style="overflow-x:auto;">
                    <table class="table table-dark table-sm fs-12" style="width:100%; min-width:480px; border-color:#00345c;">
                        <thead><tr>
                            <th>{$LNG.alien_bonus_variant|escape:'html'}</th>
                            <th>{$LNG.alien_bonus_percent|escape:'html'}</th>
                            <th>{$LNG.alien_bonus_hours|escape:'html'}</th>
                        </tr></thead>
                        <tbody>
                        {foreach from=$alienBonusSettings key=variant item=bonus}
                            <tr>
                                <td>{$LNG.alien_bonus_variant|escape:'html'} {$variant}</td>
                                <td><input class="form-control form-control-sm bg-dark text-white"
                                           type="number" min="1" max="200" step="1" required
                                           id="bonus_percent_{$variant}" name="bonus_percent_{$variant}"
                                           value="{$bonus.percent}"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white"
                                           type="number" min="1" max="168" step="1" required
                                           id="bonus_hours_{$variant}" name="bonus_hours_{$variant}"
                                           value="{$bonus.hours}"></td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_bonus_energy_note|escape:'html'}</p>
                <button class="btn btn-primary btn-sm" style="background:#123b61; border-color:#00558c;" type="submit">{$LNG.alien_bonus_save|escape:'html'}</button>
            </form>
        {else}
            <p style="color:#ffbe80;">{$LNG.alien_bonus_session_missing|escape:'html'}</p>
        {/if}
    </section>
    {* Energiesabotage: Admin-Konfiguration der aktiven Reaktion. *}
    <section id="alien-pane-energy-sabotage" class="alien-admin-pane" role="tabpanel" aria-labelledby="alien-tab-energy-sabotage" hidden>
        <h4 style="color:#ffd600; margin-top:8px;">{$LNG.alien_energy_sabotage_heading|escape:'html'}</h4>
        <p style="color:#b9cfe2;">{$LNG.alien_energy_sabotage_intro|escape:'html'}</p>
        <div style="background:#0c1c2b; border:1px solid #005080; border-radius:6px; padding:12px; margin-bottom:15px;">
            <span style="color:#ffbe80;">{$LNG.alien_energy_sabotage_not_live|escape:'html'}</span>
        </div>
        {if $alienTestCsrf != ''}
            <form action="?page=alienPlanets&amp;mode=saveEnergySabotageSettings" method="post">
                <input type="hidden" name="alien_test_csrf" value="{$alienTestCsrf|escape:'html'}">
                <div style="overflow-x:auto;">
                    <table class="table table-dark table-sm fs-12" style="width:100%; min-width:480px; border-color:#00345c;">
                        <thead><tr>
                            <th>{$LNG.alien_energy_sabotage_variant|escape:'html'}</th>
                            <th>{$LNG.alien_energy_sabotage_percent|escape:'html'}</th>
                            <th>{$LNG.alien_energy_sabotage_hours|escape:'html'}</th>
                        </tr></thead>
                        <tbody>
                        {foreach from=$alienEnergySabotageSettings key=variant item=sabotage}
                            <tr>
                                <td>{$LNG.alien_energy_sabotage_variant|escape:'html'} {$variant}</td>
                                <td><input class="form-control form-control-sm bg-dark text-white"
                                           type="number" min="1" max="95" step="1" required
                                           id="energy_sabotage_percent_{$variant}" name="energy_sabotage_percent_{$variant}"
                                           value="{$sabotage.percent}"></td>
                                <td><input class="form-control form-control-sm bg-dark text-white"
                                           type="number" min="1" max="168" step="1" required
                                           id="energy_sabotage_hours_{$variant}" name="energy_sabotage_hours_{$variant}"
                                           value="{$sabotage.hours}"></td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <p style="color:#8ea4b9; font-size:11px;">{$LNG.alien_energy_sabotage_note|escape:'html'}</p>
                <button class="btn btn-primary btn-sm" style="background:#123b61; border-color:#00558c;" type="submit">{$LNG.alien_energy_sabotage_save|escape:'html'}</button>
            </form>
        {else}
            <p style="color:#ffbe80;">{$LNG.alien_energy_sabotage_session_missing|escape:'html'}</p>
        {/if}
    </section>
    {literal}
    <script>
    (function () {
        var buttons = [document.getElementById('alien-tab-manage'), document.getElementById('alien-tab-reactions'), document.getElementById('alien-tab-attacks'), document.getElementById('alien-tab-bonus'), document.getElementById('alien-tab-energy-sabotage')];
        var panels = [document.getElementById('alien-pane-manage'), document.getElementById('alien-pane-reactions'), document.getElementById('alien-pane-attacks'), document.getElementById('alien-pane-bonus'), document.getElementById('alien-pane-energy-sabotage')];
        function activate(index) {
            for (var i = 0; i < buttons.length; i++) {
                var active = i === index;
                buttons[i].setAttribute('aria-selected', active ? 'true' : 'false');
                buttons[i].setAttribute('tabindex', active ? '0' : '-1');
                panels[i].hidden = !active;
            }
        }
        // Nur optische Kontrolle; saveReactionSettings() validiert alle Werte erneut.
        var reactionForm = document.getElementById('alien-reactions-form');
        if (reactionForm) {
            var reactionError = document.getElementById('alien-reactions-error');
            var reactionSave = document.getElementById('alien-reactions-save');
            function checkReactionSums() {
                var valid = true;
                var rows = reactionForm.querySelectorAll('.alien-weight-row');
                for (var r = 0; r < rows.length; r++) {
                    var fields = rows[r].querySelectorAll('input.alien-weight');
                    var total = 0;
                    for (var k = 0; k < fields.length; k++) {
                        if (fields[k].value === '' || !fields[k].checkValidity()) { valid = false; }
                        total += Number(fields[k].value);
                    }
                    var ok = total === 100;
                    if (!ok) { valid = false; }
                    var label = rows[r].querySelector('.alien-weight-sum');
                    label.textContent = total + ' %';
                    label.style.color = ok ? '#8effae' : '#ff997d';
                }
                reactionSave.disabled = !valid;
                reactionError.hidden = valid;
                return valid;
            }
            reactionForm.addEventListener('input', checkReactionSums);
            reactionForm.addEventListener('submit', function (event) {
                if (!checkReactionSums()) { event.preventDefault(); }
            });
            checkReactionSums();
        }
        var requested = new URLSearchParams(window.location.search).get('tab');
        if (requested === 'energySabotage') { activate(4); }
        else if (requested === 'bonus') { activate(3); }
        else if (requested === 'attacks') { activate(2); }
        else if (requested === 'reactions') { activate(1); }
        for (var i = 0; i < buttons.length; i++) {
            (function (index) {
                buttons[index].addEventListener('click', function () { activate(index); });
                buttons[index].addEventListener('keydown', function (event) {
                    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                        event.preventDefault();
                        var next = (index + (event.key === 'ArrowRight' ? 1 : buttons.length - 1)) % buttons.length;
                        activate(next);
                        buttons[next].focus();
                    }
                });
            })(i);
        }
    })();
    </script>
    {/literal}

</div>
{/block}