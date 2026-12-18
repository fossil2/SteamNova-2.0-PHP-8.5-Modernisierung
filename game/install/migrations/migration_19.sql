-- Consolidate Alien configuration, preserving the legacy tables as a rollback
-- snapshot. No fleet, event, effect or payout data is touched.
-- New NULL sections represent absent legacy rows and runtime behavior is unchanged.
ALTER TABLE `%PREFIX%alien_settings`
  ADD COLUMN IF NOT EXISTS `reaction_config` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `reaction_config_created_at` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `reaction_config_updated_at` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `bonus_config` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `bonus_config_created_at` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `bonus_config_updated_at` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `energy_sabotage_config` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `energy_sabotage_config_created_at` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `energy_sabotage_config_updated_at` int(10) UNSIGNED DEFAULT NULL;

-- reaction: also preserve configured universes without a central settings row.
INSERT INTO `%PREFIX%alien_settings` (universe, created_at, updated_at)
SELECT src.universe, src.created_at, src.updated_at
FROM `%PREFIX%alien_reaction_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL;

UPDATE `%PREFIX%alien_settings` s
JOIN `%PREFIX%alien_reaction_settings` src ON src.universe=s.universe
SET s.`reaction_config`=src.config_json,
    s.`reaction_config_created_at`=src.created_at,
    s.`reaction_config_updated_at`=src.updated_at
WHERE s.`reaction_config` IS NULL;

-- bonus: also preserve configured universes without a central settings row.
INSERT INTO `%PREFIX%alien_settings` (universe, created_at, updated_at)
SELECT src.universe, src.created_at, src.updated_at
FROM `%PREFIX%alien_bonus_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL;

UPDATE `%PREFIX%alien_settings` s
JOIN `%PREFIX%alien_bonus_settings` src ON src.universe=s.universe
SET s.`bonus_config`=src.config_json,
    s.`bonus_config_created_at`=src.created_at,
    s.`bonus_config_updated_at`=src.updated_at
WHERE s.`bonus_config` IS NULL;

-- energy_sabotage: also preserve configured universes without a central settings row.
INSERT INTO `%PREFIX%alien_settings` (universe, created_at, updated_at)
SELECT src.universe, src.created_at, src.updated_at
FROM `%PREFIX%alien_energy_sabotage_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL;

UPDATE `%PREFIX%alien_settings` s
JOIN `%PREFIX%alien_energy_sabotage_settings` src ON src.universe=s.universe
SET s.`energy_sabotage_config`=src.config_json,
    s.`energy_sabotage_config_created_at`=src.created_at,
    s.`energy_sabotage_config_updated_at`=src.updated_at
WHERE s.`energy_sabotage_config` IS NULL;

UPDATE `%PREFIX%config` SET `VERSION`='2.0.0-test3a';
