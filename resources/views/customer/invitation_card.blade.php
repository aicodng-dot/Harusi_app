{{-- Workflow 04 Invitation Card: one page with the design gallery and the on-card editor. --}}
@php
    $t = fn (string $key, array $replace = []) => __('invitation_card.'.$key, $replace, $language);
    $legacy = $boot['state']['legacy'];
    $count = count($boot['library']['templates']);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#faf7f0">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $t('page_title') }} · PangaEvents</title>
    @vite(['resources/css/customer.css', 'resources/css/card_editor.css', 'resources/js/card_editor.js'])
</head>
<body class="cx-body ce-body" data-view="{{ $boot['view'] === 'gallery' ? 'gallery' : 'editor' }}">

{{-- Gallery: the designs are the page; a tap opens the complete card in the editor. --}}
<div class="ce-gallery" data-ce-gallery>
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ $boot['urls']['dashboard'] }}" data-ce-gallery-back aria-label="{{ $t('editor.back') }}"><x-ui-icon name="back"/></a>
        <p class="cx-appbar-title">{{ $t('page_title') }}</p>
        <span class="cx-appbar-spacer"></span>
    </header>
    <main class="ce-gallery-main">
        <div class="ce-gallery-head">
            <div>
                <h1 class="cx-title">{{ $t('gallery.title') }}</h1>
                <p class="ce-intro">{{ $t('gallery.intro') }}</p>
            </div>
            @if ($boot['canEdit'])
                <button type="button" class="cx-button cx-button-secondary" data-ce-upload><x-ui-icon name="upload"/><span>{{ $t('gallery.upload') }}</span></button>
            @endif
        </div>
        @if ($legacy)
            <p class="cx-notice">{{ $t('gallery.legacy') }}</p>
        @endif
        @unless ($boot['canEdit'])
            <p class="cx-notice is-warning" role="status">{{ $t('editor.readonly') }}</p>
        @endunless
        <div class="cx-chips" role="group" aria-label="{{ $t('gallery.title') }}">
            @foreach (['all', ...$boot['library']['categories']] as $category)
                <button type="button" @class(['cx-chip', 'is-active' => $category === 'all']) data-ce-filter="{{ $category }}" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}">{{ $t('gallery.filters.'.$category) }}</button>
            @endforeach
        </div>
        <p class="cx-sr" role="status" data-ce-count>{{ $t('gallery.count', ['count' => $count]) }}</p>
        <ul class="ce-grid">
            @foreach ($boot['library']['templates'] as $template)
                <li class="ce-design" data-ce-design="{{ $template['id'] }}" data-category="{{ $template['category'] }}">
                    <button type="button" class="ce-design-open" data-ce-use="{{ $template['id'] }}" @disabled(! $boot['canEdit'])>
                        <img src="{{ $template['thumb'] }}" width="{{ $template['width'] }}" height="{{ $template['height'] }}" alt="" loading="{{ $loop->index < 4 ? 'eager' : 'lazy' }}" decoding="async" style="background:{{ $template['color'] }}">
                        <span class="ce-design-name">{{ $template['name'] }}@if ($template['preferred'])<span class="ce-tag">{{ $t('gallery.preferred') }}</span>@endif</span>
                    </button>
                    <button type="button" class="ce-design-view" data-ce-view="{{ $template['id'] }}" aria-label="{{ $t('gallery.view') }}: {{ $template['name'] }}"><x-ui-icon name="search"/></button>
                </li>
            @endforeach
        </ul>
    </main>
</div>

{{-- Editor: the card fills the screen; tools appear at the bottom only for what is selected. --}}
<div class="ce-editor" data-ce-editor>
    <header class="ce-top">
        <a class="cx-icon-button" href="{{ $boot['urls']['dashboard'] }}" data-ce-back aria-label="{{ $t('editor.back') }}"><x-ui-icon name="back"/></a>
        <button type="button" class="cx-icon-button" data-ce-undo disabled aria-label="{{ $t('editor.undo') }}"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 5 4 9l4 4M4 9h10a6 6 0 0 1 0 12h-3"/></svg></button>
        <button type="button" class="cx-icon-button" data-ce-redo disabled aria-label="{{ $t('editor.redo') }}"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 5 4 4-4 4M20 9H10a6 6 0 0 0 0 12h3"/></svg></button>
        <p class="ce-status" role="status" aria-live="polite" data-ce-status></p>
        <button type="button" class="cx-button ce-preview-button" data-ce-preview aria-pressed="false">{{ $t('editor.preview') }}</button>
        <button type="button" class="cx-button cx-button-primary" data-ce-save><span class="cx-spinner" aria-hidden="true"></span><span data-ce-save-label>{{ $t('editor.save') }}</span></button>
    </header>
    <main class="ce-stage" data-ce-stage>
        <h1 class="cx-sr">{{ $t('page_title') }}: {{ $event->event_name }}</h1>
        <div class="ce-card" data-ce-card>
            <canvas data-ce-canvas role="img" aria-label="{{ $t('editor.canvas_label') }}"></canvas>
            <div class="ce-guide is-x" data-ce-guide="x" hidden></div>
            <div class="ce-guide is-y" data-ce-guide="y" hidden></div>
            <div class="ce-box" data-ce-box hidden></div>
        </div>
        <nav class="ce-parts" aria-label="{{ $t('editor.parts') }}" data-ce-parts></nav>
    </main>
    <div class="ce-toast" role="status" data-ce-toast hidden></div>
    <div class="ce-dock">
        <section class="ce-sheet" data-ce-sheet hidden></section>
        <div class="ce-tools" role="toolbar" aria-label="{{ $t('editor.more') }}" data-ce-tools></div>
    </div>
</div>

<dialog class="ce-dialog" data-ce-dialog aria-labelledby="ce-dialog-title">
    <h2 id="ce-dialog-title" data-ce-dialog-title></h2>
    <p data-ce-dialog-body></p>
    <p class="ce-dialog-note" data-ce-dialog-note hidden></p>
    <div class="ce-dialog-actions" data-ce-dialog-actions></div>
</dialog>
<dialog class="ce-viewer" data-ce-viewer aria-label="{{ $t('gallery.view') }}">
    <button type="button" class="cx-icon-button ce-viewer-close" data-ce-viewer-close aria-label="{{ $t('gallery.close') }}"><x-ui-icon name="close"/></button>
    <div class="ce-viewer-scroll"><img alt="" data-ce-viewer-image></div>
    @if ($boot['canEdit'])
        <button type="button" class="cx-button cx-button-primary cx-button-wide" data-ce-viewer-use>{{ $t('gallery.use') }}</button>
    @endif
</dialog>
<input type="file" data-ce-photo-file accept="image/*" hidden>
<input type="file" data-ce-artwork-file accept="image/*,application/pdf,.pdf" hidden>
<script type="application/json" id="ce-boot">@json($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
</body>
</html>
