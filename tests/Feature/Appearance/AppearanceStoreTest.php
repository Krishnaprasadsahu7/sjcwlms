<?php

use App\Models\AppearanceVersion;
use App\Models\User;
use App\Support\Appearance\Appearance;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function store(): AppearanceStore
{
    return app(AppearanceStore::class);
}

function freshStore(): AppearanceStore
{
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);

    return app(AppearanceStore::class);
}

it('starts from the defaults with nothing published', function () {
    expect(store()->live())->toBe(AppearanceDefaults::defaults())
        ->and(store()->liveVersionId())->toBeNull()
        ->and(store()->draft())->toBe(AppearanceDefaults::defaults());
});

it('keeps the draft private until publish', function () {
    $admin = User::factory()->superAdmin()->create();
    $before = $this->get('/theme.css')->getContent();

    $draft = store()->draft();
    $draft['colours']['primary'] = '#8C1C3A';
    store()->saveDraft($draft);

    expect(freshStore()->draft()['colours']['primary'])->toBe('#8C1C3A')
        ->and(store()->live()['colours']['primary'])->toBe('#1D5CDE')
        ->and($this->get('/theme.css')->getContent())->toBe($before);

    $v1 = store()->publish($admin);
    expect($v1)->toBeInstanceOf(AppearanceVersion::class)
        ->and($v1->published_by)->toBe($admin->id)
        ->and($this->get('/theme.css')->getContent())->not->toBe($before)
        ->and($this->get('/theme.css')->getContent())->toContain('--c-primary: 140 28 58;');

    $draft = store()->draft();
    $draft['colours']['primary'] = '#1F6E43';
    store()->saveDraft($draft);
    $v2 = store()->publish($admin);

    $v3 = store()->restore($v1, $admin);
    expect($v3->id)->toBeGreaterThan($v2->id)
        ->and($v3->fresh()->data)->toEqual($v1->fresh()->data)
        ->and(AppearanceVersion::count())->toBe(3)
        ->and(store()->liveVersionId())->toBe($v3->id)
        ->and(store()->live()['colours']['primary'])->toBe('#8C1C3A')
        ->and(store()->draft()['colours']['primary'])->toBe('#8C1C3A');
});

it('drops unknown keys and invalid values on save', function () {
    $draft = store()->draft();
    $draft['evil'] = 'x';
    $draft['colours']['primary'] = '#fff;}body{';
    $draft['colours']['nope'] = '#000000';
    $draft['fonts']['heading'] = 'Comic Sans';
    $draft['menu_labels']['admin'] = 'Hacked';
    $draft['menu_labels']['courses'] = 'Programmes';
    $draft['footer']['links'] = [['label' => 'Bad', 'url' => 'javascript:alert(1)'], ['label' => 'Good', 'url' => 'https://example.edu', 'x' => 1]];
    $draft['footer']['social']['myspace'] = 'https://myspace.com';
    store()->saveDraft($draft);

    $saved = freshStore()->draft();
    expect($saved)->not->toHaveKey('evil')
        ->and($saved['colours'])->not->toHaveKey('nope')
        ->and($saved['colours']['primary'])->toBe('#1D5CDE')
        ->and($saved['fonts']['heading'])->toBe('Outfit')
        ->and($saved['menu_labels'])->not->toHaveKey('admin')
        ->and($saved['menu_labels']['courses'])->toBe('Programmes')
        ->and($saved['footer']['links'])->toBe([['label' => 'Good', 'url' => 'https://example.edu']])
        ->and($saved['footer']['social'])->not->toHaveKey('myspace');
});

it('resets the draft to the defaults without touching live', function () {
    $draft = store()->draft();
    $draft['colours']['primary'] = '#8C1C3A';
    store()->saveDraft($draft);
    store()->publish(User::factory()->superAdmin()->create());

    store()->reset();

    expect(store()->draft())->toBe(AppearanceDefaults::defaults())
        ->and(store()->live()['colours']['primary'])->toBe('#8C1C3A');
});

it('lists the four built-in presets', function () {
    $names = array_column(store()->presets(), 'name');
    expect($names)->toBe(['Default', 'Ocean', 'Maroon', 'Forest'])
        ->and(AppearanceDefaults::PRESETS['Maroon']['primary'])->toBe('#8C1C3A')
        ->and(AppearanceDefaults::PRESETS['Maroon']['ink'])->toBe('#161C2D');
});

