@php
    $d = fn (string $key, array $replace = []) => __('customer_guests.done.'.$key, $replace, $language);
    $dc = fn (string $key, int $n, array $replace = []) => trans_choice('customer_guests.done.'.$key, $n, ['count' => $n] + $replace, $language);
    $ev = ['event' => $event->id];
    $cards = count($needCards);
    $shareUrl = route('customer.events.share', $ev);
    $icon = fn (string $path) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$path.'</svg>';
    $chevron = '<svg class="ga-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
    $config = [
        'ids' => $needCards,
        'batch' => \App\Http\Controllers\CustomerInvitationController::GENERATE_BATCH,
        'csrf' => csrf_token(),
        'generate' => route('customer.events.invitation.generate', $ev),
        'i18n' => ['creating' => $d('creating', ['done' => '__DONE__', 'total' => '__TOTAL__']), 'failed' => $d('cards_failed', ['count' => '__COUNT__']), 'network' => $d('network')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#fbfbf8">
    <title>{{ $dc('title', $added) }} · {{ $event->event_name }}</title>
    @vite(['resources/css/reference_ui/invitation_studio.css', 'resources/css/reference_ui/customer_shell.css', 'resources/js/reference_ui/customer_shell.js', 'resources/js/reference_ui/customer_guests_added.js'])
</head>
<body>
@include('reference_ui.partials.customer_shell')
<div class="is-page sh-page">
    <main class="is-main ga-wrap" id="cs-content" aria-labelledby="ga-heading">
        <section class="ga-hero" role="status">
            <span class="ga-check" aria-hidden="true">{!! $icon('<path d="m5 12.5 4.5 4.5L19 7.5"/>') !!}</span>
            <h1 id="ga-heading" tabindex="-1">{{ $dc('title', $added) }}</h1>
            <p class="ga-sub">{{ $d('sub', ['total' => number_format($total)]) }}</p>
            @if ($names !== [])
                <ul class="ga-names">
                    @foreach ($names as $name)<li>{{ $name }}</li>@endforeach
                    @if ($added > count($names))<li>{{ $d('and_more', ['count' => $added - count($names)]) }}</li>@endif
                </ul>
            @endif
            @if ($skipped > 0)<p class="ga-skipped">{{ $dc('skipped', $skipped) }}</p>@endif
        </section>

        @unless ($readOnly)
            @if ($cards > 0)
                <section class="ga-next" aria-labelledby="ga-next-title" data-ga-cards>
                    <small>{{ $d('next') }}</small>
                    <h2 id="ga-next-title">{{ $d('cards_title') }}</h2>
                    <p>{{ $dc('cards_text', $cards) }}</p>
                    <div class="ga-progress" data-ga-progress hidden><span data-ga-progress-text></span><progress max="{{ $cards }}" value="0" data-ga-bar></progress></div>
                    <p class="ga-error" data-ga-error role="alert" hidden></p>
                    <button type="button" class="cu-button" data-ga-create>{{ $dc('cards_button', $cards) }}</button>
                    <noscript><a class="cu-button" href="{{ route('customer.events.invitation.guests', $ev + ['invite' => 'not_generated']) }}">{{ $dc('cards_button', $cards) }}</a></noscript>
                </section>
            @endif
            <section class="ga-next" aria-labelledby="ga-share-title" data-ga-share @if ($cards > 0) hidden @endif>
                <small>{{ $d('next') }}</small>
                <h2 id="ga-share-title" tabindex="-1">{{ $d('share_title') }}</h2>
                <p><span data-ga-ready @if ($cards > 0) hidden @endif>{{ $d('cards_ready') }} </span>{{ $d('share_text') }}</p>
                <a class="cu-button" href="{{ $shareUrl }}">{{ $d('share_button') }}</a>
            </section>
        @endunless

        <h2 class="cu-label">{{ $d('more') }}</h2>
        <ul class="ga-more">
            <li><a href="{{ route('customer.events.guests.create', $ev) }}"><span class="ga-icon">{!! $icon('<path d="M12 5v14M5 12h14"/>') !!}</span><span><strong>{{ $d('add_more') }}</strong><small>{{ $d('add_more_text') }}</small></span>{!! $chevron !!}</a></li>
            <li><a href="{{ route('customer.events.invitation.guests', $ev) }}"><span class="ga-icon">{!! $icon('<circle cx="9" cy="8" r="3.2"/><path d="M2.8 20a6.2 6.2 0 0 1 12.4 0M15.5 5a3.2 3.2 0 0 1 0 6.2M21.2 20a6.2 6.2 0 0 0-3.9-5.7"/>') !!}</span><span><strong>{{ $d('guest_list') }}</strong><small>{{ $d('guest_list_text') }}</small></span>{!! $chevron !!}</a></li>
            <li><a href="{{ $shareUrl }}"><span class="ga-icon">{!! $icon('<path d="m3 11 18-7-7 18-2-8z"/><path d="m12 14 9-10"/>') !!}</span><span><strong>{{ $d('share') }}</strong><small>{{ $d('share_text_row') }}</small></span>{!! $chevron !!}</a></li>
            <li><a href="{{ route('customer.events.invitation', $ev) }}"><span class="ga-icon">{!! $icon('<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M10 16h4"/>') !!}</span><span><strong>{{ $d('card') }}</strong><small>{{ $d('card_text') }}</small></span>{!! $chevron !!}</a></li>
            <li><a href="{{ route('customer.events.dashboard', $ev) }}"><span class="ga-icon">{!! $icon('<path d="M4 11 12 4l8 7v8a1 1 0 0 1-1 1h-4.5v-6h-5v6H5a1 1 0 0 1-1-1z"/>') !!}</span><span><strong>{{ $d('home') }}</strong><small>{{ $d('home_text') }}</small></span>{!! $chevron !!}</a></li>
        </ul>
    </main>
</div>
<script type="application/json" id="ga-config">@json($config)</script>
</body>
</html>
