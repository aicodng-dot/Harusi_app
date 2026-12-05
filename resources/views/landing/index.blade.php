@php
    $t = fn (string $key, array $replace = []) => __('landing.'.$key, $replace, $language);
    $customer = auth()->user()?->isCustomer();
    $start = $customer ? route('customer.home') : route('register');
    $base = asset('assets/workflow-01');
    $features = $t('feature_items');
@endphp
<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#092D25">
    <meta name="description" content="{{ $t('hero_description') }}">
    <title>PangaEvents · {{ $t('tagline') }}</title>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body>
    <a class="skip" href="#content">{{ $t('skip') }}</a>
    <header class="site-header">
        <div class="nav-shell">
            @include('landing.brand')
            @guest
                <a class="btn btn-outline mobile-signin" href="{{ route('login') }}">{{ $t('signin') }}</a>
            @endguest
            <button type="button" class="menu-toggle icon-btn" data-menu hidden aria-expanded="false" aria-controls="site-nav" aria-label="{{ $t('menu') }}"><x-landing-icon name="menu"/></button>
            <nav id="site-nav" class="site-nav" aria-label="{{ $t('menu') }}">
                <div class="nav-links">
                    @foreach (['designs', 'features', 'how', 'faqs', 'contact'] as $link)
                        <a href="#{{ $link }}">{{ $t($link) }}</a>
                    @endforeach
                </div>
                <div class="nav-actions">
                    <div class="languages" role="group" aria-label="{{ $t('language') }}">
                        <x-landing-icon name="globe"/>
                        @foreach (['sw' => 'SW', 'en' => 'EN'] as $code => $label)
                            <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($code === $language) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                    @guest
                        <a class="btn btn-outline desktop-signin" href="{{ route('login') }}">{{ $t('signin') }}</a>
                    @endguest
                    <a class="btn btn-gold" href="{{ $start }}"><x-landing-icon name="account"/>{{ $t($customer ? 'events' : 'register') }}</a>
                </div>
            </nav>
        </div>
    </header>

    <main id="content">
        <section class="hero" aria-labelledby="hero-title">
            <div class="hero-image">
                <img src="{{ $base }}/hero-1360.webp" srcset="{{ $base }}/hero-720.webp 720w, {{ $base }}/hero-1360.webp 1360w" sizes="(min-width: 960px) 59vw, 100vw" alt="{{ $t('hero_photo') }}" fetchpriority="high" width="1360" height="907">
                <p>{{ $t('hero_note') }}</p>
            </div>
            <div class="wrap hero-inner">
                <div class="hero-copy">
                    <h1 id="hero-title">{{ $t('hero_first') }} <em>{{ $t('hero_accent') }}</em></h1>
                    <p class="hero-description">{{ $t('hero_description') }}</p>
                    <ul class="hero-benefits">
                        @foreach (['edit' => 'beautiful', 'guests' => 'manage', 'qr' => 'qr', 'send' => 'share'] as $icon => $benefit)
                            <li><x-landing-icon :name="$icon"/>{{ $t($benefit) }}</li>
                        @endforeach
                    </ul>
                    <div class="actions hero-actions">
                        <a class="btn btn-gold" href="{{ $start }}"><x-landing-icon name="account"/>{{ $t($customer ? 'events' : 'register') }}</a>
                        <a class="btn btn-outline" href="#product-preview" data-watch><x-landing-icon name="play"/>{{ $t('watch') }}</a>
                    </div>
                </div>
            </div>
        </section>

        <ul class="wrap occasion-bar" aria-label="{{ $t('occasions') }}">
            @foreach (['weddings', 'send_offs', 'kitchen', 'corporate', 'anniversary'] as $occasion)
                <li><x-landing-icon :name="$occasion"/>{{ $t($occasion) }}</li>
            @endforeach
        </ul>

        <section class="wrap gallery {{ $showAll ? 'gallery-expanded' : '' }}" id="designs" aria-labelledby="design-title" data-reveal>
            <div class="gallery-copy">
                <p class="eyebrow">{{ $t('gallery_label') }}</p>
                <h2 id="design-title">{{ $t('gallery_title') }}</h2>
                <p>{{ $t('gallery_description') }}</p>
                <div class="actions">
                    <a class="btn btn-green" href="{{ route('landing', array_filter(['lang' => $language, 'all' => $showAll ? null : 1])) }}#designs">{{ $t($showAll ? 'carousel' : 'all') }}</a>
                    <a class="btn btn-light" href="{{ $customer ? route('customer.artwork') : route('register', ['design' => 'own']) }}"><x-landing-icon name="upload"/>{{ $t('upload') }}</a>
                </div>
            </div>
            <div class="gallery-stage">
                @unless ($showAll)
                    <div class="gallery-toolbar">
                        <div>
                            <span class="gallery-count" data-gallery-count data-format="{{ $t('design_range', ['range' => '__range__', 'count' => count($designs)]) }}" aria-live="polite" aria-atomic="true">{{ $t('design_total', ['count' => count($designs)]) }}</span>
                            <span class="gallery-swipe">{{ $t('swipe_designs') }}</span>
                        </div>
                    </div>
                @endunless
                <ul class="gallery-track {{ $showAll ? 'gallery-all' : '' }}" id="gallery-track" @unless ($showAll) data-gallery tabindex="0" aria-labelledby="design-title" @endunless>
                    @foreach ($designs as $id => [$category, $name, $width, $height])
                        <li class="gallery-card">
                            <a class="card-image" href="{{ $base }}/{{ $id }}.webp" data-preview="{{ $id }}" data-name="{{ $name }}" data-category="{{ $t($category) }}" data-signup="{{ route('register', ['design' => $id]) }}">
                                <img src="{{ $base }}/{{ $id }}-thumb.webp" width="{{ $width }}" height="{{ $height }}" alt="{{ $t('preview', ['name' => $name]) }}" loading="lazy" decoding="async">
                            </a>
                            @if ($customer)
                                <form method="post" action="{{ route('customer.artwork.select') }}">@csrf<input name="design" type="hidden" value="{{ $id }}"><button type="submit" class="card-use">{{ $t('use') }}</button></form>
                            @else
                                <a class="card-use" href="{{ route('register', ['design' => $id]) }}">{{ $t('use') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section id="features" class="wrap feature-strip" aria-label="{{ $t('features') }}" data-reveal>
            @foreach (array_slice($features, 0, 3, true) as $icon => [$title, $description])
                <article>
                    <span class="feature-icon"><x-landing-icon :name="$icon"/></span>
                    <div><h3>{{ $title }}</h3><p>{{ $description }}</p></div>
                </article>
            @endforeach
        </section>

        <section id="how" class="wrap how-band" aria-labelledby="how-title" data-reveal>
            <h2 id="how-title">{{ $t('how') }}</h2>
            <ol>
                @foreach ($t('steps') as $icon => [$title, $description])
                    <li><x-landing-icon :name="$icon"/><div><h3>{{ $title }}</h3><p>{{ $description }}</p></div></li>
                @endforeach
            </ol>
            <a class="btn btn-gold" href="{{ $start }}">{{ $t($customer ? 'events' : 'start') }}</a>
        </section>

        <section class="wrap demo" id="product-preview" aria-labelledby="demo-title" data-reveal>
            <div class="demo-copy">
                <p class="eyebrow">{{ $t('demo_label') }}</p>
                <h2 id="demo-title">{{ $t('demo_title') }}</h2>
                <p>{{ $t('demo_body') }}</p>
                <button class="btn btn-green" type="button" data-demo-toggle data-play="{{ $t('demo_play') }}" data-pause="{{ $t('demo_pause') }}" hidden><x-landing-icon name="play"/><span>{{ $t('demo_play') }}</span></button>
            </div>
            <div class="demo-board">
                <div class="demo-art" data-demo-art>
                    <img src="{{ $base }}/ivory-botanicals-thumb.webp" alt="{{ $t('preview', ['name' => 'Amina & Juma']) }}" width="400" height="566" loading="lazy">
                    <div class="demo-example" data-demo-example hidden>
                        @foreach ($t('demo_states') as $icon => [$firstLabel, $firstValue, $secondLabel, $secondValue])
                            <div class="demo-screen" data-demo-screen hidden>
                                <x-landing-icon :name="$icon"/>
                                <h3>{{ $features[$icon][0] }}</h3>
                                <dl>
                                    <div><dt>{{ $firstLabel }}</dt><dd>{{ $firstValue }}</dd></div>
                                    <div><dt>{{ $secondLabel }}</dt><dd>{{ $secondValue }}</dd></div>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="demo-details">
                    <p class="eyebrow">{{ $t('demo_preview') }}</p>
                    @foreach ($features as $icon => [$title, $description])
                        <div class="demo-item" data-feature>
                            <x-landing-icon :name="$icon"/>
                            <div><h3>{{ $title }}</h3><p>{{ $description }}</p></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="wrap faq" id="faqs" aria-labelledby="faq-title" data-reveal>
            <h2 id="faq-title">{{ $t('faq_title') }}</h2>
            <div class="faq-list">
                @foreach ($t('questions') as [$question, $answer])
                    <details><summary>{{ $question }}<span aria-hidden="true">+</span></summary><div class="faq-answer"><p>{{ $answer }}</p></div></details>
                @endforeach
            </div>
        </section>

        <section class="wrap pricing" id="pricing" aria-labelledby="pricing-title" data-reveal>
            <div class="pricing-intro">
                <p class="eyebrow">{{ $t('pricing_label') }}</p>
                <h2 id="pricing-title">{{ $t('pricing_title') }}</h2>
                <p>{{ $t('pricing_intro') }}</p>
            </div>
            <div class="pricing-card">
                <div class="pricing-card-main">
                    <p class="pricing-kicker">{{ $t('pricing_card_label') }}</p>
                    <p class="pricing-value">{{ $t('pricing_value') }}</p>
                    <p class="pricing-unit">{{ $t('pricing_unit') }}</p>
                    <p class="pricing-detail">{{ $t('pricing_detail') }}</p>
                    @if (config('app.support_email'))
                        <a class="btn btn-gold" href="mailto:{{ config('app.support_email') }}?subject={{ rawurlencode($t('pricing_email_subject')) }}">{{ $t('pricing_contact') }}</a>
                    @else
                        <a class="btn btn-gold" href="{{ route('landing', ['lang' => $language]) }}#designs">{{ $t('pricing_browse') }}</a>
                    @endif
                </div>
                <div class="pricing-card-side">
                    <p class="pricing-includes">{{ $t('pricing_includes') }}</p>
                    <ul>
                        @foreach ($t('pricing_items') as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                    <div class="pricing-custom">
                        <strong>{{ $t('pricing_custom_title') }}</strong>
                        <p>{{ $t('pricing_custom_body') }}</p>
                    </div>
                    <p class="pricing-note">{{ $t('pricing_note') }}</p>
                </div>
            </div>
        </section>

        <section class="wrap closing" aria-labelledby="closing-title" data-reveal>
            <h2 id="closing-title">{{ $t('final_title') }}</h2>
            <p>{{ $t('final_body') }}</p>
            <a class="btn btn-gold" href="{{ $start }}">{{ $t($customer ? 'events' : 'create_invitation') }}</a>
        </section>
    </main>

    <footer class="site-footer" id="contact">
        <div class="wrap footer-grid">
            @include('landing.brand')
            <div>
                <h2>{{ $t('contact') }}</h2>
                @if (config('app.support_email'))
                    <a href="mailto:{{ config('app.support_email') }}">{{ config('app.support_email') }}</a>
                @else
                    <p>{{ $t('contact_body') }}</p>
                @endif
            </div>
            <nav>
                <a href="#designs">{{ $t('designs') }}</a>
                <a href="#faqs">{{ $t('faqs') }}</a>
                <a href="{{ route('privacy') }}">{{ $t('privacy') }}</a>
                <a href="{{ route('terms', ['lang' => $language]) }}">{{ $t('terms') }}</a>
            </nav>
        </div>
    </footer>

    <dialog id="design-dialog" class="design-dialog" aria-labelledby="preview-title" data-dialog>
        <button class="icon-btn dialog-close" type="button" data-close aria-label="{{ $t('close') }}" autofocus><x-landing-icon name="close"/></button>
        <p class="eyebrow">{{ $t('artwork_note') }}</p>
        <h2 id="preview-title"></h2>
        <div class="dialog-stage">
            <button type="button" class="icon-btn" data-dialog-move="-1" aria-label="{{ $t('previous') }}"><x-landing-icon name="prev"/></button>
            <img data-dialog-image alt="">
            <button type="button" class="icon-btn" data-dialog-move="1" aria-label="{{ $t('next') }}"><x-landing-icon name="next"/></button>
        </div>
        <div class="actions dialog-actions">
            @if ($customer)
                <form method="post" action="{{ route('customer.artwork.select') }}">@csrf<input name="design" type="hidden" data-dialog-id><button type="submit" class="btn btn-green">{{ $t('use') }}</button></form>
            @else
                <a class="btn btn-green" data-dialog-signup>{{ $t('use') }}</a>
            @endif
            <a class="btn btn-light" data-dialog-original>{{ $t('full_size') }}</a>
        </div>
    </dialog>
</body>
</html>
