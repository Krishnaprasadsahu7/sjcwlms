<?php

return [
    // Timezone for scheduled jobs (queue worker, video re-check, weekly summary).
    'schedule_timezone' => env('SCHEDULE_TIMEZONE', 'Asia/Kolkata'),

    // Proxies whose X-Forwarded-* headers are believed: null = none (the default), '*' = the
    // calling proxy whatever its IP (Cloudflare, a load balancer), or a list of IPs/CIDRs.
    'trusted_proxies' => (static function (?string $raw): array|string|null {
        $raw = trim((string) $raw);
        if ($raw === '*') {
            return '*';
        }
        $list = array_values(array_filter(array_map('trim', explode(',', $raw)), fn (string $ip) => $ip !== ''));

        return $list === [] ? null : $list;
    })(env('TRUSTED_PROXIES')),

    // Strict-Transport-Security max-age in seconds (sent only over HTTPS in production). Blank = one year.
    'hsts_max_age' => (static fn (mixed $raw): int => trim((string) $raw) === '' ? 31536000 : (int) $raw)(env('HSTS_MAX_AGE')),

    // Content-Security-Policy: enforce (default) | report (Report-Only, for trying a change) | off.
    'csp' => env('CSP_MODE', 'enforce'),

    // Load fixture (lms:load-fixture): normally only allowed in a database whose name ends in _load. A test sets this
    // to also allow _test databases. Never set it outside tests.
    'load_fixture_allow' => false,
];
