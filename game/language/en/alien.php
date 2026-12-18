<?php
/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @link https://github.com/jkroepke/2Moons
 * @licence MIT
 * @https://github.com/fossil2/steamnova-1.9.x
 * @version Ritsch/Fossil <f2fossil@gmx.de>
 * <f2fossil@gmx.de>
 */
/**
 * ADDON MOD AlienPlanet
 **/
// Alien Council: eight random messages when no reaction is triggered
$LNG['alien_none_title'] = 'Message from the Alien Council';
$LNG['alien_none_1'] = 'You are lucky today, Earthlings! Our battle fleet is on another mission. Enjoy your peace while you still can.';
$LNG['alien_none_2'] = 'We acknowledge you as a dangerous opponent. The Alien Council has decided to withdraw for now. Do not mistake this for victory.';
$LNG['alien_none_3'] = 'Your attack has been recorded. For now we refrain from retaliation, but your actions will have consequences.';
$LNG['alien_none_4'] = 'The High Alien Council has been informed of your attack. A decision is pending. You will hear from us again.';
$LNG['alien_none_5'] = 'Your primitive weapons do not impress us. Today you are not worthy of our attention.';
$LNG['alien_none_6'] = 'Our sensors detected your fleet. The Council remains silent, and Alien silence is rarely a good sign.';
$LNG['alien_none_7'] = 'You have tested our patience. For reasons you will never understand, we are letting you go today.';
$LNG['alien_none_8'] = 'Was that really your entire attack? Our commanders initially thought it was a space exercise.';

// Admin settings: production bonus
$LNG['alien_bonus_tab'] = 'Production bonus';
$LNG['alien_bonus_heading'] = 'Alien production bonus – settings';
$LNG['alien_bonus_not_live'] = 'When a bonus reaction is triggered, these settings apply to the planet from which the attacking fleet launched.';
$LNG['alien_bonus_variant'] = 'Variant';
$LNG['alien_bonus_percent'] = 'Production and energy (%)';
$LNG['alien_bonus_hours'] = 'Duration (hours)';
$LNG['alien_bonus_save'] = 'Save bonus variants';
$LNG['alien_bonus_saved'] = 'Alien bonus variants saved.';
$LNG['alien_bonus_intro'] = 'Five configurable bonus variants. When a bonus reaction occurs, one variant is selected at random. The bonus applies only to the attacking fleet’s origin planet.';
$LNG['alien_bonus_energy_note'] = 'The same percentage temporarily increases both mine production and generated energy.';
$LNG['alien_bonus_back'] = 'Back to production bonus';
$LNG['alien_bonus_session_missing'] = 'Admin session unavailable – saving disabled.';

// Admin settings: energy sabotage
$LNG['alien_energy_sabotage_tab'] = 'Energy sabotage';
$LNG['alien_energy_sabotage_heading'] = 'Alien energy sabotage – settings';
$LNG['alien_energy_sabotage_intro'] = 'Five configurable variants to temporarily reduce energy generation on the attacking fleet’s origin planet. If energy is insufficient, the mines produce less.';
$LNG['alien_energy_sabotage_not_live'] = 'When an energy sabotage reaction is triggered, these settings apply to the attacking fleet’s origin planet.';
$LNG['alien_energy_sabotage_variant'] = 'Variant';
$LNG['alien_energy_sabotage_percent'] = 'Energy loss (%)';
$LNG['alien_energy_sabotage_hours'] = 'Duration (hours)';
$LNG['alien_energy_sabotage_note'] = 'Maximum energy loss: 95%, duration: 1–168 hours. Buildings and power plants remain undamaged.';
$LNG['alien_energy_sabotage_save'] = 'Save sabotage variants';
$LNG['alien_energy_sabotage_saved'] = 'Energy sabotage variants saved.';
$LNG['alien_energy_sabotage_back'] = 'Back to energy sabotage';
$LNG['alien_energy_sabotage_session_missing'] = 'Admin session unavailable – saving disabled.';

