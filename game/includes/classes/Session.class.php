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

/** SteamNova session lifecycle; server-side DB authorization plus PHP session data. */
class Session
{
    private static ?self $obj = null;
    private static bool $iniSet = false;
    private array $data = [];
    private bool $deleted = false;
    private const ADMIN_IDLE = 900;

    public static function init(): bool
    {
        if (self::$iniSet) { return false; }
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('Session started before initialization.');
        }
        self::$iniSet = true;
        ini_set('session.use_cookies', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.serialize_handler', 'php');
        ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '1000');
        ini_set('session.save_path', CACHE_PATH . 'sessions');
        session_name('SteamNovaSession');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => self::cookiePath(), 'secure' => HTTPS,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_cache_limiter('nocache');
        return true;
    }

    private static function cookiePath(): string
    {
        $path = MODE === 'INSTALL' ? dirname(rtrim(HTTP_ROOT, '/')) : HTTP_ROOT;
        return rtrim($path, '/') . '/';
    }

    public static function getClientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : 'UNKNOWN';
    }

    public static function create(): self { return self::load(); }

    public static function load(): self
    {
        if (self::$obj === null) {
            self::init();
            if (!session_start()) { throw new RuntimeException('Cannot start session.'); }
            self::$obj = new self();
            $stored = $_SESSION['steam_auth'] ?? null;
            if (is_array($stored)) { self::$obj->data = $stored; }
            register_shutdown_function([self::$obj, 'save']);
        }
        return self::$obj;
    }

    public static function existsActiveSession(): bool { return self::$obj !== null; }

    public function __get($name): mixed
    {
        if ($name === 'adminAccess') {
            return ($this->data['adminAccess'] ?? 0) === 1
                && (int) ($this->data['adminLastActivity'] ?? 0) > time() - self::ADMIN_IDLE ? 1 : 0;
        }
        return $this->data[$name] ?? null;
    }
    public function __isset($name): bool { return $this->__get($name) !== null; }
    public function __set($name, $value): void
    {
        if (in_array($name, ['userId', 'adminAccess', 'adminLastActivity', 'sessionId', 'lastActivity'], true)) {
            throw new LogicException('Use explicit authentication methods.');
        }
        $this->data[$name] = $value;
    }

    public function authenticate(int $userId, int $planetId = 0, #[SensitiveParameter] ?string $expectedHash = null, ?int $universe = null, bool $ordinaryOnly = false): void
    {
        if ($userId <= 0 || session_status() !== PHP_SESSION_ACTIVE || $this->deleted) {
            throw new LogicException('Cannot authenticate session.');
        }
        $old = session_id();
        $_SESSION = [];
        $this->data = [];
        if (!session_regenerate_id(true)) { throw new RuntimeException('Cannot rotate session.'); }
        $now = time();
        Database::get()->transaction(function ($db) use ($old, $userId, $now, $expectedHash, $universe, $ordinaryOnly): void {
            if ($expectedHash !== null) {
                $row = $db->selectSingle('SELECT password,authlevel,is_bot,is_alien_npc,bana FROM %%USERS%% WHERE id=:uid AND universe=:uni FOR UPDATE', [':uid'=>$userId,':uni'=>$universe]);
                if (!$row || !hash_equals($expectedHash,$row['password']) || (int)$row['is_bot']!==0 || (int)$row['is_alien_npc']!==0 || (int)$row['bana']!==0 || ($ordinaryOnly && (int)$row['authlevel']!==AUTH_USR)) {
                    throw new RuntimeException('Account changed before session registration.');
                }
            }
            $db->delete('DELETE FROM %%SESSION%% WHERE sessionID = :id', [':id' => $old]);
            if (PREVENT_MULTISESSIONS) {
                $db->delete('DELETE FROM %%SESSION%% WHERE userID = :uid', [':uid' => $userId]);
            }
            if (!$db->insert('INSERT INTO %%SESSION%% (sessionID,userID,lastonline,created,userIP) VALUES (:id,:uid,:seen,:created,:ip)',
                [':id' => session_id(), ':uid' => $userId, ':seen' => $now, ':created' => $now, ':ip' => self::getClientIp()])) {
                throw new RuntimeException('Session registration failed.');
            }
        });
        $this->data = ['userId' => $userId, 'planetId' => $planetId, 'adminAccess' => 0, 'lastActivity' => $now];
        $_SESSION['steam_auth'] = $this->data;
    }

    public function elevateAdmin(): void
    {
        if (!$this->isValidSession() || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Valid player session required.');
        }
        $old = session_id();
        $this->clearAdmin();
        if (!session_regenerate_id(true)) { throw new RuntimeException('Cannot rotate admin session.'); }
        $db = Database::get();
        $db->update('UPDATE %%SESSION%% SET sessionID = :new WHERE sessionID = :old AND userID = :uid',
            [':new' => session_id(), ':old' => $old, ':uid' => $this->data['userId']]);
        if ($db->rowCount() !== 1) { $this->data = []; throw new RuntimeException('Session was revoked.'); }
        unset($_SESSION['csrf_v2']);
        $this->data['adminAccess'] = 1;
        $this->data['adminLastActivity'] = time();
        $_SESSION['steam_auth'] = $this->data;
    }

    public function clearAdmin(): void
    {
        $this->data['adminAccess'] = 0;
        unset($this->data['adminLastActivity']);
        unset($_SESSION['csrf_v2']['admin']);
    }

    public function touchAdmin(): void
    {
        if ($this->adminAccess === 1) { $this->data['adminLastActivity'] = time(); }
        else { $this->clearAdmin(); }
    }

    public function isValidSession(): bool
    {
        if ($this->deleted || empty($this->data['userId']) || session_id() === '') { return false; }
        $cutoff = time() - SESSION_LIFETIME;
        $row = Database::get()->selectSingle('SELECT sessionID FROM %%SESSION%% WHERE sessionID = :id AND userID = :uid AND created > :created AND lastonline > :seen',
            [':id' => session_id(), ':uid' => $this->data['userId'], ':created' => $cutoff, ':seen' => $cutoff]);
        return is_array($row);
    }

    public function save(): void
    {
        if ($this->deleted || session_status() !== PHP_SESSION_ACTIVE) { return; }
        if (!empty($this->data['userId'])) {
            if (!$this->isValidSession()) {
                $this->delete();
                return;
            }
            $now = time();
            $db = Database::get();
            // Never REPLACE/INSERT during save: revoked rows cannot be resurrected.
            $db->update('UPDATE %%SESSION%% SET lastonline = :seen, userIP = :ip WHERE sessionID = :id AND userID = :uid',
                [':seen' => $now, ':ip' => self::getClientIp(), ':id' => session_id(), ':uid' => $this->data['userId']]);
            $db->update('UPDATE %%USERS%% SET onlinetime = :seen, user_lastip = :ip, inactive_mail = 0 WHERE id = :uid',
                [':seen' => $now, ':ip' => self::getClientIp(), ':uid' => $this->data['userId']]);
            $this->data['lastActivity'] = $now;
        }
        $_SESSION['steam_auth'] = $this->data;
        // PHP closes/writes the file at request end. Explicit save must not close it mid-request.
    }

    public function delete(): void
    {
        if ($this->deleted) { return; }
        $this->deleted = true;
        $id = session_id();
        $this->data = [];
        $_SESSION = [];
        try {
            if ($id !== '') {
                Database::get()->delete('DELETE FROM %%SESSION%% WHERE sessionID = :id', [':id' => $id]);
            }
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) { session_destroy(); }
            if (!headers_sent()) {
                setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => self::cookiePath(), 'secure' => HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
            }
        }
    }

    public function selectActivePlanet(): void
    {
        $planetId = HTTP::_GP('cp', 0);
        if ($planetId > 0 && !empty($this->data['userId'])) {
            $owned = Database::get()->selectSingle('SELECT id FROM %%PLANETS%% WHERE id = :pid AND id_owner = :uid',
                [':pid' => $planetId, ':uid' => $this->data['userId']], 'id');
            if ($owned) { $this->data['planetId'] = (int) $owned; }
        }
    }
}
