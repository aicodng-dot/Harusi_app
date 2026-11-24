@php
    use App\Services\Sharing\ShareMessage;
    use Illuminate\Support\Carbon;

    $t = fn (string $key, array $replace = []) => __('customer_share.'.$key, $replace, $language);
    $ev = ['event' => $event->id];
    $canShare = ! $readOnly && $link['url'] !== null;
    $templateKey = 'default_whatsapp';
    $message = ShareMessage::render($templates[$templateKey]['body'], $values);
    $cardUrl = route('customer.events.invitation.card', $ev + ['guest' => $guest->id, 'format' => 'png']);
    $config = [
        'guest' => (int) $guest->id,
        'name' => (string) $guest->name,
        'phone' => $phone,
        'url' => $link['url'],
        'card' => $cardUrl,
        'templates' => $templates,
        'values' => $values,
        'placeholders' => ShareMessage::PLACEHOLDERS,
        'max' => ShareMessage::MAX_LENGTH,
        'csrf' => csrf_token(),
        'routes' => ['record' => route('customer.events.share.record', $ev)],
        'state' => $overall['status'] ?? null,
        'i18n' => [
            'did_send' => $t('session.did_send', ['name' => '__NAME__']),
            'copied' => $t('js.copied'),
            'copy_failed' => $t('js.copy_failed'),
            'share_unsupported' => $t('js.share_unsupported'),
            'image_unsupported' => $t('js.image_unsupported'),
            'save_failed' => $t('js.save_failed'),
            'thanks' => $t('session.thanks'),
            'chars' => $t('js.chars', ['count' => '__COUNT__']),
            'sms_parts' => $t('js.sms_parts', ['count' => '__COUNT__']),
            'sms_long' => $t('js.sms_long'),
            'state' => __('customer_share.statuses', [], $language),
            'problems' => __('customer_share.problems', [], $language),
        ],
    ];
    $stateTone = ['confirmed' => 'ok', 'initiated' => 'warn', 'skipped' => 'muted'];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#fbfbf8">
    <title>{{ $t('guest.title') }} · {{ $guest->name }}</title>
    @vite(['resources/css/reference_ui/invitation_studio.css', 'resources/css/reference_ui/customer_shell.css', 'resources/js/reference_ui/customer_shell.js', 'resources/js/reference_ui/customer_share.js'])
