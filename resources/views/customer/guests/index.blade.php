@php
    use App\Services\Events\GuestBook;

    $g = fn (string $key, array $replace = []) => __('guest_book.'.$key, $replace, $language);
    $id = (int) $event->id;
    $searching = $search !== '';
    $filtering = $filter !== 'all';
    $hasGuests = $totals['guests'] > 0 || $guests->total() > 0;
    $listUrl = fn (array $query = []) => route('customer.events.guests', ['event' => $id] + array_filter($query, fn ($v) => $v !== null && $v !== ''));
    $keep = array_filter(['q' => $search ?: null, 'pass' => $filtering ? $filter : null, 'page' => $guests->currentPage() > 1 ? $guests->currentPage() : null]);
    $notice = session('guest_notice');
    $highlight = (int) session('guest_added', 0);
    $nextIcon = match ($next['activity'] ?? null) { 'invitation' => 'image', 'share' => 'send', default => 'guests' };
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $g('title').' · '.$event->event_name)
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ route('customer.events.dashboard', ['event' => $id]) }}" aria-label="{{ $g('back') }}"><x-ui-icon name="back"/></a>
        <p class="cx-appbar-title">{{ $g('title') }}</p>
        <span class="cx-appbar-spacer"></span>
    </header>
@endsection
@section('main')
<div class="cx-page gb-list-page" data-gb-list>
    <nav class="gb-crumbs cx-desktop-only" aria-label="{{ $g('back') }}">
        <a href="{{ route('customer.events.dashboard', ['event' => $id]) }}"><x-ui-icon name="back"/><span>{{ $event->event_name }}</span></a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $g('title') }}</span>
    </nav>

    <div class="gb-head">
        <div class="gb-head-text">
            <p class="gb-event-name">{{ $event->event_name }}</p>
            <h1 class="cx-title">{{ $g('title') }}</h1>
            <p class="gb-intro">{{ $g('intro') }}</p>
        </div>
        @if ($canEdit)
            <div class="gb-actions">
                <a class="cx-button cx-button-secondary" href="{{ route('customer.events.guests.import', ['event' => $id]) }}" data-gb-import><x-ui-icon name="upload"/><span>{{ $g('import') }}</span></a>
                <a class="cx-button cx-button-primary" href="{{ route('customer.events.guests.create', ['event' => $id]) }}" data-gb-add><x-ui-icon name="plus"/><span>{{ $g('add') }}</span></a>
            </div>
        @endif
    </div>

    @if (is_string($notice) && $notice !== '')
        <p class="cx-notice" role="status" data-gb-notice>{{ $notice }}</p>
    @endif
    @if ($event->status !== \App\Models\Event::STATUS_ACTIVE)
        <p class="cx-notice is-warning" role="status">{{ $g('form.closed') }}</p>
    @endif

    <section class="gb-totals" aria-label="{{ $g('pass_summary') }}">
        <dl class="gb-total-figures">
            <div><dd data-gb-total>{{ number_format($totals['guests']) }}</dd><dt>{{ $g('total') }}</dt></div>
            <div><dd data-gb-expected>{{ number_format($totals['expected']) }}</dd><dt>{{ $g('expected') }}</dt></div>
        </dl>
        <details class="gb-summary" data-gb-summary>
            <summary><span>{{ $g('pass_summary') }}</span><x-ui-icon name="chevron"/></summary>
            <dl class="gb-summary-grid">
                @foreach (['single', 'double', 'special', 'special_people', 'checked_in', 'remaining', 'unused', 'partial', 'full', 'cancelled'] as $key)
                    <div><dt>{{ $g('summary.'.$key) }}</dt><dd data-gb-summary-{{ $key }}>{{ number_format($totals[$key]) }}</dd></div>
                @endforeach
            </dl>
        </details>
    </section>

    @if ($next && $hasGuests)
        <section class="cx-next gb-next" aria-labelledby="gb-next-title" data-cx-next-action="{{ $next['action'] }}">
            <span class="cx-next-icon"><x-ui-icon :name="$nextIcon"/></span>
            <div class="cx-next-text">
                <h2 id="gb-next-title">{{ $next['title'] }}</h2>
                <p>{{ $next['body'] }}</p>
            </div>
            <a class="cx-button" href="{{ $next['url'] }}">{{ $next['button'] }}</a>
        </section>
    @endif

    @if (! $hasGuests && ! $searching && ! $filtering)
        <section class="cx-state" data-cx-state="empty" aria-labelledby="gb-empty-title">
            <span class="cx-state-icon"><x-ui-icon name="guests"/></span>
            <h2 id="gb-empty-title" class="cx-state-title">{{ $g('empty_title') }}</h2>
            <p class="cx-state-body">{{ $g('empty_body') }}</p>
            @if ($canEdit)
                <div class="gb-empty-actions">
                    <a class="cx-button cx-button-primary cx-button-wide" href="{{ route('customer.events.guests.create', ['event' => $id]) }}"><x-ui-icon name="plus"/><span>{{ $g('add') }}</span></a>
                    <a class="cx-button cx-button-secondary cx-button-wide" href="{{ route('customer.events.guests.import', ['event' => $id]) }}"><x-ui-icon name="upload"/><span>{{ $g('import_guests') }}</span></a>
                </div>
            @endif
        </section>
    @else
        <form class="cx-search" method="GET" action="{{ route('customer.events.guests', ['event' => $id]) }}" role="search">
            <label class="cx-sr" for="gb-search">{{ $g('search_label') }}</label>
            <x-ui-icon name="search"/>
            <input id="gb-search" name="q" type="search" value="{{ $search }}" maxlength="60" autocomplete="off" enterkeyhint="search" placeholder="{{ $g('search_placeholder') }}">
            @if ($filtering)
                <input type="hidden" name="pass" value="{{ $filter }}">
            @endif
            @if ($searching)
                <a class="cx-search-clear" href="{{ $listUrl(['pass' => $filtering ? $filter : null]) }}" aria-label="{{ $g('clear_search') }}"><x-ui-icon name="close"/></a>
            @endif
        </form>

        <nav class="cx-chips" aria-label="{{ $g('filters_label') }}">
            @foreach (GuestBook::FILTERS as $option)
                <a @class(['cx-chip', 'is-active' => $filter === $option]) href="{{ $listUrl(['q' => $search ?: null, 'pass' => $option === 'all' ? null : $option]) }}"
                   @if ($filter === $option) aria-current="true" @endif data-gb-filter="{{ $option }}">{{ $g('filters.'.$option) }}</a>
            @endforeach
        </nav>

        @if ($rows !== [])
            <div class="gb-table" role="table" aria-label="{{ $g('title') }}">
                <div class="gb-row gb-row-head" role="row">
                    <span role="columnheader">{{ $g('columns.guest') }}</span>
                    <span role="columnheader">{{ $g('columns.phone') }}</span>
                    <span role="columnheader">{{ $g('columns.pass') }}</span>
                    <span role="columnheader">{{ $g('columns.entries') }}</span>
                    <span role="columnheader"><span class="cx-sr">{{ $g('details.options') }}</span></span>
                </div>
                @foreach ($rows as $guest)
                    @php($menuId = 'gb-menu-'.$guest['id'])
                    <div @class(['gb-row', 'is-new' => $highlight === $guest['id'], 'is-cancelled' => $guest['cancelled']]) role="row" data-guest-id="{{ $guest['id'] }}">
                        <span class="gb-person" role="cell">
                            <span class="gb-avatar" aria-hidden="true">{{ $guest['initials'] }}</span>
                            <a class="gb-name cx-card-link" href="{{ route('customer.events.guests.show', ['event' => $id, 'guest' => $guest['id']] + $keep) }}">{{ $guest['name'] }}</a>
                            <span class="gb-phone-inline">{{ $guest['phone_masked'] ?? $g('not_provided') }}</span>
                        </span>
                        <span @class(['gb-phone', 'is-missing' => $guest['phone'] === null]) role="cell">{{ $guest['phone_masked'] ?? $g('not_provided') }}</span>
                        <span class="gb-pass is-{{ $guest['pass_type'] }}" role="cell">{{ $guest['pass_label'] }}@if ($guest['cancelled'])<em class="gb-cancelled">{{ $g('cancelled') }}</em>@endif</span>
                        <span class="gb-entries" role="cell"><span class="gb-entries-number">{{ $guest['allowed_entries'] }}</span><span class="gb-entries-label">{{ $guest['entries_label'] }}</span></span>
                        <span class="gb-row-menu" role="cell">
                            <span class="cx-menu">
                                <button class="cx-icon-button cx-menu-button" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $menuId }}" aria-label="{{ $g('more', ['name' => $guest['name']]) }}" data-cx-menu><x-ui-icon name="more"/></button>
                                <span id="{{ $menuId }}" class="cx-menu-list" role="menu" hidden>
                                    <a role="menuitem" href="{{ route('customer.events.guests.show', ['event' => $id, 'guest' => $guest['id']] + $keep) }}"><x-ui-icon name="account"/>{{ $g('view') }}</a>
                                    @if ($canEdit)
                                        <a role="menuitem" href="{{ route('customer.events.guests.edit', ['event' => $id, 'guest' => $guest['id']] + $keep) }}"><x-ui-icon name="edit"/>{{ $g('edit') }}</a>
                                        <a role="menuitem" class="is-danger" href="{{ route('customer.events.guests.show', ['event' => $id, 'guest' => $guest['id']] + $keep) }}#remove"><x-ui-icon name="trash"/>{{ $g('remove') }}</a>
                                    @endif
                                </span>
                            </span>
                        </span>
                    </div>
                @endforeach
            </div>

            <nav class="gb-pages" aria-label="{{ $g('title') }}">
                <span class="cx-page-status">{{ $g('showing', ['from' => number_format($guests->firstItem()), 'to' => number_format($guests->lastItem()), 'total' => number_format($guests->total())]) }}</span>
                @if ($guests->hasPages())
                    <span class="gb-page-links">
                        @if ($guests->onFirstPage())
                            <span class="gb-page is-disabled" aria-disabled="true">{{ $g('previous') }}</span>
                        @else
                            <a class="gb-page" rel="prev" href="{{ $guests->previousPageUrl() }}">{{ $g('previous') }}</a>
                        @endif
                        @foreach (range(max(1, $guests->currentPage() - 2), min($guests->lastPage(), $guests->currentPage() + 2)) as $number)
                            @if ($number === $guests->currentPage())
                                <span class="gb-page is-current" aria-current="page">{{ $number }}</span>
                            @else
                                <a class="gb-page" href="{{ $guests->url($number) }}">{{ $number }}</a>
                            @endif
                        @endforeach
                        @if ($guests->hasMorePages())
                            <a class="gb-page" rel="next" href="{{ $guests->nextPageUrl() }}">{{ $g('next') }}</a>
                        @else
                            <span class="gb-page is-disabled" aria-disabled="true">{{ $g('next') }}</span>
                        @endif
                    </span>
                @endif
            </nav>
        @else
            <section class="cx-state" data-cx-state="no-results">
                <span class="cx-state-icon"><x-ui-icon name="search"/></span>
                <h2 class="cx-state-title">{{ $g('no_results_title') }}</h2>
                <p class="cx-state-body">{{ $g('no_results_body') }}</p>
                <a class="cx-button cx-button-secondary" href="{{ $listUrl() }}">{{ $g('show_all') }}</a>
            </section>
        @endif
    @endif
</div>
@endsection
