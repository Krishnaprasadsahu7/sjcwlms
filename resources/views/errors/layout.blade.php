{{--
    403, 404, 419 and 429: a centred card in the live look (logo or college name, colours, fonts),
    or the built-in defaults when the appearance can't be read (ErrorPage::look() never throws).
    No navigation and no queries beyond look(); never shows exception details.
--}}
@php
    $look = \App\Support\ErrorPage::look();
    $viteTags = \App\Support\ErrorPage::viteTags();
    $signedIn = \App\Support\ErrorPage::signedIn();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') · {{ $look['college'] }}</title>

        @if ($look['fontsUrl'])
            <link rel="preconnect" href="https://fonts.bunny.net">
            <link href="{{ $look['fontsUrl'] }}" rel="stylesheet" />
        @endif
        @if ($viteTags !== null)
            {!! $viteTags !!}
        @endif
        @if ($look['themeUrl'])
            <link href="{{ $look['themeUrl'] }}" rel="stylesheet" />
        @endif
        @include('errors::partials.styles')
    </head>
    <body class="error-page">
        <main class="error-card">
            <a href="{{ url('/') }}" class="error-brand">
                @if ($look['logo'])
                    <img src="{{ $look['logo'] }}" alt="{{ $look['college'] }}">
                @elseif ($viteTags !== null)
                    <x-application-logo />
                @endif
                @unless ($look['logo'])
                    <span class="error-college">{{ $look['college'] }}</span>
                @endunless
            </a>

            <p class="error-code">@yield('code')</p>
            <h1 class="error-title">@yield('heading')</h1>
            <p class="error-text">@yield('message')</p>

            <div class="error-actions">
                @hasSection('button')
                    @yield('button')
                @else
                    <a href="{{ \App\Support\ErrorPage::homeUrl() }}" class="error-button">{{ $signedIn ? 'Go to your dashboard' : 'Go to the home page' }}</a>
                @endif
            </div>
        </main>
    </body>
</html>
