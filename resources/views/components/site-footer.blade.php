@props(['appearance' => null])
@php
    // The public footer (landing, login, verify). Text is plain and escaped; links are the
    // http(s) URLs that AppearanceDefaults::normalise() kept, opened in a new tab.
    $appearance ??= \App\Support\Appearance\Appearance::live();
    $footer = $appearance['footer'];
    $college = $appearance['identity']['college_name'];
    $phoneHref = preg_replace('/(?!^\+)[^0-9]/', '', $footer['contact_phone']);
    $socialNames = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X'];
    $social = array_filter(array_intersect_key($footer['social'], $socialNames), fn ($url) => is_string($url) && $url !== '');
    $hasDetails = $footer['text'] !== '' || $footer['contact_email'] !== '' || $footer['contact_phone'] !== ''
        || $footer['address'] !== '' || $footer['links'] !== [] || $social !== [];
@endphp
<footer {{ $attributes->merge(['class' => 'border-t border-slate-100 bg-white']) }}>
    @if ($hasDetails)
        <div class="mx-auto grid max-w-7xl gap-8 px-4 pt-10 text-sm text-slate-500 sm:grid-cols-2 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="min-w-0 space-y-3">
                <p class="flex items-center gap-2 font-display font-semibold text-ink"><x-brand-logo :appearance="$appearance" surface="#FFFFFF" height="h-8" square="w-8" /> {{ $college }}</p>
                @if ($footer['text'] !== '')
                    <p class="whitespace-pre-line break-words">{{ $footer['text'] }}</p>
                @endif
                @if ($social)
                    <ul class="flex flex-wrap gap-2" aria-label="Social links">
                        @foreach ($social as $key => $url)
                            <li>
                                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $socialNames[$key] }}" class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600 transition hover:bg-primary hover:text-primary-fg focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        @switch($key)
                                            @case('facebook')<path d="M13.5 21v-7.5h2.5l.4-3h-2.9V8.6c0-.9.3-1.5 1.5-1.5h1.5V4.4c-.3 0-1.2-.1-2.2-.1-2.2 0-3.7 1.3-3.7 3.8v2.4H8v3h2.6V21h2.9Z"/>@break
                                            @case('instagram')<path d="M12 7.3a4.7 4.7 0 1 0 0 9.4 4.7 4.7 0 0 0 0-9.4Zm0 7.7a3 3 0 1 1 0-6 3 3 0 0 1 0 6Zm4.9-8.9a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 0 0 0-2.2ZM12 4.6c2.4 0 2.7 0 3.6.1 2.4.1 3.6 1.3 3.7 3.7.1.9.1 1.2.1 3.6s0 2.7-.1 3.6c-.1 2.4-1.3 3.6-3.7 3.7-.9.1-1.2.1-3.6.1s-2.7 0-3.6-.1c-2.4-.1-3.6-1.3-3.7-3.7-.1-.9-.1-1.2-.1-3.6s0-2.7.1-3.6C4.8 6 6 4.8 8.4 4.7c.9-.1 1.2-.1 3.6-.1ZM12 3c-2.4 0-2.8 0-3.7.1C5 3.2 3.2 5 3.1 8.3 3 9.2 3 9.6 3 12s0 2.8.1 3.7c.1 3.3 1.9 5.1 5.2 5.2.9.1 1.3.1 3.7.1s2.8 0 3.7-.1c3.3-.1 5.1-1.9 5.2-5.2.1-.9.1-1.3.1-3.7s0-2.8-.1-3.7c-.1-3.3-1.9-5.1-5.2-5.2C14.8 3 14.4 3 12 3Z"/>@break
                                            @case('youtube')<path d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2C2 8.8 2 12 2 12s0 3.2.4 4.8a2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.6.4-4.8.4-4.8s0-3.2-.4-4.8ZM10 15V9l5.2 3L10 15Z"/>@break
                                            @case('linkedin')<path d="M6.9 8.8H3.6V20h3.3V8.8ZM5.3 3.5a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 0 0 0-3.8ZM20.4 13.6c0-3-.6-5.1-4.1-5.1-1.7 0-2.8.9-3.2 1.8V8.8H9.9V20h3.3v-5.6c0-1.5.3-2.9 2.1-2.9 1.8 0 1.8 1.7 1.8 3V20h3.3v-6.4Z"/>@break
                                            @default<path d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.2-8.3L1.8 3h6.4l4.4 5.8L17.8 3Zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5Z"/>
                                        @endswitch
                                    </svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($footer['contact_email'] !== '' || $footer['contact_phone'] !== '' || $footer['address'] !== '')
                <div class="min-w-0">
                    <p class="font-display font-semibold text-ink">Contact</p>
                    <ul class="mt-3 space-y-2">
                        @if ($footer['contact_email'] !== '')
                            <li><a href="mailto:{{ $footer['contact_email'] }}" class="break-all hover:text-primary">{{ $footer['contact_email'] }}</a></li>
                        @endif
                        @if ($footer['contact_phone'] !== '')
                            <li>@if ($phoneHref !== '')<a href="tel:{{ $phoneHref }}" class="hover:text-primary">{{ $footer['contact_phone'] }}</a>@else{{ $footer['contact_phone'] }}@endif</li>
                        @endif
                        @if ($footer['address'] !== '')
                            <li class="whitespace-pre-line break-words">{{ $footer['address'] }}</li>
                        @endif
                    </ul>
                </div>
            @endif

            @if ($footer['links'] !== [])
                <nav class="min-w-0" aria-label="Footer links">
                    <p class="font-display font-semibold text-ink">Links</p>
                    <ul class="mt-3 space-y-2">
                        @foreach ($footer['links'] as $link)
                            <li><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="break-words hover:text-primary">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    @endif

    <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-8 text-center text-sm text-slate-500 sm:flex-row sm:px-6 sm:text-start lg:px-8">
        @unless ($hasDetails)
            <span class="flex items-center gap-2"><x-brand-logo :appearance="$appearance" surface="#FFFFFF" height="h-7" square="w-7" /> {{ $college }}</span>
        @endunless
        <a href="{{ route('verify.index') }}" class="link-action inline-flex items-center gap-1.5 rounded focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/20"><x-icon name="award" class="h-4 w-4" /> Verify a certificate</a>
        <span>&copy; {{ date('Y') }} {{ $college }}. All rights reserved.</span>
    </div>
</footer>