// Player messages: Alien reactions
$LNG['alien_reaction_title'] = 'ALIEN INVASION – Message from the Alien Council';
$LNG['alien_reaction_counterattack'] = 'The High Alien Council has been informed of your attack. Our commanders are considering possible retaliation. Stay alert, Earthlings! Your actions will not go unanswered.';
$LNG['alien_counterattack_queued'] = 'Counterattack queued: %s. Whether an actual fleet launches depends on the server settings.';
$LNG['alien_counterattack_disabled'] = 'Counterattacks are currently disabled.';
$LNG['alien_counterattack_not_scheduled'] = 'No counterattack could be scheduled.';
$LNG['alien_reaction_sabotage'] = 'Possible energy sabotage was selected.';
$LNG['alien_reaction_bonus'] = 'A possible temporary production bonus was selected.';
$LNG['alien_reaction_resources'] = 'A possible resource discovery was selected.';
$LNG['alien_reaction_none'] = 'No additional Alien reaction was selected.';
$LNG['alien_reaction_test'] = 'Alien planet [%s], level %d. %s';
$LNG['alien_reaction_none_message'] = 'Alien planet [%s], level %d. %s';

$LNG['alien_bonus_no_victory'] = 'No Alien production bonus: the attack was not won.';
$LNG['alien_bonus_no_origin'] = 'No bonus: attacking fleet origin could not be determined.';
$LNG['alien_bonus_granted'] = 'ALIEN PRODUCTION BONUS: Planet ID %d receives +%d%% mine production and energy for %d hours.';
$LNG['alien_bonus_message_title'] = 'Alien production bonus';
$LNG['alien_bonus_already_active'] = 'Alien bonus not added: a production bonus is already active on this planet.';
$LNG['alien_bonus_failed'] = 'Alien bonus could not be confirmed. Please contact an administrator.';

$LNG['alien_sabotage_no_origin'] = 'Alien energy sabotage unavailable: attacking fleet origin unknown.';
$LNG['alien_sabotage_message_title'] = 'Alien energy sabotage';
$LNG['alien_sabotage_granted'] = 'ALIEN ENERGY SABOTAGE: The attacking planet "%s" loses %d%% of its generated energy for %d hours. If energy becomes insufficient, the mines will produce less.';
$LNG['alien_sabotage_already_active'] = 'Alien sabotage not added: an energy disruption is already active on this planet.';
$LNG['alien_sabotage_failed'] = 'Alien energy sabotage could not be confirmed. Please contact an administrator.';

$LNG['alien_resources_no_victory'] = ' No resource reward: the attack was not won.';
$LNG['alien_resources_no_origin'] = ' No payout: attacking fleet origin unknown.';
$LNG['alien_resources_config_missing'] = ' No payout: administrator resource settings are missing or invalid.';
$LNG['alien_resources_paid'] = 'ALIEN RESOURCE REWARD: Victory against [%s], level %d. Immediately credited to planet ID %d: Metal %d, Crystal %d, Deuterium %d.';
$LNG['alien_resources_not_paid'] = ' Payout was not completed; please check the transaction log.';
$LNG['alien_resources_payment_failed'] = ' Payout could not be confirmed; administrator must check the transaction log.';
$LNG['alien_resources_preview'] = ' Possible discovery (NOT credited): metal %d, crystal %d, deuterium %d.';

