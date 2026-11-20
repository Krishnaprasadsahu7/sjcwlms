<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        return view('admin.settings.edit', [
            'college_name' => Settings::get('college_name'),
            'signup_enabled' => (bool) Settings::get('signup_enabled'),
            'bulk_upload_enabled' => (bool) Settings::get('bulk_upload_enabled'),
            'domains' => implode("\n", (array) Settings::get('allowed_email_domains')),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $data = $request->validate([
            'college_name' => ['required', 'string', 'max:150'],
            'signup_enabled' => ['sometimes', 'boolean'],
            'bulk_upload_enabled' => ['sometimes', 'boolean'],
            'allowed_email_domains' => ['nullable', 'string', 'max:5000', function ($attr, $value, $fail) {
                foreach (self::parseDomains((string) $value) as $domain) {
                    if (! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                        $fail("\"{$domain}\" is not a valid domain.");
                    }
                }
            }],
        ]);

        $domains = self::parseDomains((string) ($data['allowed_email_domains'] ?? ''));

        $new = [
            'college_name' => trim($data['college_name']),
            'signup_enabled' => $request->boolean('signup_enabled'),
            'bulk_upload_enabled' => $request->boolean('bulk_upload_enabled'),
            'allowed_email_domains' => $domains->all(),
        ];

        $changed = [];
        foreach ($new as $key => $value) {
            if (Settings::get($key) !== $value) {
                $changed[] = $key;
            }
            Settings::set($key, $value);
        }
        Audit::log('settings.updated', null, ['changed' => $changed]);

        return redirect()->route('admin.settings.edit')->with('status', 'Settings saved.');
    }

    /** @return Collection<int, string> */
    private static function parseDomains(string $raw)
    {
        return collect(preg_split('/\R/', $raw))
            ->map(fn ($d) => ltrim(strtolower(trim($d)), '@'))
            ->filter(fn ($d) => $d !== '')
            ->unique()->values();
    }

    private function ensureSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
    }
}
