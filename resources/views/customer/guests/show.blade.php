@php
    $g = fn (string $key, array $replace = []) => __('guest_book.'.$key, $replace, $language);
    $id = (int) $event->id;
    $back = route('customer.events.guests', ['event' => $id] + $listQuery);
    $error = $error ?? session('guest_error');
    $admission = $guest['admission'];
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $guest['name'])
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ $back }}" aria-label="{{ $g('back_to_guests') }}"><x-ui-icon name="back"/></a>
        <p class="cx-appbar-title">{{ $g('details.title') }}</p>
        @if ($canEdit)
            <a class="cx-icon-button" href="{{ route('customer.events.guests.edit', ['event' => $id, 'guest' => $guest['id']] + $listQuery) }}" aria-label="{{ $g('edit') }}"><x-ui-icon name="edit"/></a>
        @else
            <span class="cx-appbar-spacer"></span>
        @endif
    </header>
@endsection
@section('main')
<div class="cx-page cx-form-page gb-details" data-guest-id="{{ $guest['id'] }}">
    <nav class="gb-crumbs cx-desktop-only" aria-label="{{ $g('back_to_guests') }}">
        <a href="{{ $back }}"><x-ui-icon name="back"/><span>{{ $event->event_name }}</span></a>
        <span aria-hidden="true">/</span>
        <a href="{{ $back }}">{{ $g('title') }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $guest['name'] }}</span>
    </nav>

    @if (is_string($error) && $error !== '')
        <p class="cx-notice is-error" role="alert">{{ $error }}</p>
    @endif

    <section class="gb-profile">
        <span class="gb-avatar gb-avatar-large" aria-hidden="true">{{ $guest['initials'] }}</span>
        <div class="gb-profile-text">
            <h1 class="gb-profile-name">{{ $guest['name'] }}</h1>
            <p class="gb-profile-meta">
                <span class="gb-pass is-{{ $guest['pass_type'] }}">{{ $guest['pass_label'] }}</span>
                <span>{{ $guest['entries_label'] }}</span>
                @if ($guest['cancelled'])<em class="gb-cancelled">{{ $g('cancelled') }}</em>@endif
            </p>
        </div>
        @if ($canEdit)
            <a class="cx-button cx-button-secondary cx-desktop-only" href="{{ route('customer.events.guests.edit', ['event' => $id, 'guest' => $guest['id']] + $listQuery) }}"><x-ui-icon name="edit"/><span>{{ $g('edit') }}</span></a>
        @endif
    </section>

    <dl class="gb-facts">
        <div><dt><x-ui-icon name="phone"/>{{ $g('details.phone') }}</dt><dd @class(['is-missing' => $guest['phone'] === null])>{{ $guest['phone_display'] ?? $g('not_provided') }}</dd></div>
        <div><dt><x-ui-icon name="entries"/>{{ $g('details.entries') }}</dt><dd>{{ $guest['allowed_entries'] }}</dd></div>
        <div><dt><x-ui-icon name="qr"/>{{ $g('details.code') }}</dt><dd class="gb-code">{{ $guest['manual_code'] }}</dd></div>
        <div><dt><x-ui-icon name="check"/>{{ $g('details.qr') }}</dt><dd>{{ $guest['qr_active'] ? $g('details.qr_active') : $g('details.qr_inactive') }}</dd></div>
        @if ($guest['added_label'])
            <div><dt><x-ui-icon name="calendar"/>{{ $g('details.added') }}</dt><dd>{{ $guest['added_label'] }}</dd></div>
        @endif
    </dl>

    <section class="gb-panel" aria-labelledby="gb-admission">
        <h2 id="gb-admission">{{ $g('details.admission') }}</h2>
        <dl class="gb-mini-stats">
            <div><dd data-gb-used>{{ $admission['used'] }}</dd><dt>{{ $g('details.used') }}</dt></div>
            <div><dd data-gb-remaining>{{ $admission['remaining'] }}</dd><dt>{{ $g('details.remaining') }}</dt></div>
        </dl>
        @if ($admission['history'] === [])
            <p class="cx-hint">{{ $g('details.no_history') }}</p>
        @else
            <h3 class="gb-subhead">{{ $g('details.history') }}</h3>
            <ul class="gb-history">
                @foreach ($admission['history'] as $item)
                    <li><span>{{ $item['at_label'] }}@if ($item['gate']) · {{ $item['gate'] }}@endif</span><strong>{{ trans_choice('guest_book.details.history_entries', $item['entries'], ['count' => $item['entries']], $language) }}</strong></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="gb-panel" aria-labelledby="gb-rsvp">
        <h2 id="gb-rsvp">{{ $g('details.rsvp') }}</h2>
        @if (! $guest['rsvp_enabled'])
            <p class="cx-hint">{{ $g('details.rsvp_off') }}</p>
        @elseif ($guest['rsvp'] === null)
            <p class="cx-hint">{{ $g('details.rsvp_none') }}</p>
        @else
            <p class="gb-rsvp is-{{ $guest['rsvp']['response'] }}">{{ $guest['rsvp']['label'] }}</p>
            <dl class="gb-facts gb-facts-plain">
                @if ($guest['rsvp']['attending_count'] !== null)
                    <div><dt>{{ $g('details.rsvp_people') }}</dt><dd>{{ $guest['rsvp']['attending_count'] }}</dd></div>
                @endif
                @if ($guest['rsvp']['responded_at'])
                    <div><dt>{{ $g('details.rsvp_when') }}</dt><dd>{{ $guest['rsvp']['responded_at'] }}</dd></div>
                @endif
                @if ($guest['rsvp']['note'])
                    <div><dt>{{ $g('details.rsvp_note') }}</dt><dd>{{ $guest['rsvp']['note'] }}</dd></div>
                @endif
            </dl>
        @endif
    </section>

    @if ($canEdit)
        <section id="remove" class="cx-danger" aria-labelledby="gb-remove-title">
            <h2 id="gb-remove-title">{{ $g('remove_dialog.title') }}</h2>
            @if ($guest['removable'])
                <p>{{ $g('remove_dialog.body', ['name' => $guest['name']]) }}</p>
                <form method="POST" action="{{ route('customer.events.guests.destroy', ['event' => $id, 'guest' => $guest['id']]) }}" data-cx-confirm="{{ $g('remove_dialog.body', ['name' => $guest['name']]) }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="confirm" value="1">
                    @foreach ($listQuery as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="cx-button cx-button-danger"><x-ui-icon name="trash"/><span>{{ $g('remove_dialog.confirm') }}</span></button>
                </form>
            @else
                <p>{{ $g('remove_dialog.admitted') }}</p>
            @endif
        </section>
    @endif
</div>
@endsection