// Administration: display and response messages
$LNG['alien_admin_php_001'] = 'Back';
$LNG['alien_admin_php_002'] = 'Back to counterattacks';
$LNG['alien_admin_php_003'] = 'Back to Alien reactions';
$LNG['alien_admin_php_004'] = 'Back to Alien management';
$LNG['alien_admin_php_005'] = 'Check failed. Please inspect the server log.';
$LNG['alien_admin_php_006'] = 'Cleanup is currently unavailable.';
$LNG['alien_admin_php_007'] = 'Security check failed.';
$LNG['alien_admin_php_008'] = 'CSRF test successful! Security token is valid. No planet was created.';
$LNG['alien_admin_php_009'] = 'Invalid Alien level (allowed: 1 to 5).';
$LNG['alien_admin_php_010'] = 'Invalid event ID.';
$LNG['alien_admin_php_011'] = 'Alien event set to retreat. The planet was NOT deleted.';
$LNG['alien_admin_php_012'] = 'Retreat failed: ';
$LNG['alien_admin_php_013'] = 'Deletion refused or failed: ';
$LNG['alien_admin_php_014'] = 'Only completed Alien events can be removed.';
$LNG['alien_admin_php_015'] = 'A planet still exists at this position or the position has been occupied again. Nothing deleted.';
$LNG['alien_admin_php_016'] = 'Fleet references still exist. The event is retained.';
$LNG['alien_admin_php_017'] = 'Counterattack entries still exist. The event is preserved as history.';
$LNG['alien_admin_php_018'] = 'No unique record was deleted.';
$LNG['alien_admin_php_019'] = 'Alien management is busy.';
$LNG['alien_admin_php_020'] = 'Fleet management is busy.';
$LNG['alien_admin_php_021'] = 'Invalid universe.';
$LNG['alien_admin_php_022'] = 'Alien NPC is missing or not unique.';
$LNG['alien_admin_php_023'] = 'Database check failed.';
$LNG['alien_admin_php_024'] = 'Deletion could not be confirmed.';
$LNG['alien_admin_php_025'] = 'No old counterattacks found. Nothing was deleted.';
$LNG['alien_admin_php_026'] = 'Cleanup incomplete. Please check the logs and database tables.';
$LNG['alien_admin_php_027'] = 'Default resources saved for all five Alien levels.';
$LNG['alien_admin_php_028'] = 'Please save the general Alien settings first.';
$LNG['alien_admin_php_029'] = 'Saving aborted: ';
$LNG['alien_admin_php_030'] = 'Saving could not be confirmed.';
$LNG['alien_admin_php_031'] = 'Energy sabotage configuration is incomplete.';
$LNG['alien_admin_php_032'] = 'Bonus variants are incomplete.';
$LNG['alien_admin_php_033'] = 'Alien reaction settings saved.';
$LNG['alien_admin_php_034'] = 'Invalid numeric value: ';
$LNG['alien_admin_php_035'] = 'Value outside the allowed range: ';
$LNG['alien_admin_php_036'] = 'Invalid setting.';
$LNG['alien_admin_php_037'] = 'Unsafe launch records exist. Please inspect them first.';
$LNG['alien_admin_php_038'] = 'Activation could not be confirmed.';
$LNG['alien_admin_php_039'] = 'Real Alien counterattacks enabled. Cron job #17 must be active.';
$LNG['alien_admin_php_040'] = 'Real Alien counterattacks disabled. Fleets already in flight are unaffected.';
$LNG['alien_admin_php_041'] = 'Setting was not changed: ';
$LNG['alien_admin_php_042'] = 'No pending counterattacks or Alien NPC fleets found.';
$LNG['alien_admin_php_043'] = 'Pending, active or uncertain counterattacks are present.';
$LNG['alien_admin_php_044'] = 'Uncertain or orphaned launch records exist. Please investigate.';
$LNG['alien_admin_php_045'] = 'The Alien NPC still has active fleets.';
$LNG['alien_admin_php_created_detail'] = ' Alien level: %d, defense strength: %d.';
$LNG['alien_admin_php_remove_done'] = 'Alien planet #%d at %s safely removed. Event #%d completed. The NPC remains.';
$LNG['alien_admin_php_event_removed'] = 'Completed Alien event #%d removed. No planets or fleets deleted.';
$LNG['alien_admin_php_cleanup_done'] = 'Old counterattacks cleaned up: %d queue entries and %d launch records removed. All other data remains unchanged.';
$LNG['alien_admin_php_invalid_resources'] = 'Invalid resource amount for level %d.';
$LNG['alien_admin_php_invalid_bonus'] = 'Invalid bonus variant %d.';
$LNG['alien_admin_php_invalid_sabotage'] = 'Invalid energy sabotage variant %d.';
$LNG['alien_admin_php_invalid_weights'] = 'The probabilities for level %d must add up to 100 %%. ';
$LNG['alien_admin_php_invalid_range'] = 'Minimum exceeds maximum: level %d / %s.';

