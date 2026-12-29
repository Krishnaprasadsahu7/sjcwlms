<?php

namespace App\Support;

use App\Models\Setting;

/** Per-container (per-request) settings cache; bound as a singleton. */
class SettingsStore
{
    public const DEFAULTS = [
        'college_name' => 'College LMS',
        'signup_enabled' => false,
        'signup_requires_approval' => false,
        'bulk_upload_enabled' => true,
        'allowed_email_domains' => [],
        'weekly_summary_enabled' => false,
    ];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $this->cache ??= Setting::query()->pluck('value', 'key')->all();

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->cache = null;
    }
}
