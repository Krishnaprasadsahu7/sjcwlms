<?php

use App\Services\WatchTracker;

it('merges overlapping, adjacent and unordered intervals', function () {
    expect(WatchTracker::merge([[10, 20], [0, 5], [5.4, 9.6], [18, 30], [40, 40]]))->toBe([[0, 30]]);
    expect(WatchTracker::merge([[0, 10], [50, 60]]))->toBe([[0, 10], [50, 60]])
        ->and(WatchTracker::total([[0, 10], [50, 60]]))->toBe(20);
});
