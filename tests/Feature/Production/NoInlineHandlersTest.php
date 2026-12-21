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

it('has no <script> tag without src= or a nonce in any Blade view', function () {
    $found = [];
    foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        $content = $file->getContents();
        preg_match_all('/<script\b[^>]*>/i', $content, $tags, PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as [$tag, $offset]) {
            if (! preg_match('/\ssrc\s*=/i', $tag) && ! preg_match('/\snonce\s*=/i', $tag)) {
                $found[] = $file->getRelativePathname().':'.(substr_count(substr($content, 0, $offset), "\n") + 1);
            }
        }
    }

    expect($found)->toBe([], 'Inline <script> without a nonce (the CSP would block it): '.implode(', ', $found));
});
