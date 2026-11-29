@php
    $t = fn (string $key, array $replace = []) => __('customer_share.'.$key, $replace, $language);
    $ev = ['event' => $event->id];
    $config = [
        'session' => (int) $run->id,
        'channel' => $run->channel,
        'message' => $run->message,
        'sms_template' => __('customer_share.defaults.sms.body', [], $language),
        'position' => $position,
        'recipients' => $recipients,
        'values' => $values,
        'placeholders' => \App\Services\Sharing\ShareMessage::PLACEHOLDERS,
        'max' => \App\Services\Sharing\ShareMessage::MAX_LENGTH,
        'csrf' => csrf_token(),
        'auto_next' => true,
        'routes' => [
            'progress' => route('customer.events.share.sessions.progress', $ev + ['session' => $run->id]),
            'prepare' => route('customer.events.share.sessions.prepare', $ev + ['session' => $run->id]),
            'hub' => route('customer.events.share', $ev),
        ],
        'i18n' => [
            'of' => $t('session.of', ['n' => '__N__', 'total' => '__TOTAL__']),
            'did_send' => $t('session.did_send', ['name' => '__NAME__']),
            'already' => $t('session.already', ['channel' => '__CHANNEL__', 'date' => '__DATE__']),
            'state' => __('customer_share.session.state', [], $language),
            'channels' => __('customer_share.channels', [], $language),
            'no_phone' => $t('session.no_phone'),
            'no_phone_sms' => $t('session.no_phone_sms'),
            'copied' => $t('js.copied'),
            'copy_failed' => $t('js.copy_failed'),
            'share_unsupported' => $t('js.share_unsupported'),
            'image_unsupported' => $t('js.image_unsupported'),
            'save_failed' => $t('js.save_failed'),
            'saved_all' => $t('session.saved_all'),
            'preparing' => $t('session.preparing'),
            'auto_sent' => $t('session.auto_sent', ['name' => '__NAME__']),
            'send_again' => $t('session.send_again_'.$run->channel),
            'send' => $t('session.send_'.$run->channel),
            'done_sent' => [trans_choice('customer_share.session.done_sent', 0, [], $language), trans_choice('customer_share.session.done_sent', 1, [], $language), trans_choice('customer_share.session.done_sent', 2, ['count' => '__COUNT__'], $language)],
            'chars' => $t('js.chars', ['count' => '__COUNT__']),
            'sms_parts' => $t('js.sms_parts', ['count' => '__COUNT__']),
            'sms_long' => $t('js.sms_long'),
            'problems' => __('customer_share.problems', [], $language),
            'locale' => $language === 'sw' ? 'sw-TZ' : 'en-GB',
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#fbfbf8">
    <title>{{ $t('session.title') }} · {{ $event->event_name }}</title>
    @vite(['resources/css/reference_ui/invitation_studio.css', 'resources/css/reference_ui/customer_shell.css', 'resources/js/reference_ui/customer_shell.js', 'resources/js/reference_ui/customer_share.js'])
</head>
<body>
@include('reference_ui.partials.customer_shell')
<div class="is-page sh-page sx-page">
    <main class="is-main" id="cs-content" aria-labelledby="sh-heading" data-sh-session>
        {{-- Top: close (saves progress), progress, back. --}}
        <div class="sx-top">
            <button type="button" class="sx-icon" data-sh-pause aria-label="{{ $t('session.close') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
            <div class="sx-progress"><progress max="1" value="0" data-sh-bar></progress></div>
            <span class="sx-count" data-sh-of aria-live="polite"></span>
        </div>
        <h1 id="sh-heading" class="sr-only">{{ $t('session.title_'.$run->channel) }}</h1>

        <noscript><p class="sh-note is-warn">{{ $t('wizard.no_js') }}</p></noscript>

        <section class="sx-guest" data-sh-recipient aria-labelledby="sh-name" hidden>
            <span class="rc-avatar sx-avatar" data-sh-initials aria-hidden="true"></span>
            <h2 id="sh-name" class="sx-name" data-sh-name></h2>
            <p class="sx-phone" data-sh-phone></p>
            <span class="sh-state" data-sh-state hidden></span>
            <p class="sx-note is-warn" data-sh-already hidden></p>
            <p class="sx-note is-bad" data-sh-unavailable hidden>{{ $t('session.unavailable') }}</p>
            <p class="sx-note" data-sh-nophone hidden></p>

            {{-- Back from the app: one tap to confirm and move on. --}}
            <div class="sx-ask" data-sh-confirm hidden role="group" aria-labelledby="sh-confirm-q">
                <p id="sh-confirm-q" class="sx-ask-q" data-sh-confirm-q></p>
                <button type="button" class="cu-button cu-button-primary sx-main" data-sh-sent>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    {{ $t('session.sent') }}
                </button>
                <button type="button" class="sx-text" data-sh-notyet>{{ $t('session.not_sent') }}</button>
            </div>

            {{-- The one action: opens WhatsApp / Messages (same tab) with everything filled in. --}}
            <div class="sh-send sx-send" data-sh-send>
                <a class="cu-button cu-button-primary sx-main sh-wa" href="#" data-sh-action="whatsapp" @if ($run->channel !== 'whatsapp') hidden @endif>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2.2a9.7 9.7 0 0 0-8.3 14.8L2.3 21.8l4.9-1.3A9.7 9.7 0 1 0 12 2.2m0 17.7a8 8 0 0 1-4.1-1.1l-.3-.2-2.9.8.8-2.8-.2-.3A8 8 0 1 1 12 19.9m4.4-6c-.2-.1-1.4-.7-1.7-.8s-.4-.1-.5.1l-.8 1c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.7.3 2.8 2.8 0 0 0-.9 2.1 4.9 4.9 0 0 0 1 2.6 11.2 11.2 0 0 0 4.3 3.8c1.6.7 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .2-1.2c-.1-.1-.2-.2-.5-.3"/></svg>
                    <span data-sh-send-label>{{ $t('session.send_whatsapp') }}</span>
                </a>
                <a class="cu-button cu-button-primary sx-main" href="#" data-sh-action="sms" @if ($run->channel !== 'sms') hidden @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>
                    <span data-sh-send-label>{{ $t('session.send_sms') }}</span>
                </a>
                <button type="button" class="cu-button cu-button-primary sx-main" data-sh-action="share" @if ($run->channel !== 'share') hidden @endif>
                    <span data-sh-send-label>{{ $t('session.send_share') }}</span>
                </button>
                <p class="sx-hint">{{ $t('session.hint_'.$run->channel) }}</p>
            </div>
            <button type="button" class="sx-text" data-sh-undo hidden>{{ $t('session.undo') }}</button>
        </section>

        {{-- Done --}}
        <section class="sx-done" data-sh-done hidden aria-labelledby="sh-done-title">
            <span class="ga-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
            <h2 id="sh-done-title" class="sx-name" data-sh-done-text></h2>
            <p class="sx-note is-warn" data-sh-none hidden>{{ $t('session.done_none') }}</p>
            <div data-sh-left hidden>
                <p class="sx-left-title">{{ $t('session.remaining_title') }}</p>
                <ul class="sh-list" data-sh-left-list></ul>
            </div>
            <button type="button" class="cu-button cu-button-primary sx-main" data-sh-finish>{{ $t('session.finish') }}</button>
            <button type="button" class="sx-text" data-sh-review>{{ $t('session.review') }}</button>
        </section>

        {{-- Bottom: skip / back, and everything optional behind "Options". --}}
        <nav class="sx-bottom" aria-label="{{ $t('session.title') }}" data-sh-nav>
            <button type="button" class="sx-text" data-sh-prev>‹ {{ $t('session.back') }}</button>
            <button type="button" class="sx-text sx-skip" data-sh-skip data-skip="{{ $t('session.skip') }} ›" data-next="{{ $t('session.next_plain') }} ›">{{ $t('session.skip') }} ›</button>
        </nav>

        <details class="sx-options">
            <summary>{{ $t('session.options') }}</summary>
            <div class="sx-options-body">
                <div class="sh-layout">
                    <figure class="sh-card">
                        <img alt="" data-sh-card decoding="async" loading="lazy">
                        <figcaption><a href="#" target="_blank" rel="noopener noreferrer" data-sh-open-link>{{ $t('session.preview_link') }}</a></figcaption>
                    </figure>
                    <label class="cu-field sh-message">
                        <span>{{ $t('session.edit') }} <span class="cu-counter" data-sh-counter></span></span>
                        <textarea rows="7" data-sh-text></textarea>
                    </label>
                    <div class="sh-tools">
                        <button type="button" class="ed-tool" data-sh-copy="message">{{ $t('session.copy_message') }}</button>
                        <button type="button" class="ed-tool" data-sh-copy="link">{{ $t('session.copy_link') }}</button>
                        <button type="button" class="ed-tool" data-sh-share-image>{{ $t('session.share_card') }}</button>
                        <a class="ed-tool" href="#" download data-sh-download>{{ $t('session.download') }}</a>
                        @foreach (['whatsapp' => 'send_whatsapp', 'sms' => 'send_sms', 'share' => 'send_share'] as $other => $label)
                            @continue($other === $run->channel)
                            @if ($other === 'share')
                                <button type="button" class="ed-tool" data-sh-action="share" data-secondary>{{ $t('session.'.$label) }}</button>
                            @else
                                <a class="ed-tool" href="#" data-sh-action="{{ $other }}" data-secondary>{{ $t('session.'.$label) }}</a>
                            @endif
                        @endforeach
                    </div>
                </div>
                <details class="cu-details sh-edit-all">
                    <summary>{{ $t('session.edit_all') }}</summary>
                    <div class="cu-details-body">
                        @include('reference_ui.partials.share_message_editor', ['templates' => [], 'templateKey' => '', 'message' => $run->message, 'name' => 'message', 'editorId' => 'sh-all', 'hidePreview' => true])
                        <button type="button" class="cu-button cu-button-ghost" data-sh-save-all>{{ $t('session.save_all') }}</button>
                    </div>
                </details>
                <label class="sx-auto">
                    <input type="checkbox" data-sh-autonext checked>
                    <span>{{ $t('session.auto_next') }}</span>
                </label>
                <details class="cu-details">
                    <summary>{{ $t('session.list') }} ({{ count($recipients) }})</summary>
                    <ul class="sh-list" data-sh-list></ul>
                </details>
            </div>
        </details>
        <div class="sx-undobar" data-sh-undobar role="status" aria-live="polite" hidden>
            <span data-sh-undobar-text></span>
            <button type="button">{{ $t('session.undo_short') }}</button>
        </div>
        <p class="sh-toast" data-sh-toast role="status" aria-live="polite" hidden></p>
    </main>
</div>
<script type="application/json" id="sh-config">@json($config)</script>
</body>
</html>
