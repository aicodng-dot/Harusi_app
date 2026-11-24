@php
    $t = fn (string $key, array $replace = []) => __('customer_share.'.$key, $replace, $language);
    $ev = ['event' => $event->id];
    $run = $sessions[0] ?? null;
    $wa = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2.2a9.7 9.7 0 0 0-8.3 14.8L2.3 21.8l4.9-1.3A9.7 9.7 0 1 0 12 2.2m0 17.7a8 8 0 0 1-4.1-1.1l-.3-.2-2.9.8.8-2.8-.2-.3A8 8 0 1 1 12 19.9m4.4-6c-.2-.1-1.4-.7-1.7-.8s-.4-.1-.5.1l-.8 1c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.7.3 2.8 2.8 0 0 0-.9 2.1 4.9 4.9 0 0 0 1 2.6 11.2 11.2 0 0 0 4.3 3.8c1.6.7 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .2-1.2c-.1-.1-.2-.2-.5-.3"/></svg>';
    $sms = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>';
    $chev = '<svg class="ga-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#fbfbf8">
    <title>{{ $t('title') }} · {{ $event->event_name }}</title>
    @vite(['resources/css/reference_ui/invitation_studio.css', 'resources/css/reference_ui/customer_shell.css', 'resources/js/reference_ui/customer_shell.js'])
</head>
<body>
@include('reference_ui.partials.customer_shell')
<div class="is-page sh-page">
    <main class="is-main ga-wrap" id="cs-content" aria-labelledby="sh-heading">
        <h1 id="sh-heading" class="is-heading">{{ $t('title') }}</h1>

        @if ($errors->any())<p class="sh-note is-bad" role="alert">{{ $errors->first() }}</p>@endif
        @if ($readOnly)<p class="sh-note is-warn" role="status">{{ $t('hub.read_only') }}</p>@endif

        @if ($stats['guests'] === 0)
            <section class="sh-empty">
                <h2>{{ $t('hub.no_guests_title') }}</h2>
                <a class="cu-button cu-button-primary" href="{{ route('customer.events.guests.create', $ev) }}">{{ $t('hub.no_guests_action') }}</a>
            </section>
        @elseif ($stats['cards'] === 0)
            <section class="sh-empty">
                <h2>{{ $t('hub.no_cards_title') }}</h2>
                <a class="cu-button cu-button-primary" href="{{ route('customer.events.invitation.guests', $ev + ['invite' => 'not_generated']) }}">{{ $t('hub.no_cards_action') }}</a>
            </section>
        @elseif (! $readOnly)
            <section class="sx-hero" aria-labelledby="sx-hero-title">
                @if ($run)
                    {{-- An unfinished run: continue is the obvious action. --}}
                    <p class="sx-big" id="sx-hero-title">{{ $run->confirmed + $run->skipped }}<span> / {{ $run->total }}</span></p>
                    <p class="sx-cap">{{ $t('hub.in_progress', ['channel' => $t('channels.'.$run->channel)]) }}</p>
                    <a class="cu-button cu-button-primary sx-main" href="{{ route('customer.events.share.sessions.show', $ev + ['session' => $run->id]) }}">{{ $t('hub.continue') }}</a>
                @elseif ($ready > 0)
                    <p class="sx-big" id="sx-hero-title">{{ number_format($ready) }}</p>
                    <p class="sx-cap">{{ trans_choice('customer_share.hub.to_send', $ready, [], $language) }}</p>
                    <div class="sx-pair">
                        @foreach (['whatsapp', 'sms'] as $channel)
                            <form method="POST" action="{{ route('customer.events.share.sessions.store', $ev) }}">
                                @csrf
                                <input type="hidden" name="audience" value="not_shared">
                                <input type="hidden" name="with_phone" value="1">
                                <input type="hidden" name="skip_done" value="1">
                                <input type="hidden" name="channel" value="{{ $channel }}">
                                <input type="hidden" name="template" value="default_{{ $channel }}">
                                <input type="hidden" name="message" value="{{ __('customer_share.defaults.'.$channel.'.body', [], $language) }}">
                                <button type="submit" @class(['cu-button', 'sx-main', 'cu-button-primary sh-wa' => $channel === 'whatsapp', 'cu-button-ghost' => $channel === 'sms'])>
                                    {!! $channel === 'whatsapp' ? $wa : $sms !!}{{ $t('channels.'.$channel) }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                @else
                    <span class="ga-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                    <p class="sx-cap" id="sx-hero-title">{{ $t('hub.all_sent') }}</p>
                @endif
            </section>
            <p class="sx-line">
                <span><strong>{{ number_format($stats['confirmed']) }}</strong> {{ $t('hub.sent') }}</span>
                <span><strong>{{ number_format($stats['awaiting']) }}</strong> {{ $t('hub.left') }}</span>
            </p>
        @endif

        <ul class="ga-more">
            @unless ($readOnly)
                <li><a href="{{ route('customer.events.share.create', $ev) }}"><span class="ga-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg></span><span><strong>{{ $t('hub.choose') }}</strong></span>{!! $chev !!}</a></li>
            @endunless
            <li><a href="{{ route('customer.events.share.history', $ev) }}"><span class="ga-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.4-5.7L4 8.5"/><path d="M4 4v4.5h4.5M12 8v4l3 2"/></svg></span><span><strong>{{ $t('hub.history') }}</strong></span>{!! $chev !!}</a></li>
            <li><a href="{{ route('customer.events.share.templates', $ev) }}"><span class="ga-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5h14v10H9l-4 4z"/><path d="M9 9h6M9 12h4"/></svg></span><span><strong>{{ $t('hub.templates') }}</strong></span>{!! $chev !!}</a></li>
        </ul>
        <p class="sx-foot">{{ $t('hub.foot') }}</p>
    </main>
</div>
</body>
</html>
