<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AppearanceRequest;
use App\Models\AppearanceVersion;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\Appearance\Contrast;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Super admin Appearance screen: edits go to the draft; Publish makes the draft live as a
 * new version; Restore publishes a copy of an older version.
 *
 * The college name is the existing `college_name` setting (Appearance is its only editor).
 * Its pending value is kept in `appearance_draft_college_name` and written on publish.
 */
class AppearanceController extends Controller
{
    /** Setting holding the college name saved with the draft but not yet published (null = none). */
    public const DRAFT_COLLEGE_NAME = 'appearance_draft_college_name';

    private const SECTIONS = ['identity', 'colours', 'fonts', 'login', 'announcement', 'footer', 'menu_labels'];

    public function __construct(private readonly AppearanceStore $store) {}

    public function edit(Request $request): View
    {
        $this->ensureSuperAdmin($request);
        $draft = $this->store->draft();

        return view('admin.appearance.edit', [
            'draft' => $draft,
            'collegeName' => $this->draftCollegeName(),
            'presets' => $this->store->presets(),
            'warnings' => Contrast::warnings($draft['colours']),
            'versions' => AppearanceVersion::query()->with('publisher:id,name')->orderByDesc('id')->limit(20)->get(),
            'liveId' => $this->store->liveVersionId(),
            'unpublished' => $draft !== $this->store->live() || $this->draftCollegeName() !== Settings::get('college_name'),
        ]);
    }

    public function update(AppearanceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $draft = $this->store->draft();
        foreach (self::SECTIONS as $section) {
            if (is_array($data[$section] ?? null)) {
                $draft[$section] = array_merge($draft[$section], $data[$section]);
            }
        }

        $status = 'Draft saved. Publish it when you are ready for everyone to see it.';
        if ($name = $data['apply_preset'] ?? null) {
            $preset = collect($this->store->presets())->firstWhere('name', $name);
            $draft['colours'] = $preset['colours'];
            $status = "Draft saved with the {$name} colours. Publish it when you are ready.";
        }

        $this->store->saveDraft($draft);
        $collegeName = trim($data['college_name']);
        Settings::set(self::DRAFT_COLLEGE_NAME, $collegeName === Settings::get('college_name') ? null : $collegeName);

        return redirect()->route('admin.appearance.edit')->with('status', $status);
    }

    public function publish(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $version = DB::transaction(function () use ($request) {
            $version = $this->store->publish($request->user());
            $name = Settings::get(self::DRAFT_COLLEGE_NAME);
            if (is_string($name) && $name !== '') {
                Settings::set('college_name', $name);
            }
            Settings::set(self::DRAFT_COLLEGE_NAME, null);
            Audit::log('appearance.published', $version, is_string($name) && $name !== '' ? ['college_name' => $name] : []);

            return $version;
        });

        return redirect()->route('admin.appearance.edit')->with('status', "Published. Everyone now sees this look (version {$version->id}).");
    }

    public function restore(Request $request, AppearanceVersion $version): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $new = $this->store->restore($version, $request->user());
        Settings::set(self::DRAFT_COLLEGE_NAME, null);
        Audit::log('appearance.restored', $new, ['from_version' => $version->id]);

        return redirect()->route('admin.appearance.edit')
            ->with('status', "Version {$version->id} is live again (published as version {$new->id}). The draft now matches it.");
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $this->store->reset();
        Audit::log('appearance.reset');

        return redirect()->route('admin.appearance.edit')
            ->with('status', 'The draft is back to the default look. Publish it to make it live.');
    }

    /** Saves the colours on screen (also kept in the draft) as a custom preset. */
    public function storePreset(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $rules = [
            'preset_name' => ['required', 'string', 'max:'.AppearanceStore::PRESET_NAME_MAX],
            'colours' => ['nullable', 'array'],
        ];
        foreach (array_keys(AppearanceDefaults::COLOUR_KEYS) as $key) {
            $rules["colours.$key"] = ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        }
        $data = $request->validate($rules, ['colours.*.regex' => 'Fix the colours first: each must look like #1D5CDE.']);

        $name = trim($data['preset_name']);
        $before = $this->store->draft();
        if (is_array($data['colours'] ?? null)) {
            $draft = $before;
            $draft['colours'] = array_merge($draft['colours'], array_filter($data['colours']));
            $this->store->saveDraft($draft);
        }

        try {
            $this->store->savePreset($name);
        } catch (\Throwable $e) {
            $this->store->saveDraft($before);

            throw $e;
        }
        Audit::log('appearance.preset_saved', null, ['name' => $name]);

        return redirect()->route('admin.appearance.edit')->with('status', "Saved the colours as the preset \"{$name}\".");
    }

    public function destroyPreset(Request $request, string $name): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $custom = collect($this->store->presets())->where('builtin', false)->pluck('name');
        abort_unless($custom->contains($name), 404);

        $this->store->deletePreset($name);
        Audit::log('appearance.preset_deleted', null, ['name' => $name]);

        return redirect()->route('admin.appearance.edit')->with('status', "Deleted the preset \"{$name}\".");
    }

    private function draftCollegeName(): string
    {
        $name = Settings::get(self::DRAFT_COLLEGE_NAME);

        return is_string($name) && $name !== '' ? $name : (string) Settings::get('college_name');
    }

    private function ensureSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
    }
}
