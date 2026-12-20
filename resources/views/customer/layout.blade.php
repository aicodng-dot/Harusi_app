{{-- Workflow 02 customer shell: sidebar (desktop), app bar + bottom tabs (phones). --}}
@php
    $c = fn (string $key, array $replace = []) => __('customer_events.'.$key, $replace, $language);
    $section = $section ?? 'events';
    $languageUrl = fn (string $code) => request()->fullUrlWithQuery(['lang' => $code]);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#faf7f0">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') · PangaEvents</title>
    @vite(['resources/css/customer.css', 'resources/js/customer.js'])
</head>
<body class="cx-body @yield('body-class')">
<a class="cx-skip" href="#cx-main">{{ __('landing.skip', [], $language) }}</a>
<div class="cx-shell">
    <aside class="cx-sidebar" aria-label="{{ $c('nav.label') }}">
        <a class="cx-brand" href="{{ route('customer.home') }}">
            <img src="{{ asset('assets/workflow-01/mark.png') }}" width="59" height="47" alt="">
            <span>Panga<span>Events</span></span>
        </a>
        <nav class="cx-nav">
            @foreach (['events' => [route('customer.home'), 'events'], 'help' => [route('customer.help'), 'help'], 'account' => [route('customer.profile'), 'account']] as $item => [$url, $icon])
                <a @class(['cx-nav-link', 'is-active' => $section === $item]) href="{{ $url }}" @if ($section === $item) aria-current="page" @endif>
                    <x-ui-icon :name="$icon"/><span>{{ $c('nav.'.$item) }}</span>
                </a>
            @endforeach
        </nav>
        <nav class="cx-languages" aria-label="{{ __('landing.language', [], $language) }}">
            @foreach (['sw' => 'SW', 'en' => 'EN'] as $code => $label)
                <a @class(['cx-language', 'is-active' => $language === $code]) href="{{ $languageUrl($code) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($language === $code) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form class="cx-signout" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="cx-nav-link"><x-ui-icon name="logout"/><span>{{ __('customer.logout', [], $language) }}</span></button>
        </form>
    </aside>

    <div class="cx-content">
        @hasSection('appbar')
            @yield('appbar')
        @else
            <header class="cx-appbar cx-appbar-home">
                <a class="cx-brand cx-brand-compact" href="{{ route('customer.home') }}">
                    <img src="{{ asset('assets/workflow-01/mark.png') }}" width="59" height="47" alt="">
                    <span>Panga<span>Events</span></span>
                </a>
                <nav class="cx-languages cx-languages-compact" aria-label="{{ __('landing.language', [], $language) }}">
                    @foreach (['sw' => 'SW', 'en' => 'EN'] as $code => $label)
                        <a @class(['cx-language', 'is-active' => $language === $code]) href="{{ $languageUrl($code) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($language === $code) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <a class="cx-icon-button" href="{{ route('customer.profile') }}" aria-label="{{ $c('nav.account') }}"><x-ui-icon name="account"/></a>
            </header>
        @endif

        <main id="cx-main" class="cx-main" tabindex="-1">
            @yield('main')
        </main>
    </div>

    @unless (View::hasSection('appbar'))
        <nav class="cx-tabbar" aria-label="{{ $c('nav.label') }}">
            @foreach (['events' => [route('customer.home'), 'events'], 'help' => [route('customer.help'), 'help'], 'account' => [route('customer.profile'), 'account']] as $item => [$url, $icon])
                <a @class(['cx-tab', 'is-active' => $section === $item]) href="{{ $url }}" @if ($section === $item) aria-current="page" @endif>
                    <x-ui-icon :name="$icon"/><span>{{ $c('nav.'.$item) }}</span>
                </a>
            @endforeach
        </nav>
    @endunless
</div>
</body>
</html>
