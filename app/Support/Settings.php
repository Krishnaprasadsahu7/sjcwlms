<?php

namespace App\Support;

/** Static facade over the container-bound SettingsStore. */
class Settings
{
    public const DEFAULTS = SettingsStore::DEFAULTS;

    public static function get(string $key, mixed $default = null): mixed
    {
        return app(SettingsStore::class)->get($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        app(SettingsStore::class)->set($key, $value);
    }
}
