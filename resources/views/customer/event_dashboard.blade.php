@php
    use App\Services\Events\EventNextAction;
    use App\Support\EventPresenter;

    $c = fn (string $key, array $replace = []) => __('customer_events.'.$key, $replace, $language);
    $id = (int) $event->id;
    $closed = $event->status !== \App\Models\Event::STATUS_ACTIVE;
    $typeLabel = EventPresenter::typeLabel($event->event_type, $language);
    $date = EventPresenter::date($event->event_date, $language);
    $time = EventPresenter::time($event->event_time);
    $next = $summary['next'] ?? null;
    $stats = $summary['stats'] ?? null;
    $nextKey = $closed ? 'closed' : ($next['action'] ?? null);
    $count = match ($nextKey) {
        'continue_sending' => $next['counts']['remaining'],
        'share_new_guests' => $next['counts']['new_guests'],
        default => $next['counts']['guests'] ?? 0,
    };
    $nextIcon = match ($next['activity'] ?? null) {
        'invitation' => 'image',
        'share' => 'send',
        default => 'guests',
    };
    $designSaved = (bool) ($next['design_saved'] ?? false);
    $activities = [
        'invitation' => ['image', route(EventNextAction::activityRoute('invitation', $designSaved), ['event' => $id]), $c('dashboard.invitation.title'), $c('dashboard.invitation.body')],
        'guests' => ['guests', route('customer.events.guests', ['event' => $id]), $c('dashboard.guests_activity.title'), $c('dashboard.guests_activity.body')],
        'share' => ['send', route('customer.events.share', ['event' => $id]), $c('dashboard.share.title'), $c('dashboard.share.body')],
    ];
    $created = session('customer_event_created');
    $notice = session('customer_event_notice');
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $event->event_name)
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ route('customer.home') }}" aria-label="{{ $c('dashboard.back') }}"><x-ui-icon name="back"/></a>
        <p class="cx-appbar-title">{{ $c('dashboard.title') }}</p>
        <span class="cx-appbar-spacer"></span>
    </header>
