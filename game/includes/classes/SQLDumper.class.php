<?php
/**
 * 2Moons by Jan-Otto Kröpke 2009-2016
 * Copyright 2009 Lucky, 2016 Jan-Otto Kröpke
 * 1.8.x Koray Karakuş — MIT license (see LICENSE).
 * SteamNova 2.0: PDO backup and restore, without external programs.
 */
class SQLDumper
{
    private const MAGIC = "-- SteamNova SQL backup v1\n";
    private const MODE = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO';

    public function dumpTablesToFile($dbTables, $filePath): bool
    {
        $this->setTimeLimit();
        $pdo = $this->connection();
        $tables = $this->validateTables($pdo, $dbTables);
        $directory = realpath(dirname($filePath));
        if ($directory === false || !is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException('Backup directory is missing or not writable.');
        }
        $target = $directory . DIRECTORY_SEPARATOR . basename($filePath);
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('Backup file already exists. Retry with a new filename.');
        }
        $temp = $target . '.' . bin2hex(random_bytes(12)) . '.part';
        $file = fopen($temp, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot create temporary backup file.');
        }
        $locked = false;
        $published = false;
        $state = null;
        try {
            if (!chmod($temp, 0600)) {
                throw new RuntimeException('Cannot protect temporary backup file.');
            }
            $state = $this->sessionState($pdo);
            $pdo->exec("SET SESSION time_zone = '+00:00'");
            $pdo->exec("SET SESSION sql_mode = '" . self::MODE . "'");
            // MyISAM is not transactional. Hold READ locks across all selected tables.
            // Fail rather than report an inconsistent backup as successful.
            $locks = array_map(fn($name) => $this->identifier($name) . ' READ', $tables);
            $pdo->exec('LOCK TABLES ' . implode(', ', $locks));
            $locked = true;
            $hash = hash_init('sha256');
            $metadata = json_encode([
                'database' => DB_NAME, 'prefix' => DB_PREFIX, 'tables' => $tables,
            ], JSON_THROW_ON_ERROR);
            $this->writeHashed($file, $hash, self::MAGIC . '-- SN-META ' . base64_encode($metadata) . "\n");
            foreach ($this->headerStatements() as $sql) {
                $this->writeStatement($file, $hash, $sql);
            }
            foreach ($tables as $table) {
                $this->dumpTable($pdo, $file, $hash, $table);
            }
            foreach ($this->footerStatements() as $sql) {
                $this->writeStatement($file, $hash, $sql);
            }
            $this->writeAll($file, '-- SN-END ' . hash_final($hash) . "\n");
            if (!fflush($file)) {
                throw new RuntimeException('Cannot flush backup file.');
            }
            if (function_exists('fsync') && !fsync($file)) {
                throw new RuntimeException('Cannot synchronize backup file.');
            }
            if (!fclose($file)) {
                throw new RuntimeException('Cannot close backup file.');
            }
            $file = null;
            $pdo->exec('UNLOCK TABLES');
            $locked = false;
            $this->restoreSession($pdo, $state);
            $state = null;
            // Verify the exact file before making it available to callers.
            $check = fopen($temp, 'rb');
            if ($check === false) {
                throw new RuntimeException('Cannot reopen backup for verification.');
            }
            try {
                $this->scan($check);
            } finally {
                fclose($check);
            }
            // Hard link publishes atomically without overwriting an existing backup.
            // On hosts that disable hard links, fail explicitly instead of overwriting.
            if (function_exists('link')) {
                if (!link($temp, $target)) {
                    throw new RuntimeException('Cannot publish backup file.');
                }
                $published = true;
                unlink($temp);
            } else {
                // Hosting environments may disable link(); avoid overwriting a file
                // from another request by reserving the name exclusively.
                $reservation = fopen($target, 'xb');
                if ($reservation === false) {
                    throw new RuntimeException('Cannot reserve backup filename.');
                }
                fclose($reservation);
                try {
                    if (!rename($temp, $target)) {
                        throw new RuntimeException('Cannot publish backup file.');
                    }
                    $published = true;
                } finally {
                    if (!$published && is_file($target)) {
                        unlink($target);
                    }
                }
            }
            return true;
        } finally {
            try {
                if ($locked) {
                    $pdo->exec('UNLOCK TABLES');
                }
            } finally {
                try {
                    if ($state !== null) {
                        $this->restoreSession($pdo, $state);
                    }
                } finally {
                    if (is_resource($file)) {
                        fclose($file);
                    }
                    if (!$published && is_file($temp)) {
                        unlink($temp);
                    }
                }
            }
        }
    }

    public function restoreDatabase($filePath): bool
    {
        $this->setTimeLimit();
        $pdo = $this->connection();
        if (!is_file($filePath) || !is_readable($filePath) || is_link($filePath)) {
            throw new RuntimeException('Backup file is missing, unreadable or a symbolic link.');
        }
        $file = fopen($filePath, 'rb');
        if ($file === false) {
            throw new RuntimeException('Cannot open backup file.');
        }
        $state = null;
        try {
            if (!flock($file, LOCK_SH)) {
                throw new RuntimeException('Cannot lock backup file for reading.');
            }
            // First pass: verify framing, checksum, footer and target database.
            $this->scan($file);
            $state = $this->sessionState($pdo);
            // Second pass: execute only after successful full verification.
            // MySQL DDL is not transactional; maintenance mode is required.
            $number = 0;
            $this->scan($file, function (string $sql) use ($pdo, &$number): void {
                ++$number;
                try {
                    if ($pdo->exec($sql) === false) {
                        throw new RuntimeException('PDO execution returned false.');
                    }
                } catch (Throwable $e) {
                    throw new RuntimeException('Restore stopped at statement ' . $number . '. Database may be partially restored; keep the backup.', 0, $e);
                }
            });
            return true;
        } finally {
            try {
                if ($state !== null) {
                    $this->restoreSession($pdo, $state);
                }
            } finally {
                fclose($file);
            }
        }
    }

    private function connection(): PDO
    {
        $pdo = Database::get()->getHandle();
        if (!$pdo instanceof PDO || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('MySQL PDO connection required.');
        }
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Backup/restore cannot run inside a transaction.');
        }
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== DB_NAME || DB_PREFIX === '') {
            throw new RuntimeException('Unexpected database or empty table prefix.');
        }
        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('PDO exception mode is required.');
        }
        return $pdo;
    }

    private function setTimeLimit(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
    }

    private function identifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private function validateTables(PDO $pdo, $dbTables): array
    {
        if (!is_array($dbTables) || !$dbTables) {
            throw new RuntimeException('No tables selected for backup.');
        }
        $available = [];
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
            $available[$row[0]] = $row[1];
        }
        $tables = [];
        foreach ($dbTables as $name) {
            if (!is_string($name) || !str_starts_with($name, DB_PREFIX) ||
                ($available[$name] ?? null) !== 'BASE TABLE') {
                throw new RuntimeException('Invalid or unsupported table in backup selection.');
            }
            $tables[$name] = $name;
        }
        // Triggers are not included in this table-only format. Reject visible ones.
        foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $trigger) {
            if (isset($tables[$trigger['Table']])) {
                throw new RuntimeException('Backup of tables with triggers is not supported.');
            }
        }
        return array_values($tables);
    }

    private function sessionState(PDO $pdo): array
    {
        $state = $pdo->query('SELECT @@session.sql_mode AS sql_mode, @@session.time_zone AS time_zone, @@session.foreign_key_checks AS foreign_key_checks, @@session.unique_checks AS unique_checks, @@session.character_set_client AS character_set_client, @@session.character_set_connection AS character_set_connection, @@session.character_set_results AS character_set_results, @@session.collation_connection AS collation_connection')->fetch(PDO::FETCH_ASSOC);
        if (!$state || $state['character_set_client'] !== 'utf8mb4' ||
            $state['character_set_connection'] !== 'utf8mb4' || $state['character_set_results'] !== 'utf8mb4') {
            throw new RuntimeException('Expected an utf8mb4 PDO connection.');
        }
        return $state;
    }

    private function restoreSession(PDO $pdo, array $state): void
    {
        foreach ($state as $key => $value) {
            // MariaDB requires numeric values for these boolean session variables.
            if ($key === 'foreign_key_checks' || $key === 'unique_checks') {
                if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
                    throw new RuntimeException('Invalid boolean PDO session setting: ' . $key);
                }
                $literal = (string) (int) $value;
            } else {
                $literal = $value === null ? 'NULL' : $pdo->quote((string) $value);
            }
            if ($literal === false) {
                throw new RuntimeException('Cannot restore PDO session settings.');
            }
            $pdo->exec('SET SESSION ' . $key . ' = ' . $literal);
        }
    }

    private function headerStatements(): array
    {
        return [
            'SET @SN_OLD_SQL_MODE = @@SESSION.sql_mode',
            'SET @SN_OLD_TIME_ZONE = @@SESSION.time_zone',
            'SET @SN_OLD_FK = @@SESSION.foreign_key_checks',
            'SET @SN_OLD_UNIQUE = @@SESSION.unique_checks',
            'SET @SN_OLD_CLIENT = @@SESSION.character_set_client',
            'SET @SN_OLD_CONNECTION = @@SESSION.character_set_connection',
            'SET @SN_OLD_RESULTS = @@SESSION.character_set_results',
            'SET @SN_OLD_COLLATION = @@SESSION.collation_connection',
            'SET NAMES utf8mb4',
            "SET SESSION sql_mode = '" . self::MODE . "'",
            "SET SESSION time_zone = '+00:00'",
            'SET SESSION foreign_key_checks = 0',
            'SET SESSION unique_checks = 0',
        ];
    }

    private function footerStatements(): array
    {
        return [
            'SET SESSION unique_checks = @SN_OLD_UNIQUE',
            'SET SESSION foreign_key_checks = @SN_OLD_FK',
            'SET SESSION time_zone = @SN_OLD_TIME_ZONE',
            'SET SESSION sql_mode = @SN_OLD_SQL_MODE',
            'SET SESSION character_set_client = @SN_OLD_CLIENT',
            'SET SESSION character_set_connection = @SN_OLD_CONNECTION',
            'SET SESSION character_set_results = @SN_OLD_RESULTS',
            'SET SESSION collation_connection = @SN_OLD_COLLATION',
        ];
    }

    private function dumpTable(PDO $pdo, $file, $hash, string $table): void
    {
        $id = $this->identifier($table);
        $ddl = $pdo->query('SHOW CREATE TABLE ' . $id)->fetch(PDO::FETCH_ASSOC);
        if (!isset($ddl['Create Table'])) {
            throw new RuntimeException('Missing CREATE TABLE for ' . $table);
        }
        $columns = $pdo->query('SHOW FULL COLUMNS FROM ' . $id)->fetchAll(PDO::FETCH_ASSOC);
        $names = $select = $types = [];
        foreach ($columns as $column) {
            $extra = $column['Extra'];
            if (preg_match('/\b(?:VIRTUAL|STORED|PERSISTENT)\s+GENERATED\b/i', $extra)) {
                continue;
            }
            $name = $this->identifier($column['Field']);
            $type = strtolower($column['Type']);
            if (preg_match('/^(?:geometry|point|linestring|polygon|multipoint|multilinestring|multipolygon|geometrycollection)\b/', $type)) {
                throw new RuntimeException('Spatial columns are not supported in table ' . $table);
            }
            $names[] = $name;
            if (preg_match('/^bit\b/', $type)) {
                $select[] = 'CAST(' . $name . ' AS UNSIGNED)';
                $types[] = 'bit';
            } elseif (preg_match('/^(?:binary|varbinary|tinyblob|blob|mediumblob|longblob)\b/', $type)) {
                $select[] = $name;
                $types[] = 'binary';
            } elseif (preg_match('/^(?:tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real)\b/', $type)) {
                // Let the server serialize numeric values; do not round PHP floats.
                $select[] = 'CAST(' . $name . ' AS CHAR)';
                $types[] = 'text';
            } else {
                $select[] = $name;
                $types[] = 'text';
            }
        }
        if (!$names) {
            throw new RuntimeException('No insertable columns in table ' . $table);
        }
        $this->writeStatement($file, $hash, 'DROP TABLE IF EXISTS ' . $id);
        $this->writeStatement($file, $hash, $ddl['Create Table']);
        $insert = 'INSERT INTO ' . $id . ' (' . implode(', ', $names) . ') VALUES (';
        $buffered = $pdo->getAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY);
        $stmt = null;
        try {
            $pdo->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
            $stmt = $pdo->query('SELECT ' . implode(', ', $select) . ' FROM ' . $id);
            while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];
                foreach ($row as $i => $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                    } elseif ($types[$i] === 'bit') {
                        if (!preg_match('/^[0-9]+$/D', (string) $value)) {
                            throw new RuntimeException('Invalid BIT value in ' . $table);
                        }
                        $values[] = (string) $value;
                    } else {
                        // Hex encoding preserves newlines, quotes, NUL and arbitrary bytes.
                        $hex = "X'" . bin2hex((string) $value) . "'";
                        $values[] = $types[$i] === 'binary' ? $hex : 'CONVERT(' . $hex . ' USING utf8mb4)';
                    }
                }
                $this->writeStatement($file, $hash, $insert . implode(', ', $values) . ')');
            }
        } finally {
            try {
                if ($stmt instanceof PDOStatement) {
                    $stmt->closeCursor();
                }
            } finally {
                $pdo->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, $buffered);
            }
        }
    }

    private function writeAll($file, string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($file, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Backup write failed (disk full or permission error).');
            }
            $offset += $written;
        }
    }

    private function writeHashed($file, $hash, string $data): void
    {
        $this->writeAll($file, $data);
        hash_update($hash, $data);
    }

    private function writeStatement($file, $hash, string $sql): void
    {
        $this->writeHashed($file, $hash, '-- SN-STMT ' . strlen($sql) . "\n");
        $this->writeHashed($file, $hash, $sql . ";\n");
    }

    private function readExact($file, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $part = fread($file, min(65536, $length - strlen($data)));
            if ($part === false || $part === '') {
                throw new RuntimeException('Backup is incomplete.');
            }
            $data .= $part;
        }
        return $data;
    }

    private function scan($file, ?callable $execute = null): void
    {
        if (!rewind($file)) {
            throw new RuntimeException('Cannot rewind backup.');
        }
        $hash = hash_init('sha256');
        $magic = fgets($file, 128);
        $meta = fgets($file);
        if ($magic !== self::MAGIC || !is_string($meta) || !str_starts_with($meta, '-- SN-META ')) {
            throw new RuntimeException('Unsupported backup format. Use a separate import for older SQL dumps.');
        }
        $decoded = base64_decode(trim(substr($meta, 11)), true);
        $metadata = $decoded === false ? null : json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($metadata) || ($metadata['database'] ?? null) !== DB_NAME ||
            ($metadata['prefix'] ?? null) !== DB_PREFIX || !is_array($metadata['tables'] ?? null) || !$metadata['tables']) {
            throw new RuntimeException('Backup belongs to a different database or prefix.');
        }
        foreach ($metadata['tables'] as $name) {
            if (!is_string($name) || !str_starts_with($name, DB_PREFIX)) {
                throw new RuntimeException('Invalid backup table metadata.');
            }
        }
        hash_update($hash, $magic . $meta);
        $size = fstat($file)['size'];
        $count = 0;
        while (($line = fgets($file, 128)) !== false) {
            if (preg_match('/^-- SN-END ([a-f0-9]{64})\n$/D', $line, $match)) {
                if ($count === 0 || !hash_equals(hash_final($hash), $match[1]) || fread($file, 1) !== '') {
                    throw new RuntimeException('Backup checksum or end marker is invalid.');
                }
                return;
            }
            if (!preg_match('/^-- SN-STMT ([1-9][0-9]*)\n$/D', $line, $match)) {
                throw new RuntimeException('Invalid statement marker in backup.');
            }
            $length = (int) $match[1];
            if ($length > $size - ftell($file) - 2) {
                throw new RuntimeException('Invalid or truncated statement in backup.');
            }
            $sql = $this->readExact($file, $length);
            $end = $this->readExact($file, 2);
            if ($end !== ";\n") {
                throw new RuntimeException('Invalid SQL statement terminator.');
            }
            hash_update($hash, $line);
            hash_update($hash, $sql . $end);
            ++$count;
            if ($execute !== null) {
                $execute($sql);
            }
        }
        throw new RuntimeException('Backup has no valid completion marker.');
    }
}