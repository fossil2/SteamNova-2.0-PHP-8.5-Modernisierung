-- Old authentication tokens are deliberately invalidated. Accounts and sessions are preserved.
DROP TABLE IF EXISTS `%PREFIX%lostpassword`;
CREATE TABLE `%PREFIX%lostpassword` (
  `userID` int(10) unsigned NOT NULL,
  `universe` int(10) unsigned NOT NULL,
  `token_digest` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email_snapshot` varchar(64) NOT NULL,
  `expires_at` bigint unsigned NOT NULL,
  PRIMARY KEY (`userID`),
  UNIQUE KEY `reset_digest` (`token_digest`),
  KEY `reset_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `%PREFIX%remember_me`;
CREATE TABLE `%PREFIX%remember_me` (
  `selector` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_digest` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `universe` int(10) unsigned NOT NULL,
  `expires_at` bigint unsigned NOT NULL,
  PRIMARY KEY (`selector`),
  UNIQUE KEY `remember_digest` (`token_digest`),
  KEY `remember_user` (`user_id`),
  KEY `remember_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
UPDATE `%PREFIX%config` SET `VERSION` = '2.0.0-test2d2b';
