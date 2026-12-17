-- Remove obsolete external authentication system
DROP TABLE IF EXISTS `%PREFIX%users_to_extauth`;

ALTER TABLE `%PREFIX%users_valid`
DROP COLUMN IF EXISTS `externalAuthUID`;

ALTER TABLE `%PREFIX%users_valid`
DROP COLUMN IF EXISTS `externalAuthMethod`;