@endsection
@section('main')
<div class="cx-page cx-dashboard" data-cx-dashboard data-next-action="{{ $nextKey }}">
    <a class="cx-back-link cx-desktop-only" href="{{ route('customer.home') }}"><x-ui-icon name="back"/><span>{{ $c('dashboard.back') }}</span></a>

    @if (is_string($created) && $created !== '')
        <p class="cx-notice" role="status" data-cx-created>{{ $c('list.created', ['name' => $created]) }}</p>
    @endif
    @if (is_string($notice) && $notice !== '')
        <p class="cx-notice" role="status">{{ $notice }}</p>
    @endif
    @if ($closed)
        <p class="cx-notice is-warning" role="status">{{ $c('dashboard.closed', ['status' => $c('dashboard.status.'.$event->status)]) }}</p>
    @endif

    <section class="cx-event-head" aria-labelledby="cx-event-name">
        @include('customer.partials.cover', ['type' => $event->event_type, 'class' => 'cx-head-cover'])
        <div class="cx-event-body">
            <h1 id="cx-event-name" class="cx-event-name">{{ $event->event_name }}</h1>
            @if ($typeLabel)<span class="cx-type">{{ $typeLabel }}</span>@endif
            <ul class="cx-meta">
                <li @class(['is-missing' => $date === null])><x-ui-icon name="calendar"/><span>{{ $date ? $date.($time ? ' · '.$time : '') : $c('list.date_missing') }}</span></li>
                <li @class(['is-missing' => blank($event->venue_name)])><x-ui-icon name="pin"/><span>{{ filled($event->venue_name) ? $event->venue_name : $c('list.venue_missing') }}</span></li>
            </ul>
        </div>
        <div class="cx-menu">
            <button class="cx-icon-button cx-menu-button" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="cx-event-menu" aria-label="{{ $c('dashboard.menu') }}" data-cx-menu><x-ui-icon name="more"/></button>
            <div id="cx-event-menu" class="cx-menu-list" role="menu" hidden>
                @if (! $closed && $canEdit)
                    <a role="menuitem" href="{{ route('customer.events.edit', ['event' => $id]) }}"><x-ui-icon name="edit"/>{{ $c('dashboard.edit') }}</a>
                @endif
                <a role="menuitem" href="{{ route('customer.events.rsvp', ['event' => $id]) }}"><x-ui-icon name="check"/>{{ $c('dashboard.rsvp') }}</a>
                <a role="menuitem" href="{{ route('customer.events.share.history', ['event' => $id]) }}"><x-ui-icon name="send"/>{{ $c('dashboard.history') }}</a>
                <a role="menuitem" href="{{ route('customer.events.setup', ['event' => $id]) }}"><x-ui-icon name="entries"/>{{ $c('dashboard.checklist') }}</a>
                @if ($canDelete)
                    <a role="menuitem" class="is-danger" href="{{ route('customer.events.edit', ['event' => $id]) }}#delete"><x-ui-icon name="trash"/>{{ $c('dashboard.delete') }}</a>
                @endif
            </div>
        </div>
    </section>

    @if ($stats === null)
        <p class="cx-notice is-error" role="alert">
            <span>{{ $c('dashboard.unavailable') }}</span>
            <a href="{{ route('customer.events.dashboard', ['event' => $id]) }}">{{ $c('list.retry') }}</a>
        </p>
    @else
        <dl class="cx-stats" aria-label="{{ $c('dashboard.stats_label') }}">
            <div class="cx-stat"><x-ui-icon name="guests"/><dd>{{ number_format($stats['guests']) }}</dd><dt>{{ $c('dashboard.guests') }}</dt></div>
            <div class="cx-stat"><x-ui-icon name="entries"/><dd>{{ number_format($stats['expected_entries']) }}</dd><dt><span class="cx-long">{{ $c('dashboard.entries') }}</span><span class="cx-short">{{ $c('dashboard.entries_short') }}</span></dt></div>
            <div class="cx-stat"><x-ui-icon name="send"/><dd>{{ number_format($stats['shared']) }}</dd><dt>{{ $c('dashboard.shared') }}</dt></div>
        </dl>

        @if ($nextKey)
            {{-- The one recommended action, decided by EventNextAction from saved data. --}}
            <section class="cx-next is-{{ $next['activity'] }}" aria-labelledby="cx-next-title" data-cx-next="{{ $nextKey }}">
                <span class="cx-next-icon"><x-ui-icon :name="$nextIcon"/></span>
                <div class="cx-next-text">
                    <h2 id="cx-next-title">{{ $c('next.'.$nextKey.'.title') }}</h2>
                    <p>{{ trans_choice('customer_events.next.'.$nextKey.'.body', max(1, $count), ['count' => number_format($count)], $language) }}</p>
                </div>
                <a class="cx-button cx-button-accent" href="{{ EventNextAction::url($id, $next) }}" data-cx-next-action>
                    <span>{{ $c('next.'.$nextKey.'.action') }}</span><x-ui-icon name="arrow"/>
                </a>
            </section>
        @endif
    @endif

    <nav class="cx-activities" aria-label="{{ $c('dashboard.activities') }}">
        @foreach ($activities as $key => [$icon, $url, $title, $body])
            <a class="cx-activity" href="{{ $url }}" data-cx-activity="{{ $key }}">
                <span class="cx-activity-icon"><x-ui-icon :name="$icon"/></span>
                <span class="cx-activity-text"><strong>{{ $title }}</strong><span>{{ $body }}</span></span>
                <x-ui-icon name="chevron" class="cx-activity-chevron"/>
            </a>
        @endforeach
    </nav>

    <p class="cx-dashboard-foot">
        @if (! $closed && $canEdit)
            <a class="cx-settings-link" href="{{ route('customer.events.edit', ['event' => $id]) }}"><x-ui-icon name="settings"/><span>{{ $c('dashboard.settings') }}</span></a>
        @endif
        <span class="cx-hint">{{ $c('dashboard.note') }}</span>
    </p>
</div>
@endsection
