@php
    $t = fn (string $key, array $replace = []) => __('invitation_studio.upload.'.$key, $replace, $language);
    $ev = ['event' => $event->id];
    $config = [
        'csrf' => csrf_token(),
        'version' => $design['version'],
        'current' => $current,
        'mode' => $mode,
        'routes' => [
            'photo' => route('customer.events.invitation.photo.store', $ev),
            'preview' => route('customer.events.invitation.preview', $ev),
            'save' => route('customer.events.invitation.save', $ev),
            'next' => route('customer.events.invitation.continue', $ev),
        ],
        'messages' => [
            'reading' => $t('reading'),
            'uploading' => $t('uploading'),
            'previewing' => $t('previewing'),
            'unsupported' => $t('unsupported'),
            'failed' => $t('failed'),
            'saving' => $t('saving'),
            'conflict' => __('invitation_studio.conflict', [], $language),
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#fbfbf8">
    <title>{{ $t('title') }} · {{ $event->event_name }}</title>
    @vite(['resources/css/reference_ui/invitation_studio.css', 'resources/css/reference_ui/customer_shell.css', 'resources/js/reference_ui/customer_shell.js', 'resources/js/reference_ui/card_upload.js'])
</head>
<body>
@include('reference_ui.partials.customer_shell')
<div class="is-page">
    <main class="is-main cu-up" id="cs-content" aria-labelledby="up-heading" data-up>
        <h1 id="up-heading" class="is-heading">{{ $t('title') }}</h1>
        <p class="is-intro">{{ $t('intro') }}</p>

        <label class="up-drop" data-up-drop>
            <input type="file" class="sr-only" accept="image/*,application/pdf,.pdf,.png,.jpg,.jpeg,.webp,.gif,.bmp,.svg,.avif,.heic,.heif" data-up-file>
            <span class="up-drop-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg></span>
            <strong>{{ $current ? $t('choose_other') : $t('choose') }}</strong>
            <small>{{ $t('formats') }}</small>
        </label>

        <p class="up-status" data-up-status role="status" aria-live="polite" hidden></p>

        <section class="up-result" data-up-result @unless ($current) hidden @endunless aria-labelledby="up-result-title">
            <h2 id="up-result-title" class="up-title">{{ $t('preview_title') }}</h2>
            <div class="up-modes" role="radiogroup" aria-label="{{ $t('mode_label') }}">
                @foreach (['below', 'over'] as $option)
                    <label class="up-mode">
                        <input type="radio" name="up-mode" value="{{ $option }}" @checked($mode === $option) data-up-mode>
                        <span><strong>{{ $t('modes.'.$option) }}</strong><small>{{ $t('modes_help.'.$option) }}</small></span>
                    </label>
                @endforeach
            </div>
            <figure class="up-card">
                <img alt="{{ $t('preview_alt') }}" data-up-preview width="900" height="1200">
                <figcaption>{{ $t('sample_note') }}</figcaption>
            </figure>
            <button type="button" class="cu-button cu-button-primary up-use" data-up-use>{{ $t('use') }}</button>
            @if ($current)
                <button type="button" class="up-remove" data-up-remove>{{ $t('remove') }}</button>
            @endif
        </section>

        <p class="up-foot"><a href="{{ route('customer.events.template', $ev) }}">{{ $t('back_to_designs') }}</a></p>
    </main>
</div>
<script type="application/json" id="up-config">@json($config)</script>
</body>
</html>
