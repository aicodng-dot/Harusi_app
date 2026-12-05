<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#092D25">
    <title>@yield('title') · PangaEvents</title>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body class="panel-page">
<header class="site-header">
    <div class="nav-shell">
        @include('landing.brand')
        <nav class="languages" aria-label="{{ __('landing.language', [], $language) }}">
            <x-landing-icon name="globe"/>
            @foreach (['sw' => 'SW', 'en' => 'EN'] as $code => $label)
                <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($code === $language) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</header>
<main class="panel @yield('panel-class')">
    @yield('body')
</main>
</body>
</html>