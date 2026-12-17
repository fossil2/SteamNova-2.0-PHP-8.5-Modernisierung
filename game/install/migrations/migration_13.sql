-- Test 2B: discard old authentication state. No user account is deleted.
CREATE TABLE IF NOT EXISTS `%PREFIX%auth_rate_limit` (
  `bucket_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `window_start` bigint unsigned NOT NULL,
  `attempts` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`bucket_key`),
  KEY `window_start` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DELETE FROM `%PREFIX%session`;
DELETE FROM `%PREFIX%remember_me`;
DELETE FROM `%PREFIX%lostpassword`;
ALTER TABLE `%PREFIX%session`
  MODIFY COLUMN `sessionID` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ADD INDEX IF NOT EXISTS `userID` (`userID`),
  ADD INDEX IF NOT EXISTS `lastonline` (`lastonline`);
