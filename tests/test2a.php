<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
// Executed inside steamnova-web with /var/www/html as cwd; also works in local game directory.
require 'includes/classes/Database.class.php';
require 'includes/classes/security/PasswordService.class.php';
require 'includes/classes/security/TokenService.class.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAILED: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}

check(PasswordService::isSupported(), 'Argon2id available');
$password = '  Test & <" > Übung 2026  ';
$hash = PasswordService::hashNew($password);
check(password_get_info($hash)['algoName'] === 'argon2id' && strlen($hash) <= 255, 'Argon2id format and column width');
check(PasswordService::verify($password, $hash), 'Exact password including spaces, Unicode and punctuation');
check(!PasswordService::verify(trim($password), $hash), 'Trimmed password rejected');
check(!PasswordService::verify('wrong', $hash), 'Incorrect password rejected');
check(PasswordService::hashNew($password) !== $hash, 'Independent random salts');
check(!PasswordService::needsRehash($hash), 'Current hash settings');
$legacy = password_hash('Legacy-test-password', PASSWORD_BCRYPT, ['cost' => 4]);
check(PasswordService::verify('Legacy-test-password', $legacy) && PasswordService::needsRehash($legacy), 'Bcrypt primitive compatibility');
check(PasswordService::validateNew('short') === 'too_short', 'Minimum password length');
check(PasswordService::validateNew(str_repeat('ü', 128)) === null, '128 Unicode characters allowed');
check(PasswordService::validateNew(str_repeat('a', 129)) === 'too_long', 'Maximum password length');
check(PasswordService::validateNew("bad\0input") === 'invalid' && PasswordService::validateNew("\xff") === 'invalid', 'Invalid byte sequences rejected');
check(!PasswordService::verify([], $hash), 'Array input rejected');
$_POST['test_password'] = $password;
check(PasswordService::readPost('test_password') === $password, 'POST password unchanged');
$_POST['test_password'] = [];
check(PasswordService::readPost('test_password') === null, 'POST array rejected');
$token = TokenService::generate();
$digest = TokenService::digest($token);
check(strlen($token) === 64 && $token !== $digest && TokenService::verify($token, $digest), 'Token generation and digest');
check(!TokenService::verify(TokenService::generate(), $digest), 'Wrong token rejected');
check(!TokenService::verify([], $digest) && !TokenService::verify($token . "\n", $digest), 'Malformed token rejected');

// Fake PDO checks control flow without a database driver. Not a real SQL test.
final class TestPdo extends PDO
{
    public bool $active = false;
    public int $commits = 0;
    public int $rollbacks = 0;
    public function __construct() {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { $this->commits++; $this->active = false; return true; }
    public function rollBack(): bool { $this->rollbacks++; $this->active = false; return true; }
}
$mock = new TestPdo();
$class = new ReflectionClass(Database::class);
$db = $class->newInstanceWithoutConstructor();
$class->getProperty('dbHandle')->setValue($db, $mock);
check($db->transaction(static fn(Database $db): int => 42) === 42 && $mock->commits === 1, 'Transaction commit control flow');
try {
    $db->transaction(static function (): never { throw new DomainException('expected'); });
    throw new RuntimeException('Missing exception');
} catch (DomainException) {
    check($mock->rollbacks === 1 && !$mock->active, 'Transaction rollback on exception');
}
try {
    $db->transaction(static fn(): bool => false);
    throw new LogicException('Missing failure');
} catch (RuntimeException) {
    check($mock->rollbacks === 2, 'Transaction rollback on false');
}
try {
    $db->transaction(static fn(Database $db): mixed => $db->transaction(static fn(): int => 1));
    throw new RuntimeException('Missing nested transaction rejection');
} catch (LogicException) {
    check($mock->rollbacks === 3 && !$mock->active, 'Nested transaction rejected and outer rolled back');
}

if (getenv('STEAMNOVA_TEST_DB') !== '1') {
    echo "SKIP: Real MariaDB test (set STEAMNOVA_TEST_DB=1 inside Docker).\n";
    exit(0);
}
// Check the selected database BEFORE any writes. No permanent tables or player data changed.
$db = Database::get();
$pdo = $db->getHandle();
check($pdo->query('SELECT DATABASE()')->fetchColumn() === 'steamnova_test1', 'Correct test database selected');
$stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?) AND COLUMN_NAME = 'password' AND CHARACTER_MAXIMUM_LENGTH >= 255");
$stmt->execute([DB_PREFIX . 'users', DB_PREFIX . 'users_valid']);
check((int) $stmt->fetchColumn() === 2, 'Both password columns ready');
$table = 'sn_test2a_' . bin2hex(random_bytes(8));
$pdo->exec("CREATE TEMPORARY TABLE `$table` (id INT PRIMARY KEY) ENGINE=InnoDB");
try {
    $db->transaction(static function (Database $db) use ($table): void {
        $db->insert("INSERT INTO `$table` (id) VALUES (1)");
    });
    check((int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() === 1, 'MariaDB commit');
    try {
        $db->transaction(static function (Database $db) use ($table): never {
            $db->insert("INSERT INTO `$table` (id) VALUES (2)");
            throw new DomainException('expected rollback');
        });
        throw new RuntimeException('Missing rollback exception');
    } catch (DomainException) {
        check((int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() === 1, 'MariaDB rollback');
    }
} finally {
    $pdo->exec("DROP TEMPORARY TABLE `$table`");
}
echo "TEST 2A PASSED\n";
