-- Drop Facebook configuration columns
ALTER TABLE `%PREFIX%config` DROP COLUMN IF EXISTS `fb_on`;
ALTER TABLE `%PREFIX%config` DROP COLUMN IF EXISTS `fb_apikey`;
ALTER TABLE `%PREFIX%config` DROP COLUMN IF EXISTS `fb_skey`;
