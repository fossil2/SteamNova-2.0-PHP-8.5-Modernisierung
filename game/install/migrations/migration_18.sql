-- Current bans are keyed by user ID. Keep unmatched legacy metadata for inspection,
-- but never display or apply it as an active ban.
ALTER TABLE `%PREFIX%banned`
  ADD COLUMN `user_id` int(11) unsigned DEFAULT NULL AFTER `id`,
  MODIFY COLUMN `time` bigint NOT NULL DEFAULT 0,
  MODIFY COLUMN `longer` bigint NOT NULL DEFAULT 0,
  ADD UNIQUE KEY `banned_user` (`user_id`);
ALTER TABLE `%PREFIX%users`
  MODIFY COLUMN `banaday` bigint NOT NULL DEFAULT 0,
  ADD KEY `ban_expiry` (`bana`,`banaday`);

-- Only match a unique current account and its exact old deadline; retain the
-- most recent matching metadata row for each account.
UPDATE `%PREFIX%banned` b
JOIN (
    SELECT matched.user_id, MAX(matched.ban_id) AS ban_id
    FROM (
        SELECT b0.id AS ban_id, MIN(u.id) AS user_id
        FROM `%PREFIX%banned` b0
        JOIN `%PREFIX%users` u ON u.universe=b0.universe
             AND u.username=b0.who AND u.banaday=b0.longer AND u.bana<>0
        GROUP BY b0.id HAVING COUNT(*)=1
    ) matched GROUP BY matched.user_id
) chosen ON chosen.ban_id=b.id
SET b.user_id=chosen.user_id;

-- Convert the old 2038 permanent marker and preserve ambiguous flag-only
-- suspensions as permanent, rather than silently granting access.
UPDATE `%PREFIX%users` SET banaday=253402300799
WHERE bana<>0 AND (banaday=2147483647 OR banaday<=0);

UPDATE `%PREFIX%banned` b JOIN `%PREFIX%users` u ON u.id=b.user_id
SET b.longer=u.banaday, b.who=u.username;

-- Missing legacy metadata must not remove an existing suspension.
INSERT INTO `%PREFIX%banned` (user_id,who,theme,time,longer,author,email,universe)
SELECT u.id,u.username,'',UNIX_TIMESTAMP(),u.banaday,'','',u.universe
FROM `%PREFIX%users` u
LEFT JOIN `%PREFIX%banned` b ON b.user_id=u.id
WHERE u.bana<>0 AND b.user_id IS NULL;

-- Legacy bans did not revoke existing credentials; do so before any release.
DELETE s FROM `%PREFIX%session` s JOIN `%PREFIX%users` u ON u.id=s.userID WHERE u.bana<>0;
DELETE r FROM `%PREFIX%remember_me` r JOIN `%PREFIX%users` u ON u.id=r.user_id WHERE u.bana<>0;
DELETE r FROM `%PREFIX%lostpassword` r JOIN `%PREFIX%users` u ON u.id=r.userID WHERE u.bana<>0;
DELETE r FROM `%PREFIX%email_change` r JOIN `%PREFIX%users` u ON u.id=r.user_id WHERE u.bana<>0;

-- Expired suspensions are released by the locked runtime expiry service.

UPDATE `%PREFIX%config` SET `VERSION`='2.0.0-test2e3e';