it('saves at most ten custom presets', function () {
    for ($i = 1; $i <= 10; $i++) {
        store()->savePreset("Mine $i");
    }
    expect(store()->presets())->toHaveCount(14);

    // Overwriting an existing custom preset is allowed at the limit.
    store()->savePreset('Mine 3');
    expect(store()->presets())->toHaveCount(14);

    expect(fn () => store()->savePreset('Mine 11'))->toThrow(ValidationException::class);
    expect(fn () => store()->savePreset(str_repeat('x', 41)))->toThrow(ValidationException::class);
    expect(fn () => store()->savePreset('Ocean'))->toThrow(ValidationException::class);
    expect(fn () => store()->savePreset('  '))->toThrow(ValidationException::class);

    store()->deletePreset('Mine 1');
    expect(freshStore()->presets())->toHaveCount(13);
    store()->savePreset('Mine 11');
    expect(store()->presets())->toHaveCount(14);
});

it('saves the draft colours into a custom preset', function () {
    $draft = store()->draft();
    $draft['colours']['primary'] = '#123456';
    store()->saveDraft($draft);
    store()->savePreset('Navy');

    $navy = collect(store()->presets())->firstWhere('name', 'Navy');
    expect($navy['builtin'])->toBeFalse()
        ->and($navy['colours']['primary'])->toBe('#123456')
        ->and(array_keys($navy['colours']))->toBe(array_keys(AppearanceDefaults::COLOUR_KEYS));
});

it('keeps the cached live version when restore fails inside its transaction', function () {
    $admin = User::factory()->superAdmin()->create();
    $draft = store()->draft();
    $draft['colours']['primary'] = '#8C1C3A';
    store()->saveDraft($draft);
    $first = store()->publish($admin);
    $draft['colours']['primary'] = '#1F6E43';
    store()->saveDraft($draft);
    $second = store()->publish($admin);

    $real = app(SettingsStore::class);
    app()->instance(SettingsStore::class, new class($real) extends SettingsStore
    {
        public function __construct(private SettingsStore $inner) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->inner->get($key, $default);
        }

        public function set(string $key, mixed $value): void
        {
            throw new RuntimeException('settings write failed');
        }
    });

    expect(fn () => store()->restore($first, $admin))->toThrow(RuntimeException::class);

    expect(store()->liveVersionId())->toBe($second->id)
        ->and(store()->live()['colours']['primary'])->toBe('#1F6E43')
        ->and(AppearanceVersion::count())->toBe(2);
});

it('switches the preview back when the render throws', function () {
    $store = store();
    $draft = AppearanceDefaults::defaults();
    $draft['colours']['primary'] = '#123456';

    expect(fn () => $store->withPreview($draft, function () use ($store) {
        expect($store->previewing()['colours']['primary'])->toBe('#123456');

        throw new RuntimeException('render failed');
    }))->toThrow(RuntimeException::class, 'render failed');

    expect($store->previewing())->toBeNull()
        ->and(Appearance::shown()['colours']['primary'])->toBe(AppearanceDefaults::DEFAULT_COLOURS['primary']);
});

it('caches a publish only once an outer transaction commits', function () {
    $admin = User::factory()->superAdmin()->create();
    $store = store();
    $first = $store->publish($admin);
    expect($store->liveVersionId())->toBe($first->id);

    $draft = $store->draft();
    $draft['colours']['primary'] = '#8C1C3A';
    $store->saveDraft($draft);

    // Rolled back by the caller: the same instance keeps the old live version.
    expect(fn () => DB::transaction(function () use ($store, $admin) {
        $store->publish($admin);

        throw new RuntimeException('caller failed');
    }))->toThrow(RuntimeException::class, 'caller failed');

    expect($store->liveVersionId())->toBe($first->id)
        ->and($store->live()['colours']['primary'])->toBe(AppearanceDefaults::DEFAULT_COLOURS['primary'])
        ->and(AppearanceVersion::count())->toBe(1);

    // Without a wrapper: live at once.
    $second = $store->publish($admin);
    expect($store->liveVersionId())->toBe($second->id)
        ->and($store->live()['colours']['primary'])->toBe('#8C1C3A');
});

it('gives every built-in preset a link colour that matches its primary', function () {
    foreach (AppearanceDefaults::PRESETS as $name => $colours) {
        expect($colours['link'])->toBe($colours['primary'], "preset {$name}");
    }
});
