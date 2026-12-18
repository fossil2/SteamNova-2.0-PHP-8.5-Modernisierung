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

require_once ROOT_PATH . 'includes/classes/security/BanService.class.php';

class ShowBanListPage extends AbstractLoginPage
{
	public static $requireModule = MODULE_BANLIST;

	function __construct()
	{
		parent::__construct();
	}

	function show()
	{
		global $LNG;

		$db = Database::get();

		$page  		= HTTP::_GP('side', 1);

		$now = time();
		$sql = "SELECT COUNT(*) AS count FROM %%BANNED%% b JOIN %%USERS%% u ON u.id=b.user_id AND u.universe=b.universe WHERE b.universe=:universe AND u.bana<>0 AND u.banaday>:now;";

		$banCount = $db->selectSingle($sql, array(
			':universe'	=> Universe::current(),
            ':now' => $now,
		), 'count');

		$maxPage	= max(1, (int)ceil($banCount / BANNED_USERS_PER_PAGE));
		$page		= max(1, min($page, $maxPage));

		$sql = "SELECT u.username AS who,u.banaday AS longer,b.theme,b.time,b.author FROM %%BANNED%% b JOIN %%USERS%% u ON u.id=b.user_id AND u.universe=b.universe WHERE b.universe=:universe AND u.bana<>0 AND u.banaday>:now ORDER BY b.time DESC,b.id DESC LIMIT :offset,:limit;";
		$banResult = $db->select($sql, array(
			':universe'	=> Universe::current(),
            ':now' => $now,
			':offset'	=> (($page - 1) * BANNED_USERS_PER_PAGE),
			':limit'	=> BANNED_USERS_PER_PAGE
		));

		$banList	= array();

		foreach($banResult as $banRow)
		{
			$banList[]	= array(
				'player'	=> $banRow['who'],
				'theme'		=> $banRow['theme'],
				'from'		=> _date($LNG['php_tdformat'], $banRow['time'], Config::get()->timezone),
				'to'		=> (int)$banRow['longer'] >= BanService::PERMANENT ? '∞' : _date($LNG['php_tdformat'], $banRow['longer'], Config::get()->timezone),
				'admin'		=> $banRow['author'],
			);
		}

		$universeSelect	= $this->getUniverseSelector();
		$this->assign(array(
			'universeSelect'	=> $universeSelect,
			'banList'			=> $banList,
			'banCount'			=> $banCount,
			'pageNumber'				=> $page,
			'maxPage'			=> $maxPage,
		));

		$this->display('page.banList.default.tpl');
	}
}
