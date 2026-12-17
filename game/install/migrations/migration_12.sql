-- SteamNova 2.0 Test 1: schema baseline (MariaDB 10.11).

-- Run via installer in maintenance mode; tested on fresh installation first.

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_cost` int(11) UNSIGNED NOT NULL DEFAULT 5000;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT 100;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_cooldown` int(11) UNSIGNED NOT NULL DEFAULT 86400;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_cooldown_mode` varchar(10) NOT NULL DEFAULT 'account';

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_tf_enable` tinyint(1) UNSIGNED NOT NULL DEFAULT 1;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_tf_metal` bigint(20) UNSIGNED NOT NULL DEFAULT 300000;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_tf_crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 100000;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg1_cost` int(11) UNSIGNED NOT NULL DEFAULT 2500;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg1_size` int(11) UNSIGNED NOT NULL DEFAULT 4500;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg2_cost` int(11) UNSIGNED NOT NULL DEFAULT 5000;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg2_size` int(11) UNSIGNED NOT NULL DEFAULT 6500;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg3_cost` int(11) UNSIGNED NOT NULL DEFAULT 10000;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg3_size` int(11) UNSIGNED NOT NULL DEFAULT 8800;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_chance_mode` varchar(10) NOT NULL DEFAULT 'global';

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg1_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT 80;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg2_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT 90;

