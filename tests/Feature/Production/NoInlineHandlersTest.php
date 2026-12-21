<?php

use Symfony\Component\Finder\Finder;

it('has no inline on* handlers or javascript: links in any Blade view', function () {
    $found = [];
    foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        foreach (preg_split('/\R/', $file->getContents()) as $i => $line) {
            if (preg_match('/\son[a-z]+\s*=\s*["\']/i', $line) || stripos($line, 'javascript:') !== false) {
                $found[] = $file->getRelativePathname().':'.($i + 1);
            }
        }
    }

    expect($found)->toBe([]);
});
