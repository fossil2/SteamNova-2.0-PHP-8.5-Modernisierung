-- Test 2D1: remove the obsolete external tracking job and only its logs.
DELETE l FROM `%PREFIX%cronjobs_log` AS l
INNER JOIN `%PREFIX%cronjobs` AS j ON j.cronjobID = l.cronjobId
WHERE j.class = 'TrackingCronjob';
DELETE FROM `%PREFIX%cronjobs` WHERE class = 'TrackingCronjob';
UPDATE `%PREFIX%config` SET `VERSION` = '2.0.0-test2d1';