</head>
<body>
@include('reference_ui.partials.customer_shell')
<div class="is-page sh-page">
    <main class="is-main" id="cs-content" aria-labelledby="sh-heading" @if ($canShare) data-sh-guest @endif>
        <div class="sh-who sh-who-page">
            <span class="rc-avatar t{{ $guest->id % 4 }}" aria-hidden="true">{{ str_replace(' & ', '', \App\Services\Invitations\InvitationDesign::initials((string) $guest->name)) }}</span>
            <div>
                <h1 id="sh-heading" class="sh-name">{{ $guest->name }}</h1>
                <p class="sh-meta">
                    {{ __('invitation_studio.guests.passes.'.$guest->pass_type, ['count' => (int) $guest->allowed_entries], $language) }}
                    · {{ $phone !== '' ? '+'.$phone : __('customer_guest_list.no_phone', [], $language) }}
                </p>
            </div>
            <span class="is-pill {{ $stateTone[$overall['status'] ?? ''] ?? 'muted' }}" data-sh-state>{{ $t('statuses.'.($overall['status'] ?? 'not_shared')) }}</span>
        </div>

        @if ($phoneInvalid)
            <p class="sh-note is-warn">{{ $t('guest.invalid_phone') }} <a href="{{ route('customer.events.guests.edit', $ev + ['guest' => $guest->id]) }}">{{ $t('guest.edit_guest') }}</a></p>
        @endif

        @if ($link['reason'] !== 'ok')
            <section class="sh-empty">
                <p>{{ $t('guest.no_link.'.$link['reason']) }}</p>
                <a class="cu-button cu-button-primary" href="{{ route('customer.events.invitation.guest', $ev + ['guest' => $guest->id]) }}">{{ $t('guest.open_card') }}</a>
            </section>
        @else
            @if ($canShare)
                <div class="sx-ask" data-sh-confirm hidden role="group" aria-labelledby="sh-confirm-q">
                    <p id="sh-confirm-q" class="sx-ask-q" data-sh-confirm-q></p>
                    <button type="button" class="cu-button cu-button-primary sx-main" data-sh-sent>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                        {{ $t('session.sent') }}
                    </button>
                    <button type="button" class="sx-text" data-sh-notyet>{{ $t('session.not_sent') }}</button>
                </div>
                <div class="sh-send sx-pair sx-pair-guest">
                    <a class="cu-button cu-button-primary sx-main sh-wa" href="{{ ShareMessage::whatsappUrl($phone, $message) }}" data-sh-action="whatsapp">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2.2a9.7 9.7 0 0 0-8.3 14.8L2.3 21.8l4.9-1.3A9.7 9.7 0 1 0 12 2.2m0 17.7a8 8 0 0 1-4.1-1.1l-.3-.2-2.9.8.8-2.8-.2-.3A8 8 0 1 1 12 19.9m4.4-6c-.2-.1-1.4-.7-1.7-.8s-.4-.1-.5.1l-.8 1c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.7.3 2.8 2.8 0 0 0-.9 2.1 4.9 4.9 0 0 0 1 2.6 11.2 11.2 0 0 0 4.3 3.8c1.6.7 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .2-1.2c-.1-.1-.2-.2-.5-.3"/></svg>
                        {{ $t('channels.whatsapp') }}
                    </a>
                    <a class="cu-button cu-button-ghost sx-main" href="{{ ShareMessage::smsUrl($phone, ShareMessage::render($templates['default_sms']['body'], $values)) }}" data-sh-action="sms">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>
                        {{ $t('channels.sms') }}
                    </a>
                </div>
                <p class="sx-hint">{{ $t('session.hint_guest') }}</p>
            @endif
            <details class="cu-details sh-more-options" @unless ($canShare) open @endunless>
                <summary>{{ $t('session.options') }}</summary>
                <div class="sh-layout">
                    <figure class="sh-card">
                        <img src="{{ $cardUrl }}" alt="{{ $t('public.card_alt', ['name' => $guest->name]) }}" decoding="async" loading="lazy">
                        @if ($link['url'])<figcaption><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $t('session.preview_link') }}</a></figcaption>@endif
                    </figure>
                    @if ($canShare)
                        <div class="sh-message">
                            @include('reference_ui.partials.share_message_editor', ['templateKey' => $templateKey, 'message' => $message, 'name' => 'message', 'previewName' => $guest->name, 'hidePreview' => true, 'hideInsert' => true, 'rendered' => true, 'label' => $t('guest.message')])
                        </div>
                        <div class="sh-tools">
                            <button type="button" class="ed-tool" data-sh-action="share">{{ $t('session.send_share') }}</button>
                            <button type="button" class="ed-tool" data-sh-share-image>{{ $t('session.share_card') }}</button>
                            <button type="button" class="ed-tool" data-sh-copy="message">{{ $t('session.copy_message') }}</button>
                            <button type="button" class="ed-tool" data-sh-copy="link">{{ $t('session.copy_link') }}</button>
                            <a class="ed-tool" href="{{ $cardUrl }}?download=1" download>{{ $t('session.download') }}</a>
                        </div>
                    @else
                        <div class="sh-tools"><a class="ed-tool" href="{{ $cardUrl }}?download=1" download>{{ $t('session.download') }}</a></div>
                    @endif
                </div>
            </details>
            <p class="sh-toast" data-sh-toast role="status" aria-live="polite" hidden></p>
        @endif

        <section class="cu-panel" aria-labelledby="sh-hist">
            <h2 id="sh-hist" class="cu-panel-title">{{ $t('guest.history') }}</h2>
            @if ($history->isEmpty())
                <p class="cu-help">{{ $t('guest.history_empty') }}</p>
            @else
                <ul class="sh-list">
                    @foreach ($history as $item)
                        <li>
                            <span><strong>{{ $t('channels.'.$item->channel) }}</strong>
                                <small>{{ Carbon::parse($item->updated_at)->locale($language)->isoFormat('D MMM YYYY, HH:mm') }}@if ($item->attempts > 0) · {{ $t('guest.attempts', ['count' => $item->attempts]) }}@endif</small></span>
                            <span class="is-pill {{ $stateTone[$item->status] ?? 'muted' }}">{{ $t('statuses.'.$item->status) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="sx-foot">{{ $t('hub.foot') }}</p>
        </section>
    </main>
</div>
<script type="application/json" id="sh-config">@json($config)</script>
</body>
</html>
