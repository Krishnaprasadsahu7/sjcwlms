<?php

use App\Models\Certificate;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\CertificateIssued;
use App\Support\Appearance\AppearanceStore;
use App\Support\Settings;
use App\Support\SettingsStore;
use Illuminate\Notifications\Messages\MailMessage;

function publishBrandedAppearance(array $changes): void
{
    $store = app(AppearanceStore::class);
    $draft = array_replace_recursive($store->draft(), $changes);
    $store->saveDraft($draft);
    $store->publish(User::factory()->superAdmin()->create());

    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);
}

function renderedMails(): array
{
    $cert = Certificate::factory()->create();
    $student = $cert->user;

    return [
        'certificate' => (string) (new CertificateIssued($cert))->toMail($student)->render(),
        'approved' => (string) (new AccountApproved)->toMail($student)->render(),
    ];
}

beforeEach(function () {
    config(['app.url' => 'http://lms.example.edu']);
    url()->forceRootUrl('http://lms.example.edu');
});

it('brands emails with the live logo, primary colour and footer text', function () {
    $logo = '0b8e6c1e-3f2a-4c1d-9e7b-5a6f4d3c2b1a.png';
    $dark = '1c9f7d2f-4a3b-4d2e-8f8c-6b7a5e4d3c2b.png';
    publishBrandedAppearance([
        'identity' => ['logo_light' => $logo, 'logo_dark' => $dark],
        'colours' => ['primary' => '#8C1C3A', 'primary_fg' => '#FFFFFF'],
        'footer' => ['text' => "St Joseph's College, Vizag"],
    ]);
    Settings::set('college_name', 'St Joseph College');

    foreach (renderedMails() as $name => $html) {
        $logoUrl = route('branding.show', $logo);
        expect($logoUrl)->toStartWith('http://lms.example.edu/branding/')
            ->and($html)->toMatch('#<img[^>]+src="'.preg_quote($logoUrl, '#').'"#')
            ->and($html)->not->toContain($dark)
            ->and($html)->toMatch('/<a [^>]*class="button button-primary"[^>]*style="[^"]*background-color: ?#8C1C3A/i')
            ->and($html)->toContain("St Joseph's College, Vizag")
            ->and($html)->not->toContain('laravel.com')
            ->and($html)->not->toContain('#1D5CDE');
    }
});

it('falls back to the college name and the default primary when nothing is published', function () {
    Settings::set('college_name', 'Andhra Arts & Science College');

    foreach (renderedMails() as $html) {
        expect($html)->toContain('Andhra Arts &amp; Science College')
            ->and($html)->not->toContain('/branding/')
            ->and($html)->toMatch('/<a [^>]*class="button button-primary"[^>]*style="[^"]*background-color: ?#1D5CDE/i')
            ->and($html)->toMatch('/class="header"[^>]*style="[^"]*#1D5CDE/i');
    }
});

it('escapes footer text and never lets it reach markup', function () {
    publishBrandedAppearance(['footer' => ['text' => '<script>alert(1)</script> **bold**']]);

    $html = (string) (new AccountApproved)->toMail(User::factory()->create())->render();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->not->toContain('<strong>bold</strong>');
});

it('uses the danger colour for error emails', function () {
    publishBrandedAppearance(['colours' => ['danger' => '#AA0011']]);

    $html = (string) (new MailMessage)->error()->line('x')->action('Fix it', 'http://lms.example.edu/x')->render();

    expect($html)->toMatch('/class="button button-error"[^>]*style="[^"]*background-color: ?#AA0011/i');
});

it('names the college in the mail header and footer from the live version, not the setting', function () {
    publishBrandedAppearance(['identity' => ['college_name' => 'Live Name College']]);
    // A stale setting (e.g. read by a long-running queue worker) must not mix with the live logo.
    Settings::set('college_name', 'Stale Name College');

    foreach (renderedMails() as $html) {
        $header = substr($html, strpos($html, 'class="header"'));
        $header = substr($header, 0, strpos($header, '</td>'));
        expect($header)->toContain('Live Name College')->not->toContain('Stale Name College')
            ->and($html)->toContain('© '.date('Y').' Live Name College.')
            ->and($html)->not->toContain('© '.date('Y').' Stale Name College.');
    }
});
