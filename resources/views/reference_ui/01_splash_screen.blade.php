@php
    $t = fn (string $key) => __('01_splash_screen.'.$key, [], $language);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#03241a">
    <title>{{ $t('page_title') }}</title>
    <link rel="preload" as="image" href="{{ asset('assets/reference_ui/01_Splash_Screen/01_Splash_Screen_PangaEvents_Mark.png') }}">
    @vite('resources/css/reference_ui/01_splash_screen.css')
</head>
<body class="splash-body">
    <main class="splash" aria-labelledby="splash-brand">
        <img class="splash-leaf splash-leaf-tl" src="{{ asset('assets/brand/gold_leaf_left.webp') }}" width="175" height="330" alt="" aria-hidden="true">
        <img class="splash-leaf splash-leaf-tr" src="{{ asset('assets/brand/gold_sprig_tr.webp') }}" width="190" height="240" alt="" aria-hidden="true">

        <nav class="splash-lang" aria-label="Language">
            @foreach (['sw' => 'SW', 'en' => 'EN'] as $locale => $label)
                <a href="{{ route('reference_ui.01_splash_screen.show', ['lang' => $locale]) }}" hreflang="{{ $locale }}" @if ($language === $locale) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="splash-center">
            <img class="splash-mark" src="{{ asset('assets/reference_ui/01_Splash_Screen/01_Splash_Screen_PangaEvents_Mark.png') }}" width="206" height="296" alt="">
            <h1 id="splash-brand" class="splash-wordmark">PangaEvents</h1>
            <p class="splash-kind">{{ $t('kind') }}</p>
            <span class="splash-rule" aria-hidden="true"></span>
            <p class="splash-tagline">{{ $t('tagline') }}</p>
            <ul class="splash-features">
                @foreach (__('01_splash_screen.features', [], $language) as $feature)
                    <li>{{ $feature }}</li>
                @endforeach
            </ul>
        </div>

        <div class="splash-actions">
            <a class="splash-primary" href="{{ route('login', ['lang' => $language]) }}">{{ $t('sign_in') }}</a>
            <p class="splash-new">{{ $t('new_here') }} <a href="{{ route('register', ['lang' => $language]) }}">{{ $t('create_account') }}</a></p>
        </div>
    </main>
</body>
</html>