$LNG['alien_admin_attack_type_heavy'] = 'Heavy attack';
$LNG['alien_admin_attack_type_surprise'] = 'Surprise attack';
$LNG['alien_admin_attack_type_scout'] = 'Reconnaissance attack';
$LNG['alien_admin_attack_type_breach'] = 'Breakthrough';
$LNG['alien_admin_attack_type_retaliation'] = 'Retaliation';

$LNG['alien_admin_ui_hier_werden_wir_sp_ter_wahrscheinlichkeiten_sperrzeiten'] = 'Reactions are selected according to the saved probabilities for each Alien level. Actual effects depend on their respective activation settings.';
$LNG['alien_admin_ui_die_bisher_vorhandenen_optionen_f_r_gegenangriffe_und_s'] = 'The default values are shown here. Saved values are managed in the relevant settings section.';
$LNG['alien_admin_ui_erlaubt_automatische_echte_flottenstarts_durch_den_alie'] = 'Allows the Alien cron job to launch real fleets. Without approval, only simulation is used. Disabling does not cancel fleets already in flight.';
$LNG['alien_admin_ui_gestartet_zaehlt_den_queue_status_launched_nicht_zwinge'] = '* Launched counts the queue status, not necessarily fleets still in flight. The Fleet present column shows the database state when this page was loaded.';
$LNG['alien_admin_ui_fuenf_zufaellige_verteidigungsstaerken_50_75_100_125_15'] = 'Five random defense strengths (50%, 75%, 100%, 125%, 150%). New Alien planets receive no ships. Resources are assigned when a planet is created.';
$LNG['alien_admin_ui_der_normale_gegenangriff_schalter_unten_regelt_die_reak'] = 'The counterattack probability and permission to launch real Alien fleets are independent settings.';
$LNG['alien_admin_ui_neuer_planet_keine_schiffe_zufaellige_verteidigungsstae'] = 'New planet: no ships, random defense strength from 1 to 5, and resources according to the saved defaults.';
$LNG['alien_admin_ui_keine_offenen_gegenangriffe_gefunden_vor_der_loeschung_'] = 'No pending counterattacks found. An additional security check is performed before deletion.';
$LNG['alien_admin_ui_die_gegenangriffe_konnten_nicht_vollstaendig_geladen_we'] = 'Counterattacks could not be loaded completely. Please inspect the PHP error log.';
$LNG['alien_admin_ui_die_liste_ist_nur_zur_ansicht_die_gesonderte_bereinigun'] = 'This list is read-only. Cleanup requires separate confirmation.';
$LNG['alien_admin_ui_alien_gegenangriff_minenst_rung_produktionsbonus_rohsto'] = 'Alien counterattack · Energy sabotage · Production bonus · Resource discovery · No reaction';
$LNG['alien_admin_ui_entfernt_nur_abgeschlossene_gegenangriffe_und_ihre_star'] = 'Removes only completed counterattacks and their launch records from universe';
$LNG['alien_admin_ui_keine_aktiven_oder_sich_zur_ckziehenden_alien_planeten_'] = 'No active or retreating Alien planets available for inspection.';
$LNG['alien_admin_ui_kampfberichte_flottenlogs_alien_ereignisse_und_planeten'] = 'Battle reports, fleet logs, Alien events and planets are preserved.';
$LNG['alien_admin_ui_aktuelle_warteschlange_und_die_letzten_30_gegenangriffe'] = 'Current queue and the last 30 counterattacks in universe';
$LNG['alien_admin_ui_pr_fung_nicht_erfolgreich_planet_ereignis_oder_server_l'] = 'Check unsuccessful. Inspect the planet, event or server log.';
$LNG['alien_admin_ui_admin_sitzung_nicht_verfuegbar_schalter_gesperrt'] = 'Admin session unavailable – switch disabled.';
$LNG['alien_admin_ui_pr_fung_nicht_frei_flotten_ereignisse_untersuchen'] = 'Check not clear: investigate fleets and events.';
$LNG['alien_admin_ui_momentaufnahme_keine_hindernisse_gefunden'] = 'Snapshot: no obstacles found.';
$LNG['alien_admin_ui_verwaiste_flottenereignisse_gesamt'] = 'Orphaned fleet events (total):';
$LNG['alien_admin_ui_noch_keine_gegenangriffe_vorhanden'] = 'No counterattacks yet.';
$LNG['alien_admin_ui_rohstoff_standards_je_alien_stufe'] = 'Default resources per Alien level';
$LNG['alien_admin_ui_rueckzug_starten_ohne_loeschung'] = 'Start retreat (without deletion)';
$LNG['alien_admin_ui_echte_gegenangriffe_deaktivieren'] = 'Disable real counterattacks';
$LNG['alien_admin_ui_alien_gegenangriffe_bersicht'] = 'Alien counterattacks – Overview';
$LNG['alien_admin_ui_echte_gegenangriffe_aktivieren'] = 'Enable real counterattacks';
$LNG['alien_admin_ui_aktiv_echte_flotten_erlaubt'] = 'ACTIVE – real fleets allowed';
$LNG['alien_admin_ui_zugeh_rige_flottenereignisse'] = 'Linked fleet events:';
$LNG['alien_admin_ui_alien_planet_sicher_entfernen'] = 'Safely remove Alien planet';
$LNG['alien_admin_ui_alte_gegenangriffe_bereinigen'] = 'Clean up old counterattacks';
$LNG['alien_admin_ui_rohstoff_standards_speichern'] = 'Save default resources';
$LNG['alien_admin_ui_alien_reaktionen_phase_2b'] = 'Alien reactions';
$LNG['alien_admin_ui_echte_alien_gegenangriffe'] = 'Real Alien counterattacks';
$LNG['alien_admin_ui_alien_planet_berpr_ft'] = 'Alien planet verified:';
$LNG['alien_admin_ui_alte_eintraege_loeschen'] = 'Delete old entries';
$LNG['alien_admin_ui_csrf_sicherheit_testen'] = 'Test CSRF security';
$LNG['alien_admin_ui_geplante_rohstofffunde'] = 'Resource discoveries – Default values';
$LNG['alien_admin_ui_aus_nur_simulation'] = 'OFF – simulation only';
$LNG['alien_admin_ui_alien_flottenpr_fung'] = 'Alien fleet verification';
$LNG['alien_admin_ui_bereinigung_gesperrt'] = 'Cleanup disabled';
$LNG['alien_admin_ui_1_alien_verwaltung'] = 'Alien management';
$LNG['alien_admin_ui_2_alien_reaktionen'] = 'Alien reactions';
$LNG['alien_admin_ui_3_gegenangriffe'] = 'Counterattacks';
$LNG['alien_admin_ui_startprotokolle'] = 'Launch records:';
$LNG['alien_admin_ui_reaktionsarten'] = 'Reaction types';
$LNG['alien_admin_ui_abgeschlossen'] = 'Completed';
$LNG['alien_admin_ui_verteidigung'] = 'Defense';
$LNG['alien_admin_ui_alien_stufe'] = 'Alien level';
$LNG['alien_admin_ui_abgebrochen'] = 'Cancelled';
$LNG['alien_admin_ui_altbestand'] = 'Legacy records';
$LNG['alien_admin_ui_gestartet'] = 'Launched*';
$LNG['alien_admin_ui_simulation'] = 'Simulation';
$LNG['alien_admin_ui_eintraege'] = 'Entries:';
$LNG['alien_admin_ui_deuterium'] = 'Deuterium';
$LNG['alien_admin_ui_kristall'] = 'Crystal';
$LNG['alien_admin_ui_loeschen'] = 'Delete';
$LNG['alien_admin_ui_flotten'] = 'Fleets:';
$LNG['alien_admin_ui_wartend'] = 'Pending';
$LNG['alien_admin_ui_pruefen'] = 'Inspect';
$LNG['alien_admin_ui_metall'] = 'Metal';
$LNG['alien_admin_ui_aktion'] = 'Action';
$LNG['alien_admin_ui_stufe'] = 'Level';
$LNG['alien_admin_ui_ja'] = 'Yes';

