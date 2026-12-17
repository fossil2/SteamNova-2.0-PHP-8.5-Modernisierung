-- Test 2C: old pending activations and sessions cannot be retained.
DELETE FROM `%PREFIX%users_valid`;
DELETE FROM `%PREFIX%session`;
DELETE FROM `%PREFIX%remember_me`;
DELETE FROM `%PREFIX%lostpassword`;
ALTER TABLE `%PREFIX%users` DROP COLUMN IF EXISTS `user_secret_question_id`, DROP COLUMN IF EXISTS `user_secret_question_answer`;
ALTER TABLE `%PREFIX%users_valid` DROP COLUMN IF EXISTS `user_secret_question_id`, DROP COLUMN IF EXISTS `user_secret_question_answer`, MODIFY COLUMN `validationKey` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, DROP PRIMARY KEY, ADD PRIMARY KEY (`validationID`), ADD UNIQUE KEY `activation_digest` (`validationKey`), ADD KEY `activation_expiry` (`date`);
ALTER TABLE `%PREFIX%config` DROP COLUMN IF EXISTS `recover_password_with_secret_question`, DROP COLUMN IF EXISTS `password_recover_type`;
