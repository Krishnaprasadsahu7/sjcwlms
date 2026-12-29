<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Health\HealthCheck;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        return view('admin.settings.edit', [
            'signup_enabled' => (bool) Settings::get('signup_enabled'),
            'signup_requires_approval' => (bool) Settings::get('signup_requires_approval'),
            'bulk_upload_enabled' => (bool) Settings::get('bulk_upload_enabled'),
            'weekly_summary_enabled' => (bool) Settings::get('weekly_summary_enabled'),
            'mailer' => config('mail.default'),
            'mail_from' => config('mail.from.address'),
            'app_url' => (string) config('app.url'),
            'app_url_warning' => str_starts_with((string) config('app.url'), 'http://localhost')
                || (str_starts_with((string) config('app.url'), 'http://') && ! app()->environment('local')),
            'failed_emails' => DB::table('failed_jobs')->count(),
            'domains' => implode("\n", (array) Settings::get('allowed_email_domains')),
            'health' => app(HealthCheck::class)->run('web'),
            'principal' => PrincipalSignature::forPage(),
            'principal_missing' => PrincipalSignature::departmentsWithoutPrincipal(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $data = $request->validate([
            'signup_enabled' => ['sometimes', 'boolean'],
            'signup_requires_approval' => ['sometimes', 'boolean'],
            'bulk_upload_enabled' => ['sometimes', 'boolean'],
            'weekly_summary_enabled' => ['sometimes', 'boolean'],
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
            'signup_enabled' => $request->boolean('signup_enabled'),
            'signup_requires_approval' => $request->boolean('signup_requires_approval'),
            'bulk_upload_enabled' => $request->boolean('bulk_upload_enabled'),
            'weekly_summary_enabled' => $request->boolean('weekly_summary_enabled'),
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

    public function testEmail(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $college = Settings::get('college_name');
        $to = $request->user()->email;
        try {
            Mail::raw("This is a test email from {$college}. If you can read it, outgoing email works.", function ($m) use ($to, $college) {
                $m->to($to)->subject("Test email from {$college}");
            });
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.settings.edit')
                ->with('warning', 'The test email could not be sent. Check the MAIL_* settings in the server .env file.');
        }

        return redirect()->route('admin.settings.edit')->with('status', "Test email sent to {$to}.");
    }

    public function retryFailedEmails(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $count = DB::table('failed_jobs')->count();
        if ($count > 0) {
            try {
                Artisan::call('queue:retry', ['id' => ['all']]);
            } catch (\Throwable $e) {
                // E.g. the queue table is missing or a payload cannot be re-queued: tell the admin instead of a 500.
                report($e);

                return redirect()->route('admin.settings.edit')
                    ->with('warning', 'The failed emails could not be retried. Please try again, or check the queue settings.');
            }
            Audit::log('mail.retried', null, ['count' => $count]);
        }

        return redirect()->route('admin.settings.edit')
            ->with('status', $count > 0 ? "Retrying {$count} failed ".Str::plural('email', $count).'.' : 'No failed emails to retry.');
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
