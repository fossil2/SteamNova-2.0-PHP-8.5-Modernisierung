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


require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
require_once ROOT_PATH . 'includes/classes/security/BanService.class.php';

class ShowBannedPage extends AbstractAdminPage
{
    public function __construct()
    {
        parent::__construct();
        if (!allowedTo('ShowBannedPage')) {
            throw new RuntimeException('Permission error!');
        }
    }

    /** Read paths use the same target scope as mutations. */
    private function candidates(?int $id = null): array
    {
        global $USER;
        $db = Database::get();
        $actor = (int)$USER['id'];
        $fresh = $db->selectSingle('SELECT authlevel,bana,is_bot,is_alien_npc FROM %%USERS%% WHERE id=:id',
            [':id'=>$actor]);
        if (!$fresh || (int)$fresh['authlevel'] <= AUTH_USR || (int)$fresh['bana'] !== 0
            || (int)$fresh['is_bot'] !== 0 || (int)$fresh['is_alien_npc'] !== 0) {
            return [];
        }
        $sql = 'SELECT u.id,u.username,u.bana,u.banaday,b.theme
                FROM %%USERS%% u LEFT JOIN %%BANNED%% b ON b.user_id=u.id AND b.universe=u.universe
                WHERE u.universe=:uni AND u.id<>:root AND u.id<>:actor AND u.is_bot=0 AND u.is_alien_npc=0';
        $params = [':uni'=>(int)Universe::getEmulated(), ':root'=>ROOT_USER, ':actor'=>$actor];
        if ($actor !== ROOT_USER) {
            $sql .= ' AND u.authlevel<:level';
            $params[':level'] = (int)$fresh['authlevel'];
        }
        if ($id !== null) {
            $sql .= ' AND u.id=:target';
            $params[':target'] = $id;
        }
        $order = ($_GET['order'] ?? null) === 'id' ? 'u.id' : 'u.username,u.id';
        return $db->select($sql . ' ORDER BY ' . $order, $params);
    }

    private function targetId(): ?int
    {
        $raw = $_POST['target_id'] ?? null;
        if (!is_string($raw) || !ctype_digit($raw)) {
            return null;
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        return $id === false ? null : $id;
    }

    public function show(): void
    {
        $players = $this->candidates();
        $banned = array_values(array_filter($players, static fn(array $p): bool => (int)$p['bana'] !== 0));
        if (($_GET['view'] ?? null) === 'banned') {
            $players = $banned;
        }
        $this->assign([
            'players'=>$players,
            'bannedPlayers'=>$banned,
            'usercount'=>count($players),
            'bancount'=>count($banned),
            'banDetailCsrf'=>CsrfService::issue('admin-ban-detail'),
            'unbanCsrf'=>CsrfService::issue('admin-unban'),
        ]);
        $this->display('page.banned.default.tpl');
    }

    public function userDetail(): void
    {
        global $LNG, $USER;
        $id = $this->targetId();
        if (!CsrfService::checkPost('admin-ban-detail') || $id === null) {
            $this->printMessage($LNG['bo_secure_denied']);
            return;
        }
        $row = $this->candidates($id)[0] ?? null;
        if (!$row) {
            $this->printMessage($LNG['bo_secure_denied']);
            return;
        }
        $until = (int)$row['banaday'];
        $this->assign([
            'target_id'=>$id,
            'name'=>$row['username'],
            'reason'=>$row['theme'] ?? '',
            'isBanned'=>(int)$row['bana'] !== 0,
            'banUntil'=>$until >= BanService::PERMANENT ? $LNG['bo_permanent']
                : ($until > 0 ? _date($LNG['php_tdformat'], $until, $USER['timezone']) : '-'),
            'banCsrf'=>CsrfService::issue('admin-ban'),
        ]);
        $this->display('page.banned.detail.tpl');
    }

    public function banUser(): void
    {
        $this->change(false);
    }

    public function unbanUser(): void
    {
        $this->change(true);
    }

    private function change(bool $remove): void
    {
        global $LNG, $USER;
        if (!CsrfService::checkPost($remove ? 'admin-unban' : 'admin-ban')) {
            $this->printMessage(AuthGate::text('csrf'));
            return;
        }
        $id = $this->targetId();
        if ($id === null) {
            $this->printMessage($LNG['bo_secure_denied']);
            return;
        }
        try {
            if (!RateLimiter::allow('admin_ban', (string)$USER['id'], Session::getClientIp())) {
                $this->printMessage(AuthGate::text('limit'));
                return;
            }
            $actor = (int)$USER['id'];
            $uni = (int)Universe::getEmulated();
            $password = PasswordService::readPost('adminPassword');
            if ($remove) {
                $result = BanService::remove($actor, $id, $uni, $password, session_id());
            } else {
                $duration = BanService::duration($_POST);
                if ($duration === false) {
                    $this->printMessage($LNG['bo_secure_invalid']);
                    return;
                }
                $result = BanService::set($actor, $id, $uni, $_POST['ban_reason'] ?? null, $duration, $password, session_id());
            }
        } catch (Throwable $e) {
            error_log('[Admin suspension] ' . get_class($e));
            $this->printMessage($LNG['bo_secure_error']);
            return;
        }
        $key = match ($result) {
            'changed'=>'bo_secure_changed',
            'removed'=>'bo_secure_removed',
            'unchanged'=>'bo_secure_unchanged',
            'invalid'=>'bo_secure_invalid',
            default=>'bo_secure_denied',
        };
        $this->printMessage($LNG[$key]);
    }
}
