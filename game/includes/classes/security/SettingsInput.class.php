<?php

declare(strict_types=1);

/** Validate POST fields without PHP's loose casts or the legacy HTTP::_GP reader. */
final class SettingsInput
{
    /** A missing checkbox is off. Every supplied value must be a scalar "0" or "1". */
    public static function checkbox(array $post, string $key): ?int
    {
        if (!array_key_exists($key, $post)) {
            return 0;
        }
        return match ($post[$key]) {
            '0' => 0,
            '1' => 1,
            default => null,
        };
    }

    private static function integer(array $post, string $key, int $min, int $max): ?int
    {
        $raw = $post[$key] ?? null;
        if (!is_string($raw) || preg_match('/\A[0-9]{1,10}\z/', $raw) !== 1) {
            return null;
        }
        $value = filter_var(ltrim($raw, '0') ?: '0', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => $max],
        ]);
        return $value === false ? null : $value;
    }

    /**
     * @param array $languages Server-generated language choice map.
     * @param array $themes Server-generated theme choice map.
     * @return array|null Complete validated settings, or null; no partial mutation.
     */
    public static function read(
        array $post,
        array $languages,
        array $themes,
        string $currentLanguage,
        string $currentTheme,
        bool $allowTheme
    ): ?array {
        $zone = $post['timezone'] ?? null;
        if (!is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        $language = array_key_exists('language', $post) ? $post['language'] : $currentLanguage;
        if (!is_string($language) || !array_key_exists($language, $languages)) {
            return null;
        }

        $theme = $currentTheme;
        if ($allowTheme) {
            $theme = $post['user_theme'] ?? null;
            if (!is_string($theme) || !array_key_exists($theme, $themes)) {
                return null;
            }
        }

        $values = ['timezone' => $zone, 'language' => $language, 'theme' => $theme];
        foreach ([
            'planetSort' => [0, 2],
            'planetOrder' => [0, 1],
            'spycount' => [1, 4294967295],
            'fleetactions' => [1, 99],
        ] as $key => [$min, $max]) {
            $value = self::integer($post, $key, $min, $max);
            if ($value === null) {
                return null;
            }
            $values[$key] = $value;
        }

        foreach ([
            'adminprotection', 'queueMessages', 'spyMessagesMode', 'galaxySpy',
            'galaxyMessage', 'galaxyBuddyList', 'galaxyMissle', 'blockPM', 'vacation',
        ] as $key) {
            $value = self::checkbox($post, $key);
            if ($value === null) {
                return null;
            }
            $values[$key] = $value;
        }

        return $values;
    }
}
