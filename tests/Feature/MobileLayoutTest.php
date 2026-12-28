<?php

use App\Models\CertificateTemplate;
use App\Models\Department;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\File;

it('wraps every table in a scrolling card', function () {
    $offenders = [];
    foreach (File::allFiles(resource_path('views')) as $file) {
        $path = str_replace('\\', '/', $file->getRelativePathname());
        // Email layouts are built from tables on purpose and are not web pages.
        if (! str_ends_with($path, '.blade.php') || str_starts_with($path, 'vendor/mail/')) {
            continue;
        }
        $html = $file->getContents();
        $tables = preg_match_all('/<table\b/i', $html);
        $wrappers = preg_match_all('/class="[^"]*\b(?:table-wrap|overflow-x-auto)\b[^"]*"/', $html);
        if ($tables > $wrappers) {
            $offenders[] = "{$path} ({$tables} tables, {$wrappers} wrappers)";
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps the table-wrap class scrolling sideways', function () {
    expect(File::get(resource_path('css/app.css')))
        // relative: sr-only (absolute) header cells are clipped by the scroller instead of widening the page.
        ->toMatch('/\.table-wrap\s*\{[^}]*\brelative\b[^}]*overflow-x-auto/');
});

it('gives the public pages a mobile menu', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toMatch('/<button[^>]*aria-controls="public-mobile-menu"[^>]*aria-expanded="false"/')
        ->toContain('id="public-mobile-menu"');

    // The menu holds the same links as the desktop nav and is hidden from md up.
    preg_match('/<div id="public-mobile-menu"[^>]*>(.*?)<\/header>/s', $html, $m);
    expect($m[0] ?? '')->toContain('md:hidden')
        ->and($m[1] ?? '')->toContain('href="#courses"')->toContain('href="'.route('verify.index').'"');
});

it('puts sign up in the public mobile menu when sign-up is on', function () {
    Settings::set('signup_enabled', true);

    preg_match('/<div id="public-mobile-menu"[^>]*>(.*?)<\/header>/s', $this->get('/')->getContent(), $m);
    expect($m[1] ?? '')->toContain('href="'.route('register').'"');
});

it('leaves the md and up public header unchanged', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toContain('<nav class="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex">')
        ->toMatch('/<button[^>]*class="[^"]*\bmd:hidden\b[^"]*"[^>]*aria-controls="public-mobile-menu"/');
});

it('gives the signed-in drawer button its expanded state', function () {
    $html = $this->actingAs(User::factory()->student()->create())->get(route('student.dashboard'))->assertOk()->getContent();

    expect($html)->toMatch('/<button[^>]*aria-controls="app-mobile-menu"[^>]*aria-expanded|<button[^>]*aria-expanded[^>]*aria-controls="app-mobile-menu"/')
        ->toContain('id="app-mobile-menu"');
});

it('shows the designer notice on small screens', function () {
    $dept = Department::factory()->create();
    $t = CertificateTemplate::factory()->for($dept)->withVersion()->create();
    $html = $this->actingAs(User::factory()->deptAdmin($dept)->create())
        ->get(route('admin.templates.edit', $t))->assertOk()->getContent();

    // Parse the page: the notice must sit inside an element hidden from lg up, and not inside the canvas.
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);
    $text = "contains(., 'The certificate designer needs a larger screen (at least 1024 px wide).')";
    $hasClass = fn (string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' {$c} ')";

    expect($xpath->query("//p[{$text}]")->length)->toBe(1)
        ->and($xpath->query("//*[{$hasClass('lg:hidden')}]//p[{$text}]")->length)->toBe(1)
        ->and($xpath->query("//*[{$hasClass('lg:block')}]//p[{$text}]")->length)->toBe(0)
        ->and($xpath->query("//*[{$hasClass('hidden')} and {$hasClass('lg:block')}]")->length)->toBeGreaterThan(0);
});
