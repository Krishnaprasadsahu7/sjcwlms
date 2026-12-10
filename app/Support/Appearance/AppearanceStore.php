<?php

namespace App\Support\Appearance;

use App\Models\AppearanceVersion;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\QueryException;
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

    /** Letters, digits, spaces and - _ ( ) ' only (so never "." or "/"), with at least one letter or digit. */
    public const PRESET_NAME_PATTERN = "/^(?=.*[\pL\pN])[\pL\pN _\-()']+$/uD";

    public const PRESET_NAME_MESSAGE = "Preset names can use only letters, numbers, spaces and - _ ( ) '.";

    private ?AppearanceVersion $liveVersion = null;

    private bool $loaded = false;

    private ?array $live = null;

    private ?string $liveCss = null;

    /** The appearance being previewed while a preview renders (see Appearance::preview()), else null. */
    private ?array $previewing = null;

    /** The live appearance, merged with the defaults. */
    public function live(): array
    {
        return $this->live ??= AppearanceDefaults::normalise($this->liveVersion()?->data);
    }

    /** The live appearance compiled to CSS, once per request. */
    public function liveCss(): string
    {
        return $this->liveCss ??= ThemeCss::compile($this->live());
    }

    /** Short content hash of liveCss(): changes whenever the served CSS changes, even under the same version id. */
    public function liveCssHash(): string
    {
        return substr(sha1($this->liveCss()), 0, 10);
    }

    public function liveVersionId(): ?int
    {
        return $this->liveVersion()?->id;
    }

    /** The appearance shown while a preview renders, or null outside a preview. */
    public function previewing(): ?array
    {
        return $this->previewing;
    }

    /**
     * Runs $render with $appearance as the shown appearance, and always switches back
     * afterwards, so nothing rendered later in the request (or by a long-lived worker) sees it.
     *
     * @template T
     *
     * @param  \Closure(): T  $render
     * @return T
     */
    public function withPreview(array $appearance, \Closure $render): mixed
    {
        $before = $this->previewing;
        $this->previewing = AppearanceDefaults::normalise($appearance);
        try {
            return $render();
        } finally {
            $this->previewing = $before;
        }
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

    /**
     * Publishes the draft as a new immutable version, which becomes live, and sets the
     * college_name setting from it. Safe inside a caller's transaction (see remember()).
     */
    public function publish(User $by): AppearanceVersion
    {
        return DB::transaction(fn () => $this->remember($this->insertVersion($this->draft(), $by)));
    }

    /**
     * Publishes a copy of an older version (a new row) and makes it the draft too. A version
     * saved before the college name was part of the data keeps the current name.
     */
    public function restore(AppearanceVersion $version, User $by): AppearanceVersion
    {
        $data = AppearanceDefaults::normalise($version->data);

        return DB::transaction(function () use ($data, $by) {
            $new = $this->insertVersion($data, $by);
            Settings::set('appearance_draft', $data);

            return $this->remember($new);
        });
    }

    /** The draft becomes the defaults, keeping the live college name; live is untouched until the next publish. */
    public function reset(): void
    {
        $draft = AppearanceDefaults::defaults();
        $draft['identity']['college_name'] = $this->live()['identity']['college_name'];
        Settings::set('appearance_draft', $draft);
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
            ! preg_match(self::PRESET_NAME_PATTERN, $name) => self::PRESET_NAME_MESSAGE,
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

    /** Inserts the version and keeps the college_name setting equal to the live name. Call inside a transaction. */
    private function insertVersion(array $data, User $by): AppearanceVersion
    {
        $version = AppearanceVersion::create(['data' => $data, 'published_by' => $by->id]);
        Settings::set('college_name', $data['identity']['college_name']);

        return $version;
    }

    /**
     * Makes the version this request's live one once the outermost transaction commits (at once
     * when there is none), so a rolled-back row is never cached, even when a caller wraps the
     * publish in its own transaction.
     */
    private function remember(AppearanceVersion $version): AppearanceVersion
    {
        DB::afterCommit(function () use ($version) {
            $this->liveVersion = $version;
            $this->loaded = true;
            $this->live = null;
            $this->liveCss = null;
        });

        return $version;
    }

    private function liveVersion(): ?AppearanceVersion
    {
        if (! $this->loaded) {
            try {
                $this->liveVersion = AppearanceVersion::query()->orderByDesc('id')->first();
            } catch (QueryException $e) {
                // Table missing (e.g. code deployed before migrate) or the query failed:
                // pages render with the defaults (live id 0) instead of failing.
                report($e);
                $this->liveVersion = null;
            }
            $this->loaded = true;
        }

        return $this->liveVersion;
    }
}
