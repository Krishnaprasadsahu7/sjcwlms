<?php

namespace App\Support\Appearance;

use App\Support\Settings;

/**
 * The appearance data shape, its defaults (identical to the look before Phase 5B),
 * the whitelists and normalise(), the single gate every draft and version passes through.
 */
class AppearanceDefaults
{
    /** Colour key => CSS custom property (value is a space-separated RGB triplet). */
    public const COLOUR_KEYS = [
        'primary' => '--c-primary',
        'primary_fg' => '--c-primary-fg',
        'secondary' => '--c-secondary',
        'accent' => '--c-accent',
        'header_bg' => '--c-header-bg',
        'header_fg' => '--c-header-fg',
        'link' => '--c-link',
        'success' => '--c-success',
        'warning' => '--c-warning',
        'danger' => '--c-danger',
        'page' => '--c-page',
        'ink' => '--c-ink',
    ];

    /** Font name => fonts.bunny.net family slug. The only names that can reach a page. */
    public const FONTS = [
        'DM Sans' => 'dm-sans',
        'Outfit' => 'outfit',
        'Inter' => 'inter',
        'Poppins' => 'poppins',
        'Lato' => 'lato',
        'Merriweather' => 'merriweather',
        'Noto Sans' => 'noto-sans',
    ];

    /** Base size => html font-size in px. */
    public const SIZES = ['small' => 15, 'normal' => 16, 'large' => 17];

    /** Weights loaded for each role (the same as the layouts loaded before Phase 5B). */
    public const BODY_WEIGHTS = [400, 500, 600, 700];

    public const HEADING_WEIGHTS = [500, 600, 700, 800];

    /** Renamable menu entries => default label. */
    public const MENU_LABEL_KEYS = [
        'courses' => 'Courses',
        'my_courses' => 'My courses',
        'catalogue' => 'Browse courses',
        'my_certificates' => 'My certificates',
        'certificates' => 'Certificates',
    ];

    public const SOCIAL_KEYS = ['facebook', 'instagram', 'youtube', 'linkedin', 'x'];

    public const MAX_BANNERS = 5;

    public const MAX_FOOTER_LINKS = 8;

    /** Default colours: today's resources/css/app.css :root values. */
    public const DEFAULT_COLOURS = [
        'primary' => '#1D5CDE',
        'primary_fg' => '#FFFFFF',
        'secondary' => '#F7701E',
        'accent' => '#7C4DFF',
        'header_bg' => '#FFFFFF',
        'header_fg' => '#161C2D',
        'link' => '#1D5CDE',
        'success' => '#0CA678',
        'warning' => '#F59E0B',
        'danger' => '#E12D39',
        'page' => '#F5F7FB',
        'ink' => '#161C2D',
    ];

    /** Built-in presets: full colour sets (keys not named in the plan come from Default). */
    public const PRESETS = [
        'Default' => self::DEFAULT_COLOURS,
        'Ocean' => ['primary' => '#1D5A8A', 'link' => '#1D5A8A', 'secondary' => '#12B0C8', 'accent' => '#1C2563'] + self::DEFAULT_COLOURS,
        'Maroon' => ['primary' => '#8C1C3A', 'link' => '#8C1C3A', 'secondary' => '#D9A441', 'accent' => '#3B2F63'] + self::DEFAULT_COLOURS,
        'Forest' => ['primary' => '#1F6E43', 'link' => '#1F6E43', 'secondary' => '#E3A008', 'accent' => '#2B4C7E'] + self::DEFAULT_COLOURS,
    ];

    /** Maximum lengths for plain-text fields (also enforced, with messages, by the Task 2 request). */
    private const LIMITS = [
        'identity.college_name' => 150,
        'identity.short_name' => 30,
        'identity.tagline' => 150,
        'login.welcome_heading' => 120,
        'login.welcome_text' => 600,
        'announcement.text' => 200,
        'footer.text' => 300,
        'footer.contact_email' => 255,
        'footer.contact_phone' => 30,
        'footer.address' => 300,
        'link_label' => 40,
        'menu_label' => 30,
    ];