$LNG['alien_admin_confirm_finished'] = 'Permanently remove this completed Alien event from administration? Only the event record will be deleted.';
$LNG['alien_admin_confirm_retreat'] = 'Really set the Alien event to retreat? The planet will remain.';
$LNG['alien_admin_confirm_remove'] = 'Permanently remove the Alien planet at this position? The Alien NPC will remain.';
$LNG['alien_admin_confirm_cleanup'] = 'Permanently delete all completed Alien counterattacks and associated launch records in the universe?';

$LNG['alien_admin_counterattacks'] = 'Alien counterattacks';
$LNG['alien_admin_duration'] = 'Event duration (days)';
$LNG['alien_admin_intro'] = 'Manage Alien Invasion settings and events.';
$LNG['alien_admin_loss_percent'] = 'Production loss (%)';
$LNG['alien_admin_max_attacks'] = 'Maximum attacks per player';
$LNG['alien_admin_note'] = 'The general settings apply to the selected universe.';
$LNG['alien_admin_players'] = 'Players per Alien planet';
$LNG['alien_admin_reset'] = 'Restore defaults';
$LNG['alien_admin_reset_confirm'] = 'Reset all general Alien settings?';
$LNG['alien_admin_sabotage'] = 'Sabotage';
$LNG['alien_admin_sabotage_hours'] = 'Sabotage duration (hours)';
$LNG['alien_admin_save'] = 'Save settings';
$LNG['alien_admin_title'] = 'Alien planets – Administration';
$LNG['alien_admin_top_rank'] = 'Protect top-ranked players';
$LNG['alien_admin_universe'] = 'Universe';

