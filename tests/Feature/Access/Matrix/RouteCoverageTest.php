<?php

use Illuminate\Support\Facades\Route;

it('has a permission row or an exemption for every named route', function () {
    $covered = require __DIR__.'/covered-routes.php';
    $frameworkPrefixes = ['livewire.', 'default.livewire.', 'sanctum.', 'ignition.', 'storage.'];

    $missing = [];
    foreach (array_keys(Route::getRoutes()->getRoutesByName()) as $name) {
        foreach ($frameworkPrefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                continue 2;
            }
        }
        if (! array_key_exists($name, $covered)) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([], 'Routes without a permission row or exemption: '.implode(', ', $missing));
});

it('lists no route that no longer exists', function () {
    $covered = require __DIR__.'/covered-routes.php';
    $names = array_keys(Route::getRoutes()->getRoutesByName());

    expect(array_values(array_diff(array_keys($covered), $names)))->toBe([]);
});

it('points every covered route at a test file that exists, or gives a reason for the exemption', function () {
    foreach (require __DIR__.'/covered-routes.php' as $name => $where) {
        if (str_starts_with($where, 'exempt: ')) {
            expect(strlen($where))->toBeGreaterThan(12, "{$name} needs a reason");

            continue;
        }
        expect(file_exists(__DIR__.'/'.$where))->toBeTrue("{$name} points at missing {$where}");
    }
});
