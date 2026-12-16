-- Add system ticket flag for automatic error reports
ALTER TABLE `%PREFIX%ticket`
ADD COLUMN IF NOT EXISTS `is_system` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0'
AFTER `categoryID`;