ALTER TABLE `%PREFIX%config` ADD COLUMN IF NOT EXISTS `alien_moon_pkg3_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT 100;

ALTER TABLE `%PREFIX%users` ADD COLUMN IF NOT EXISTS `is_alien_npc` tinyint(1) NOT NULL DEFAULT 0;

ALTER TABLE `%PREFIX%users` ADD COLUMN IF NOT EXISTS `alien_moon_time` int(11) UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE `%PREFIX%planets` ADD COLUMN IF NOT EXISTS `alien_moon_time` int(11) UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_attack_launches` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `queue_id` bigint(20) UNSIGNED NOT NULL,
  `event_id` int(11) NOT NULL,
  `alien_planet_id` int(11) NOT NULL,
  `npc_owner_id` int(11) NOT NULL,
  `target_planet_id` int(11) NOT NULL,
  `plan_json` longtext NOT NULL,
  `phase` enum('planned','preparing','ships_added','launched','uncertain','returned') NOT NULL DEFAULT 'planned',
  `fleet_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  `updated_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_universe_queue` (`universe`,`queue_id`),
  UNIQUE KEY `uq_fleet` (`fleet_id`),
  KEY `ix_event_phase` (`universe`,`event_id`,`phase`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_bonus_settings` (
  `universe` int(10) UNSIGNED NOT NULL,
  `config_json` longtext NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  `updated_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_counterattacks` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `alien_planet_id` int(11) NOT NULL,
  `report_id` varchar(64) NOT NULL,
  `attacker_id` int(11) NOT NULL,
  `target_planet_id` int(11) NOT NULL,
  `alien_level` tinyint(3) UNSIGNED NOT NULL,
  `attack_type` varchar(24) DEFAULT NULL,
  `status` enum('queued','cancelled','reviewed','preparing','launched','returned','finished','error') NOT NULL DEFAULT 'queued',
  `created_at` int(10) UNSIGNED NOT NULL,
  `scheduled_at` int(10) UNSIGNED NOT NULL,
  `reviewed_at` int(10) UNSIGNED DEFAULT NULL,
  `fleet_id` bigint(20) UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_attacker` (`universe`,`report_id`,`attacker_id`),
  KEY `ix_due` (`status`,`scheduled_at`),
  KEY `ix_event_status` (`universe`,`event_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_energy_sabotage_settings` (
  `universe` int(10) UNSIGNED NOT NULL,
  `config_json` text NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  `updated_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_energy_sabotages` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(10) UNSIGNED NOT NULL,
  `report_id` varchar(128) NOT NULL,
  `attacker_id` int(10) UNSIGNED NOT NULL,
  `planet_id` int(10) UNSIGNED NOT NULL,
  `variant` tinyint(3) UNSIGNED NOT NULL,
  `percent` tinyint(3) UNSIGNED NOT NULL,
  `starts_at` int(10) UNSIGNED NOT NULL,
  `ends_at` int(10) UNSIGNED NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_report_player` (`universe`,`report_id`,`attacker_id`),
  KEY `idx_planet_time` (`universe`,`planet_id`,`starts_at`,`ends_at`),
  KEY `idx_owner` (`universe`,`attacker_id`,`planet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_events` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `planet_id` int(10) UNSIGNED DEFAULT NULL,
  `target_user_id` int(10) UNSIGNED DEFAULT NULL,
  `galaxy` int(10) UNSIGNED NOT NULL,
  `system` int(10) UNSIGNED NOT NULL,
  `planet` int(10) UNSIGNED NOT NULL,
  `alien_type` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `defense_strength` tinyint(3) UNSIGNED DEFAULT NULL,
  `status` enum('planned','active','retreating','finished') NOT NULL DEFAULT 'planned',
  `attack_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `started_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `finished_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_universe_status` (`universe`,`status`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_planet` (`planet_id`),
  KEY `idx_coordinates` (`universe`,`galaxy`,`system`,`planet`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_production_bonuses` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(10) UNSIGNED NOT NULL,
  `report_id` varchar(128) NOT NULL,
  `attacker_id` int(10) UNSIGNED NOT NULL,
  `planet_id` int(10) UNSIGNED NOT NULL,
  `variant` tinyint(3) UNSIGNED NOT NULL,
  `percent` smallint(5) UNSIGNED NOT NULL,
  `starts_at` int(10) UNSIGNED NOT NULL,
  `ends_at` int(10) UNSIGNED NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `one_bonus_per_battle` (`universe`,`report_id`,`attacker_id`),
  KEY `by_planet_time` (`universe`,`planet_id`,`starts_at`,`ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_reaction_settings` (
  `universe` int(11) NOT NULL,
  `config_json` longtext NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  `updated_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_reaction_test` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `event_id` bigint(20) UNSIGNED NOT NULL,
  `report_id` varchar(64) NOT NULL,
  `attacker_id` int(11) NOT NULL,
  `reaction_type` varchar(32) NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_attacker` (`universe`,`report_id`,`attacker_id`),
  KEY `idx_cooldown` (`universe`,`attacker_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_reward_payouts` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `report_id` varchar(64) NOT NULL,
  `attacker_id` int(11) NOT NULL,
  `planet_id` int(11) NOT NULL,
  `metal` bigint(20) NOT NULL,
  `crystal` bigint(20) NOT NULL,
  `deuterium` bigint(20) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'reserved',
  `created_at` int(10) UNSIGNED NOT NULL,
  `paid_at` int(10) UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_once` (`universe`,`report_id`,`attacker_id`),
  KEY `idx_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%alien_settings` (
  `universe` int(10) UNSIGNED NOT NULL,
  `event_duration_days` int(10) UNSIGNED NOT NULL DEFAULT 5,
  `players_per_planet` int(10) UNSIGNED NOT NULL DEFAULT 5,
  `max_player_attacks` int(10) UNSIGNED NOT NULL DEFAULT 3,
  `alien_attacks_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `sabotage_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `sabotage_duration_hours` int(10) UNSIGNED NOT NULL DEFAULT 24,
  `sabotage_production_loss` int(10) UNSIGNED NOT NULL DEFAULT 30,
  `sabotage_top_rank` int(10) UNSIGNED NOT NULL DEFAULT 10,
  `created_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `level_profiles` longtext DEFAULT NULL,
  `real_counterattacks_enabled` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `%PREFIX%aks` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%aks` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alliance` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%alliance` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alliance_points` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%alliance_points` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alliance_ranks` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%alliance_ranks` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alliance_request` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%alliance_request` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%banned` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%banned` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%bonus` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%bonus` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%buddy` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%buddy` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%buddy_request` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%buddy_request` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%colony_settings` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%colony_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%config` MODIFY COLUMN `VERSION` varchar(32) NOT NULL;
ALTER TABLE `%PREFIX%config` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%cronjobs` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%cronjobs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%cronjobs_log` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%cronjobs_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%diplo` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%diplo` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%fleet_event` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%fleet_event` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%fleets` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%fleets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%log` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%log_fleets` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%log_fleets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%lostpassword` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%lostpassword` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%messages` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%messages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%multi` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%multi` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%news` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%news` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%notes` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%notes` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%planets` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%planets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%quests_categories` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%quests_categories` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%quests_lists` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%quests_lists` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%quests_users` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%quests_users` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%raports` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%raports` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%records` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%records` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%remember_me` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%remember_me` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%session` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%session` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%shortcuts` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%shortcuts` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%spy_bot_targets` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%spy_bot_targets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%system` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%system` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%ticket` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%ticket` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%ticket_answer` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%ticket_answer` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%ticket_category` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%ticket_category` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%topkb` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%topkb` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%trades` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%trades` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%user_points` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%user_points` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%users` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%users` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%users_to_acs` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%users_to_acs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%users_to_topkb` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%users_to_topkb` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%users_valid` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%users_valid` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%vars` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%vars` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%vars_rapidfirev3` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%vars_rapidfirev3` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%vars_requriements` ENGINE=InnoDB;
ALTER TABLE `%PREFIX%vars_requriements` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_attack_launches` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_bonus_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_counterattacks` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_energy_sabotage_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_energy_sabotages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_events` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_production_bonuses` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_reaction_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_reaction_test` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_reward_payouts` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%alien_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `%PREFIX%users` MODIFY `password` varchar(255) NOT NULL DEFAULT '';

ALTER TABLE `%PREFIX%users_valid` MODIFY `password` varchar(255) NOT NULL;

ALTER TABLE `%PREFIX%planets` ADD UNIQUE INDEX IF NOT EXISTS `unique_planet_coordinates` (`universe`,`galaxy`,`system`,`planet`,`planet_type`);

-- Legacy Rapidfire data is not used by BattleV3; leave it in place during this first upgrade test.

INSERT INTO `%PREFIX%cronjobs` (`name`,`isActive`,`min`,`hours`,`dom`,`month`,`dow`,`class`,`nextTime`,`lock`) SELECT 'aialien',0,'*/5','*','*','*','*','cron_ai_alien',0,NULL WHERE NOT EXISTS (SELECT 1 FROM `%PREFIX%cronjobs` WHERE `class`='cron_ai_alien');

-- Initialize missing Alien settings for existing universes
INSERT INTO `%PREFIX%alien_settings`
    (universe, created_at, updated_at)
SELECT uni, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM `%PREFIX%config` AS c
WHERE NOT EXISTS (
    SELECT 1 FROM `%PREFIX%alien_settings` AS a
    WHERE a.universe = c.uni
);
