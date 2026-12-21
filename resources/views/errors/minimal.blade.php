{{--
    500 and 503: fully static. No database, no Vite, no Appearance or session/auth calls, so it
    renders when the database is down and when pre-rendered by `php artisan down --render="errors::503"`.
    Colours are the built-in defaults (inline styles); the name is config('app.name').
--}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') · {{ config('app.name') }}</title>
        @include('errors::partials.styles')
    </head>
    <body class="error-page">
        <main class="error-card">
            <div class="error-brand">
                <span class="error-college">{{ config('app.name') }}</span>
            </div>

            <p class="error-code">@yield('code')</p>
            <h1 class="error-title">@yield('heading')</h1>
            <p class="error-text">@yield('message')</p>
            @yield('extra')

            @hasSection('button')
                <div class="error-actions">
                    @yield('button')
                </div>
            @endif
        </main>
    </body>
</html>
