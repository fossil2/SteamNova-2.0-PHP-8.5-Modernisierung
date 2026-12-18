<?php
declare(strict_types=1);

/** One settings row per universe. Only the requested section is ever changed. */
final class AlienConfigStore
{
    private static function column(string $section): string
    {
        return match ($section) {
            'reaction' => 'reaction_config',
            'bonus' => 'bonus_config',
            'energy_sabotage' => 'energy_sabotage_config',
            default => throw new InvalidArgumentException('Unknown Alien configuration section.'),
        };
    }

    public static function read($db, int $universe, string $section): ?string
    {
        if ($universe < 1) {
            throw new InvalidArgumentException('Invalid Alien configuration universe.');
        }
        $column = self::column($section);
        $row = $db->selectSingle(
            "SELECT `$column` AS config_json FROM %%ALIEN_SETTINGS%% WHERE universe=:universe LIMIT 1",
            [':universe' => $universe]
        );
        return is_array($row) && is_string($row['config_json'] ?? null) ? $row['config_json'] : null;
    }

    public static function save($db, int $universe, string $section, string $json): void
    {
        if ($universe < 1) {
            throw new InvalidArgumentException('Invalid Alien configuration universe.');
        }
        $column = self::column($section);
        if (!is_array(json_decode($json, true, 512, JSON_THROW_ON_ERROR))) {
            throw new InvalidArgumentException('Invalid Alien configuration JSON.');
        }
        $created = $column . '_created_at';
        $updated = $column . '_updated_at';
        $now = time();
        // Keep the normal switches, other sections and original creation timestamps.
        if (!$db->insert(
            "INSERT INTO %%ALIEN_SETTINGS%%
                (universe, `$column`, `$created`, `$updated`, created_at, updated_at)
             VALUES (:universe, :json, :section_created, :section_updated, :created, :updated)
             ON DUPLICATE KEY UPDATE
                `$column`=VALUES(`$column`),
                `$created`=COALESCE(`$created`, VALUES(`$created`)),
                `$updated`=VALUES(`$updated`),
                updated_at=VALUES(updated_at)",
            [':universe' => $universe, ':json' => $json, ':section_created' => $now,
             ':section_updated' => $now, ':created' => $now, ':updated' => $now]
        )) {
            throw new RuntimeException('Alien configuration write failed.');
        }
        if (self::read($db, $universe, $section) !== $json) {
            throw new RuntimeException('Alien configuration read-back mismatch.');
        }
    }
}