    private const HEX = '/^#[0-9A-Fa-f]{6}$/';

    /** Branding image file names as stored by the upload (served by /branding/{file}). */
    private const IMAGE_FILE = '/^[0-9a-f-]{36}\.png$/D';

    /**
     * The college name a version or draft gets when it has none (rows from before the name
     * moved into the appearance data): the current college_name setting, else the app name.
     */
    public static function collegeName(): string
    {
        try {
            $name = Settings::get('college_name');
        } catch (\Throwable $e) {
            report($e);
            $name = null;
        }
        $name = is_string($name) ? mb_substr(trim($name), 0, self::LIMITS['identity.college_name']) : '';

        return $name !== '' ? $name : (string) config('app.name');
    }

    public static function defaults(): array
    {
        return [
            'identity' => [
                'college_name' => self::collegeName(),
                'short_name' => '',
                'tagline' => '',
                'logo_light' => null,
                'logo_dark' => null,
                'favicon' => null,
            ],
            'colours' => self::DEFAULT_COLOURS,
            'fonts' => ['heading' => 'Outfit', 'body' => 'DM Sans', 'size' => 'normal'],
            'login' => [
                'background_type' => 'colour',
                'background_colour' => null,
                'background_image' => null,
                'welcome_heading' => '',
                'welcome_text' => '',
                'banners' => [],
            ],
            'announcement' => ['text' => '', 'colour' => self::DEFAULT_COLOURS['primary'], 'enabled' => false, 'ends_at' => null],
            'footer' => [
                'text' => '',
                'contact_email' => '',
                'contact_phone' => '',
                'address' => '',
                'links' => [],
                'social' => array_fill_keys(self::SOCIAL_KEYS, ''),
            ],
            'menu_labels' => array_fill_keys(array_keys(self::MENU_LABEL_KEYS), ''),
        ];
    }

