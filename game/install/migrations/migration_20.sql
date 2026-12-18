-- Remove only the legacy configuration snapshots after migration 19.
-- A duplicate primary-key insertion aborts the batch if any legacy section
-- is missing from the central table or lacks valid JSON or its timestamps.
-- This temporary guard does not change any persistent game data.
DROP TEMPORARY TABLE IF EXISTS `%PREFIX%alien_m20_guard`;
CREATE TEMPORARY TABLE `%PREFIX%alien_m20_guard` (
    `migration_coverage_missing` tinyint NOT NULL PRIMARY KEY
) ENGINE=InnoDB;
INSERT INTO `%PREFIX%alien_m20_guard` VALUES (1);

INSERT INTO `%PREFIX%alien_m20_guard`
SELECT 1
FROM `%PREFIX%alien_reaction_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL
   OR s.`reaction_config` IS NULL
   OR JSON_VALID(s.`reaction_config`) <> 1
   OR s.`reaction_config_created_at` IS NULL
   OR s.`reaction_config_updated_at` IS NULL
LIMIT 1;

INSERT INTO `%PREFIX%alien_m20_guard`
SELECT 1
FROM `%PREFIX%alien_bonus_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL
   OR s.`bonus_config` IS NULL
   OR JSON_VALID(s.`bonus_config`) <> 1
   OR s.`bonus_config_created_at` IS NULL
   OR s.`bonus_config_updated_at` IS NULL
LIMIT 1;

INSERT INTO `%PREFIX%alien_m20_guard`
SELECT 1
FROM `%PREFIX%alien_energy_sabotage_settings` src
LEFT JOIN `%PREFIX%alien_settings` s ON s.universe=src.universe
WHERE s.universe IS NULL
   OR s.`energy_sabotage_config` IS NULL
   OR JSON_VALID(s.`energy_sabotage_config`) <> 1
   OR s.`energy_sabotage_config_created_at` IS NULL
   OR s.`energy_sabotage_config_updated_at` IS NULL
LIMIT 1;

DROP TEMPORARY TABLE `%PREFIX%alien_m20_guard`;

-- Guard passed. The central configuration is now the sole source of truth.
-- All events, queues, launch journals, effects and payout journals stay intact.
DROP TABLE
    `%PREFIX%alien_reaction_settings`,
    `%PREFIX%alien_bonus_settings`,
    `%PREFIX%alien_energy_sabotage_settings`;

UPDATE `%PREFIX%config` SET `VERSION`='2.0.0-test3b';
