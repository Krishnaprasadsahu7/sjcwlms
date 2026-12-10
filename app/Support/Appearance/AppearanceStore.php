<?php

namespace App\Support\Appearance;

use App\Models\AppearanceVersion;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft (setting appearance_draft), published versions (appearance_versions; the latest
 * row is live) and custom colour presets (setting appearance_presets). Bound scoped, so
 * live() is read once per request.
 */
class AppearanceStore
{
    public const MAX_CUSTOM_PRESETS = 10;

    public const PRESET_NAME_MAX = 40;

    private ?AppearanceVersion $liveVersion = null;

    private bool $loaded = false;

    private ?array $live = null;

    /** The live appearance, merged with the defaults. */
    public function live(): array
    {
        return $this->live ??= AppearanceDefaults::normalise($this->liveVersion()?->data);
    }

    public function liveVersionId(): ?int
    {
        return $this->liveVersion()?->id;
    }

    /** The super admin's working copy; starts as a copy of the live version. */
    public function draft(): array
    {
        $draft = Settings::get('appearance_draft');

        return is_array($draft) ? AppearanceDefaults::normalise($draft) : $this->live();
    }

    public function saveDraft(array $data): void
    {
        Settings::set('appearance_draft', AppearanceDefaults::normalise($data));
    }

    /** Publishes the draft as a new immutable version, which becomes live. */
    public function publish(User $by): AppearanceVersion
    {
        return $this->insertVersion($this->draft(), $by);
    }

    /** Publishes a copy of an older version (a new row) and makes it the draft too. */
    public function restore(AppearanceVersion $version, User $by): AppearanceVersion
    {
        $data = AppearanceDefaults::normalise($version->data);

        return DB::transaction(function () use ($data, $by) {
            $new = $this->insertVersion($data, $by);
            Settings::set('appearance_draft', $data);

            return $new;
        });
    }

    /** The draft becomes the defaults; live is untouched until the next publish. */
    public function reset(): void
    {
        Settings::set('appearance_draft', AppearanceDefaults::defaults());
    }

    /**
     * Built-in presets first, then custom ones.
     *
     * @return list<array{name: string, colours: array<string, string>, builtin: bool}>
     */
    public function presets(): array
    {
        $list = [];
        foreach (AppearanceDefaults::PRESETS as $name => $colours) {
            $list[] = ['name' => $name, 'colours' => $colours, 'builtin' => true];
        }
        foreach ($this->customPresets() as $name => $colours) {
            $list[] = ['name' => (string) $name, 'colours' => $colours, 'builtin' => false];
        }

        return $list;
    }

    /** Saves the draft's colours as a custom preset (overwrites one with the same name). */
    public function savePreset(string $name): void
    {
        $name = trim($name);
        $custom = $this->customPresets();

        $error = match (true) {
            $name === '' => 'Give the preset a name.',
            mb_strlen($name) > self::PRESET_NAME_MAX => 'Preset names can be at most '.self::PRESET_NAME_MAX.' characters.',
            $this->isBuiltinName($name) => 'That name belongs to a built-in preset.',
            ! array_key_exists($name, $custom) && count($custom) >= self::MAX_CUSTOM_PRESETS => 'You can keep at most '.self::MAX_CUSTOM_PRESETS.' custom presets. Delete one first.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['preset_name' => $error]);
        }

        $custom[$name] = $this->draft()['colours'];
        Settings::set('appearance_presets', $custom);
    }

    public function deletePreset(string $name): void
    {
        $custom = $this->customPresets();
        unset($custom[$name]);
        Settings::set('appearance_presets', $custom);
    }

    /** @return array<string, array<string, string>> */
    private function customPresets(): array
    {
        $stored = Settings::get('appearance_presets');
        $out = [];
        foreach (is_array($stored) ? $stored : [] as $name => $colours) {
            if (is_string($name) && $name !== '' && ! $this->isBuiltinName($name)) {
                $out[$name] = AppearanceDefaults::normalise(['colours' => is_array($colours) ? $colours : []])['colours'];
            }
        }

        return array_slice($out, 0, self::MAX_CUSTOM_PRESETS, true);
    }

    private function isBuiltinName(string $name): bool
    {
        foreach (array_keys(AppearanceDefaults::PRESETS) as $builtin) {
            if (mb_strtolower($builtin) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    private function insertVersion(array $data, User $by): AppearanceVersion
    {
        $version = AppearanceVersion::create(['data' => $data, 'published_by' => $by->id]);
        $this->liveVersion = $version;
        $this->loaded = true;
        $this->live = null;

        return $version;
    }

    private function liveVersion(): ?AppearanceVersion
    {
        if (! $this->loaded) {
            $this->liveVersion = AppearanceVersion::query()->orderByDesc('id')->first();
            $this->loaded = true;
        }

        return $this->liveVersion;
    }
}