    /**
     * Returns a complete, valid appearance array: unknown keys dropped, invalid values
     * replaced by their defaults, text trimmed to its limit. Safe for any input.
     */
    public static function normalise(mixed $data): array
    {
        $in = is_array($data) ? $data : [];
        $d = self::defaults();
        $section = fn (string $k) => is_array($in[$k] ?? null) ? $in[$k] : [];

        $identity = $section('identity');
        $colours = $section('colours');
        $fonts = $section('fonts');
        $login = $section('login');
        $ann = $section('announcement');
        $footer = $section('footer');
        $labels = $section('menu_labels');

        $out = $d;

        $out['identity']['college_name'] = self::text($identity['college_name'] ?? '', self::LIMITS['identity.college_name']);
        if ($out['identity']['college_name'] === '') {
            $out['identity']['college_name'] = $d['identity']['college_name'];
        }
        $out['identity']['short_name'] = self::text($identity['short_name'] ?? '', self::LIMITS['identity.short_name']);
        $out['identity']['tagline'] = self::text($identity['tagline'] ?? '', self::LIMITS['identity.tagline']);
        foreach (['logo_light', 'logo_dark', 'favicon'] as $k) {
            $out['identity'][$k] = self::image($identity[$k] ?? null);
        }

        foreach (self::COLOUR_KEYS as $k => $_) {
            $out['colours'][$k] = self::hex($colours[$k] ?? null) ?? $d['colours'][$k];
        }

        $out['fonts']['heading'] = self::font($fonts['heading'] ?? null) ?? $d['fonts']['heading'];
        $out['fonts']['body'] = self::font($fonts['body'] ?? null) ?? $d['fonts']['body'];
        $size = $fonts['size'] ?? null;
        $out['fonts']['size'] = is_string($size) && isset(self::SIZES[$size]) ? $size : $d['fonts']['size'];

        $out['login']['background_type'] = in_array($login['background_type'] ?? null, ['colour', 'image'], true)
            ? $login['background_type'] : $d['login']['background_type'];
        $out['login']['background_colour'] = self::hex($login['background_colour'] ?? null);
        $out['login']['background_image'] = self::image($login['background_image'] ?? null);
        $out['login']['welcome_heading'] = self::text($login['welcome_heading'] ?? '', self::LIMITS['login.welcome_heading']);
        $out['login']['welcome_text'] = self::text($login['welcome_text'] ?? '', self::LIMITS['login.welcome_text']);
        $banners = is_array($login['banners'] ?? null) ? $login['banners'] : [];
        $out['login']['banners'] = array_slice(array_values(array_filter(array_map(self::image(...), $banners))), 0, self::MAX_BANNERS);

        $out['announcement']['text'] = self::text($ann['text'] ?? '', self::LIMITS['announcement.text']);
        $out['announcement']['colour'] = self::hex($ann['colour'] ?? null) ?? $d['announcement']['colour'];
        $out['announcement']['enabled'] = filter_var($ann['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        $endsAt = $ann['ends_at'] ?? null;
        $out['announcement']['ends_at'] = is_string($endsAt) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endsAt)
            && checkdate((int) substr($endsAt, 5, 2), (int) substr($endsAt, 8, 2), (int) substr($endsAt, 0, 4)) ? $endsAt : null;

        foreach (['text', 'contact_email', 'contact_phone', 'address'] as $k) {
            $out['footer'][$k] = self::text($footer[$k] ?? '', self::LIMITS['footer.'.$k]);
        }
        if ($out['footer']['contact_email'] !== '' && ! filter_var($out['footer']['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $out['footer']['contact_email'] = '';
        }
        $links = [];
        foreach (is_array($footer['links'] ?? null) ? $footer['links'] : [] as $link) {
            $label = self::text(is_array($link) ? ($link['label'] ?? '') : '', self::LIMITS['link_label']);
            $url = self::url(is_array($link) ? ($link['url'] ?? null) : null, ['http', 'https']);
            if ($label !== '' && $url !== null) {
                $links[] = ['label' => $label, 'url' => $url];
            }
        }
        $out['footer']['links'] = array_slice($links, 0, self::MAX_FOOTER_LINKS);
        $social = is_array($footer['social'] ?? null) ? $footer['social'] : [];
        foreach (self::SOCIAL_KEYS as $k) {
            $out['footer']['social'][$k] = self::url($social[$k] ?? null, ['https']) ?? '';
        }

        foreach (self::MENU_LABEL_KEYS as $k => $_) {
            $out['menu_labels'][$k] = self::text($labels[$k] ?? '', self::LIMITS['menu_label']);
        }

        return $out;
    }

    /** A valid #RRGGBB (upper-cased) or null. */
    public static function hex(mixed $v): ?string
    {
        return is_string($v) && preg_match(self::HEX, $v) ? strtoupper($v) : null;
    }

    /** A whitelisted font name or null. */
    public static function font(mixed $v): ?string
    {
        return is_string($v) && isset(self::FONTS[$v]) ? $v : null;
    }

    private static function text(mixed $v, int $max): string
    {
        if (! is_string($v) && ! is_int($v) && ! is_float($v)) {
            return '';
        }

        return mb_substr(trim((string) $v), 0, $max);
    }

    private static function image(mixed $v): ?string
    {
        return is_string($v) && preg_match(self::IMAGE_FILE, $v) ? $v : null;
    }

    /** @param  list<string>  $schemes */
    private static function url(mixed $v, array $schemes): ?string
    {
        if (! is_string($v) || ($v = trim($v)) === '' || strlen($v) > 2048 || ! filter_var($v, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($v, PHP_URL_SCHEME)), $schemes, true) ? $v : null;
    }
}
