-- Add a separate, expiring, two-code email change request.
-- Existing email addresses and the legacy setmail column remain untouched.
CREATE TABLE IF NOT EXISTS `%PREFIX%email_change` (
  `user_id` int(10) unsigned NOT NULL,
  `universe` int(10) unsigned NOT NULL,
  `request_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email_snapshot` varchar(64) NOT NULL,
  `old_email` varchar(64) NOT NULL,
  `new_email` varchar(64) NOT NULL,
  `credential_digest` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `old_digest` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `new_digest` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` bigint unsigned NOT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email_change_request` (`request_id`),
  KEY `email_change_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
UPDATE `%PREFIX%config` SET `VERSION` = '2.0.0-test2e2';
