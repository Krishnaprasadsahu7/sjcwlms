<?php

use Illuminate\Support\Facades\Route;

/*
 * Every named route must have an entry in covered-routes.php. No route is skipped by prefix:
 * storage.local / storage.local.upload are covered by rows in StudentRoutesTest, and the Livewire
 * endpoints have reasoned exemptions in the map.
 */

it('has a permission row or an exemption for every named route', function () {
    $covered = require __DIR__.'/covered-routes.php';

    $missing = array_values(array_filter(array_keys(Route::getRoutes()->getRoutesByName()), fn ($name) => ! array_key_exists($name, $covered)));

    expect($missing)->toBe([], 'Routes without a permission row or exemption: '.implode(', ', $missing));
});

it('lists no route that no longer exists', function () {
    $covered = require __DIR__.'/covered-routes.php';

    expect(array_values(array_diff(array_keys($covered), array_keys(Route::getRoutes()->getRoutesByName()))))->toBe([]);
});

it('only claims coverage when the referenced test file names the route, or the route is in the admin sweep', function () {
    $problems = [];
    foreach (require __DIR__.'/covered-routes.php' as $name => $where) {
        if (str_starts_with($where, 'exempt: ')) {
            strlen($where) > 20 || $problems[] = "{$name}: exemption needs a real reason";

            continue;
        }
        if ($where === 'sweep:admin') {
            $sweep = file_get_contents(__DIR__.'/StaffRoutesTest.php');
            (str_starts_with($name, 'admin.') && str_contains($sweep, 'function matrixSweepFailures')) || $problems[] = "{$name}: only admin.* routes can rely on the sweep";
            // A route with a model parameter needs a real cross-department row, which the sweep does not build.
            Route::getRoutes()->getByName($name)?->parameterNames() === [] || $problems[] = "{$name}: routes with parameters need a real test, not the sweep";

            continue;
        }
        $file = __DIR__.'/'.$where;
        if (! file_exists($file)) {
            $problems[] = "{$name}: {$where} does not exist";
        } elseif (! str_contains(file_get_contents($file), $name)) {
            $problems[] = "{$name}: {$where} never mentions it";
        }
    }

    expect($problems)->toBe([]);
});

it('knows every route that has no name (so a new unnamed route cannot slip past the coverage check)', function () {
    $unnamed = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => $route->getName() === null)
        ->map(fn ($route) => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri())
        ->sort()->values()->all();

    // Livewire's script routes, the health check, and the POST halves of login / register / confirm-password
    // (the named GET route of the same URL is covered; these only receive the form).
    expect($unnamed)->toBe([
        'GET livewire/livewire.js',
        'GET livewire/livewire.min.js.map',
        'GET up',
        'POST confirm-password',
        'POST login',
        'POST register',
    ]);
});
