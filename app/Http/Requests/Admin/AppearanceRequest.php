<?php

namespace App\Http\Requests\Admin;

use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Appearance form (saved to the draft). Validates with messages; AppearanceDefaults::normalise()
 * still cleans whatever is stored, so nothing invalid can reach a page or /theme.css.
 */
class AppearanceRequest extends FormRequest
{
    private const HEX = 'regex:/^#[0-9A-Fa-f]{6}$/D';

    /** Same rule as AppearanceDefaults::IMAGE_FILE (bare branding file names; /D: no trailing newline). */
    private const IMAGE = 'regex:/^[0-9a-f-]{36}\.png$/D';

    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        // A list the form sends no inputs for (every banner or link removed) is empty, not unchanged.
        foreach (['login' => 'banners', 'footer' => 'links'] as $section => $list) {
            $value = $this->input($section);
            if (is_array($value) && ! is_array($value[$list] ?? null)) {
                $value[$list] = [];
                $this->merge([$section => $value]);
            }
        }

        // Blank footer link rows (the form always offers an empty one) are not links.
        $links = $this->input('footer.links');
        if (is_array($links)) {
            $links = array_values(array_filter($links, fn ($l) => ! is_array($l)
                || trim((string) ($l['label'] ?? '')) !== '' || trim((string) ($l['url'] ?? '')) !== ''));
            $footer = (array) $this->input('footer');
            $footer['links'] = $links;
            $this->merge(['footer' => $footer]);
        }

        // Colour fields are case-insensitive; a hex typed without '#' is accepted.
        $colours = $this->input('colours');
        if (is_array($colours)) {
            foreach ($colours as $k => $v) {
                if (is_string($v) && preg_match('/^[0-9A-Fa-f]{6}$/', trim($v))) {
                    $colours[$k] = '#'.trim($v);
                } elseif (is_string($v)) {
                    $colours[$k] = trim($v);
                }
            }
            $this->merge(['colours' => $colours]);
        }

        $announcement = $this->input('announcement');
        if (is_array($announcement)) {
            $announcement['enabled'] = filter_var($announcement['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $this->merge(['announcement' => $announcement]);
        }
    }

    public function rules(): array
    {
        $fonts = array_keys(AppearanceDefaults::FONTS);
        $rules = [
            'college_name' => ['required', 'string', 'max:150'],

            'identity' => ['array'],
            'identity.short_name' => ['nullable', 'string', 'max:30'],
            'identity.tagline' => ['nullable', 'string', 'max:150'],
            'identity.logo_light' => ['nullable', 'string', self::IMAGE],
            'identity.logo_dark' => ['nullable', 'string', self::IMAGE],
            'identity.favicon' => ['nullable', 'string', self::IMAGE],

            'colours' => ['required', 'array'],

            'fonts' => ['required', 'array'],
            'fonts.heading' => ['required', Rule::in($fonts)],
            'fonts.body' => ['required', Rule::in($fonts)],
            'fonts.size' => ['required', Rule::in(array_keys(AppearanceDefaults::SIZES))],

            'login' => ['array'],
            'login.background_type' => ['nullable', Rule::in(['colour', 'image'])],
            'login.background_colour' => ['nullable', 'string', self::HEX],
            'login.background_image' => ['nullable', 'string', self::IMAGE],
            'login.welcome_heading' => ['nullable', 'string', 'max:120'],
            'login.welcome_text' => ['nullable', 'string', 'max:600'],
            'login.banners' => ['nullable', 'array', 'max:'.AppearanceDefaults::MAX_BANNERS],
            'login.banners.*' => ['string', self::IMAGE],

            'announcement' => ['array'],
            'announcement.text' => ['nullable', 'string', 'max:200'],
            'announcement.colour' => ['nullable', 'string', self::HEX],
            'announcement.enabled' => ['boolean'],
            'announcement.ends_at' => ['nullable', 'date_format:Y-m-d'],

            'footer' => ['array'],
            'footer.text' => ['nullable', 'string', 'max:300'],
            'footer.contact_email' => ['nullable', 'email', 'max:255'],
            'footer.contact_phone' => ['nullable', 'string', 'max:30'],
            'footer.address' => ['nullable', 'string', 'max:300'],
            'footer.links' => ['nullable', 'array', 'max:'.AppearanceDefaults::MAX_FOOTER_LINKS],
            'footer.links.*' => ['array'],
            'footer.links.*.label' => ['required', 'string', 'max:40'],
            'footer.links.*.url' => ['required', 'string', 'max:2048', 'url:http,https', 'regex:/^https?:\/\//i'],
            'footer.social' => ['nullable', 'array'],

            'menu_labels' => ['nullable', 'array'],

            'apply_preset' => ['nullable', 'string', Rule::in(array_column(app(AppearanceStore::class)->presets(), 'name'))],
        ];

        foreach (array_keys(AppearanceDefaults::COLOUR_KEYS) as $key) {
            $rules["colours.$key"] = ['required', 'string', self::HEX];
        }
        foreach (AppearanceDefaults::SOCIAL_KEYS as $key) {
            $rules["footer.social.$key"] = ['nullable', 'string', 'max:2048', 'url:https', 'regex:/^https:\/\//i'];
        }
        foreach (array_keys(AppearanceDefaults::MENU_LABEL_KEYS) as $key) {
            $rules["menu_labels.$key"] = ['nullable', 'string', 'max:30'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'colours.*.required' => 'Choose a colour for :attribute.',
            'colours.*.regex' => ':attribute must be a colour like #1D5CDE.',
            'login.background_colour.regex' => 'The login background must be a colour like #1D5CDE.',
            'announcement.colour.regex' => 'The announcement colour must be a colour like #1D5CDE.',
            'fonts.*.in' => 'Choose :attribute from the list.',
            'footer.links.max' => 'The footer can have at most '.AppearanceDefaults::MAX_FOOTER_LINKS.' links.',
            'footer.links.*.label.required' => 'Give footer link :position a label.',
            'footer.links.*.url.required' => 'Give footer link :position a web address.',
            'footer.links.*.url.url' => 'Footer link :position must be a web address starting with http:// or https://.',
            'footer.links.*.url.regex' => 'Footer link :position must be a web address starting with http:// or https://.',
            'footer.social.*.url' => 'The :attribute link must be a web address starting with https://.',
            'footer.social.*.regex' => 'The :attribute link must be a web address starting with https://.',
            'menu_labels.*.max' => 'Menu labels can be at most 30 characters.',
            'login.banners.max' => 'The landing page can have at most '.AppearanceDefaults::MAX_BANNERS.' banners.',
            'identity.*.regex' => 'This image is not a branding upload.',
            'login.background_image.regex' => 'This image is not a branding upload.',
            'login.banners.*.regex' => 'This image is not a branding upload.',
        ];
    }

    public function attributes(): array
    {
        $out = [
            'college_name' => 'college name',
            'identity.short_name' => 'short name',
            'fonts.heading' => 'the heading font',
            'fonts.body' => 'the body font',
        ];
        foreach (array_keys(AppearanceDefaults::COLOUR_KEYS) as $key) {
            $out["colours.$key"] = 'the '.str_replace('_', ' ', $key).' colour';
        }
        foreach (AppearanceDefaults::SOCIAL_KEYS as $key) {
            $out["footer.social.$key"] = $key === 'x' ? 'X' : ucfirst($key);
        }

        return $out;
    }
}