$LNG['alien_create_button'] = 'Create Alien planet';
$LNG['alien_create_confirm'] = 'Really create an Alien planet?';
$LNG['alien_create_intro'] = 'Manually create an Alien test planet.';
$LNG['alien_create_missing_npc'] = 'Alien NPC missing. Cannot create a planet.';
$LNG['alien_create_missing_session'] = 'Admin session missing. Cannot create a planet.';
$LNG['alien_create_title'] = 'Create Alien planet';
$LNG['alien_create_warning'] = 'Creation is intended for testing only. Check inputs first.';

$LNG['alien_events_active'] = 'Active';
$LNG['alien_events_attacks'] = 'Attacks';
$LNG['alien_events_coords'] = 'Coordinates';
$LNG['alien_events_empty'] = 'No events found.';
$LNG['alien_events_expires'] = 'Expiration';
$LNG['alien_events_finished'] = 'Completed';
$LNG['alien_events_hours'] = 'Hours';
$LNG['alien_events_id'] = 'ID';
$LNG['alien_events_intro'] = 'Overview of Alien events in this universe.';
$LNG['alien_events_planned'] = 'Planned';
$LNG['alien_events_readonly'] = 'This overview is read-only.';
$LNG['alien_events_remaining'] = 'Time remaining';
$LNG['alien_events_retreating'] = 'Retreating';
$LNG['alien_events_status'] = 'Status';
$LNG['alien_events_title'] = 'Alien events';
$LNG['alien_events_type'] = 'Type';
$LNG['alien_events_unknown'] = 'Unknown';

$LNG['alien_npc_found'] = 'Alien NPC found';
$LNG['alien_npc_id'] = 'Player ID';
$LNG['alien_npc_missing'] = 'No Alien NPC found';
$LNG['alien_npc_note'] = 'Alien events require a dedicated NPC.';
$LNG['alien_npc_title'] = 'Alien NPC';

$LNG['alien_preview_coords'] = 'Coordinates';
$LNG['alien_preview_distance'] = 'Distance (systems)';
$LNG['alien_preview_found'] = 'Free position found';
$LNG['alien_preview_intro'] = 'Check for a suitable location for an Alien planet without creating one.';
$LNG['alien_preview_invalid'] = 'Invalid planet ID.';
$LNG['alien_preview_not_found'] = 'No suitable free position found.';
$LNG['alien_preview_note'] = 'This preview does not reserve coordinates.';
$LNG['alien_preview_planet_id'] = 'Player main planet ID';
$LNG['alien_preview_search'] = 'Check position';
$LNG['alien_preview_title'] = 'Alien location preview';
$LNG['alien_admin_confirm_live'] = 'Really enable or disable real Alien counterattacks? Fleets already in flight are unaffected.';

