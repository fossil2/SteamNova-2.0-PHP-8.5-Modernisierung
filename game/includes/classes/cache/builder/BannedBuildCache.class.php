<?php

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.x Koray Karakuş <koraykarakus@yahoo.com>
 * @link https://github.com/jkroepke/2Moons
 */

class BannedBuildCache implements BuildCache
{
    function buildCache()
    {
        $rows = Database::get()->select('SELECT id AS userID,banaday AS banTime FROM %%USERS%%
            WHERE bana<>0 AND banaday>:now', [':now'=>time()]);
        $bans = [];
        foreach ($rows as $row) {
            $bans[(int)$row['userID']] = (object)$row;
        }
        return $bans;
    }
}