$LNG['alien_admin_level_1'] = 'Level 1 – Alien Scout (easy)';
$LNG['alien_admin_level_2'] = 'Level 2 – Alien Hunter (medium)';
$LNG['alien_admin_level_3'] = 'Level 3 – Alien Cruiser (hard)';
$LNG['alien_admin_level_4'] = 'Level 4 – Alien Mothership (very hard)';
$LNG['alien_admin_level_5'] = 'Level 5 – Alien Overwhelming Force (extreme)';
$LNG['alien_admin_level_name_1'] = 'Level 1 – Alien Scout';
$LNG['alien_admin_level_name_2'] = 'Level 2 – Alien Hunter';
$LNG['alien_admin_level_name_3'] = 'Level 3 – Alien Cruiser';
$LNG['alien_admin_level_name_4'] = 'Level 4 – Alien Mothership';
$LNG['alien_admin_level_name_5'] = 'Level 5 – Alien Overwhelming Force';
$LNG['alien_admin_fleet_verified'] = 'Alien planet verified:';
$LNG['alien_admin_fleet_count'] = 'Fleets:';
$LNG['alien_admin_cleanup_entries'] = 'Entries:';
$LNG['alien_admin_cleanup_journals'] = 'Launch records:';

$LNG['alien_admin_th_queue'] = 'Queue';
$LNG['alien_admin_th_event'] = 'Event';
$LNG['alien_admin_th_type'] = 'Type / Level';
$LNG['alien_admin_th_target'] = 'Target planet ID';
$LNG['alien_admin_th_status'] = 'Status';
$LNG['alien_admin_th_journal'] = 'Launch record';
$LNG['alien_admin_th_fleet'] = 'Fleet';
$LNG['alien_admin_th_present'] = 'Fleet present';
$LNG['alien_admin_th_scheduled'] = 'Scheduled';
$LNG['alien_admin_th_arrival'] = 'Arrival';
$LNG['alien_admin_th_return'] = 'Return';
$LNG['alien_admin_strength'] = 'Strength';
$LNG['alien_admin_legacy'] = 'Legacy records';
$LNG['alien_admin_level'] = 'Level';

// Configurable reaction tab
$LNG['alien_reactions_heading'] = 'Alien reactions – Settings';
$LNG['alien_reactions_intro'] = 'Set the probabilities and resource rewards for each Alien level. Settings apply to the selected universe.';
$LNG['alien_reactions_cooldown'] = 'Cooldown between reactions (hours)';
$LNG['alien_reactions_cooldown_note'] = 'At most one Alien reaction can be triggered per player during this period. Allowed: 1 to 168 hours.';
$LNG['alien_reactions_weights_heading'] = 'Probabilities per Alien level';
$LNG['alien_reactions_weights_note'] = 'Each row must total exactly 100%. Setting 0% disables that reaction for the corresponding level.';
$LNG['alien_reactions_counterattack'] = 'Counterattack (%)';
$LNG['alien_reactions_sabotage'] = 'Energy sabotage (%)';
$LNG['alien_reactions_bonus'] = 'Production bonus (%)';
$LNG['alien_reactions_resources'] = 'Resource discovery (%)';
$LNG['alien_reactions_none'] = 'No reaction (%)';
$LNG['alien_reactions_sum'] = 'Total';
$LNG['alien_reactions_rewards_heading'] = 'Resource rewards per Alien level';
$LNG['alien_reactions_rewards_note'] = 'Minimum and maximum values for possible resource rewards. For each resource, the minimum must not exceed the maximum.';
$LNG['alien_reactions_metal_min'] = 'Metal min.';
$LNG['alien_reactions_metal_max'] = 'Metal max.';
$LNG['alien_reactions_crystal_min'] = 'Crystal min.';
$LNG['alien_reactions_crystal_max'] = 'Crystal max.';
$LNG['alien_reactions_deuterium_min'] = 'Deuterium min.';
$LNG['alien_reactions_deuterium_max'] = 'Deuterium max.';
$LNG['alien_reactions_save'] = 'Save Alien reactions';
$LNG['alien_reactions_invalid_sum'] = 'Check the percentages: each Alien level must total exactly 100%.';
$LNG['alien_messages_category'] = 'Alien';
