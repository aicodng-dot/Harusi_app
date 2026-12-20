@php
    use App\Services\Events\CustomerEventList;
    use App\Support\EventPresenter;

    $c = fn (string $key, array $replace = []) => __('customer_events.'.$key, $replace, $language);
    $searching = $search !== '';
    $filtering = $filter !== 'all';
    $listUrl = fn (array $query = []) => route('customer.home', array_filter($query + ['q' => $search ?: null, 'status' => $filtering ? $filter : null], fn ($value) => $value !== null && $value !== ''));
    $created = session('customer_event_created');
    $deleted = session('customer_event_deleted');
    $hasEvents = $events !== null && $events->isNotEmpty();
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $c('list.title'))
@section('main')
<div class="cx-page cx-events" data-cx-events>
    <div class="cx-page-head">
        <h1 class="cx-title">{{ $c('list.title') }}</h1>
        <a class="cx-button cx-button-primary" href="{{ route('customer.events.create') }}" data-cx-create>
            <x-ui-icon name="plus"/><span>{{ $c('list.new_event') }}</span>
        </a>
    </div>

    @if (is_string($deleted) && $deleted !== '')
        <p class="cx-notice" role="status">{{ $deleted }}</p>
    @endif
    @if (in_array(session('customer_workspace_status'), ['created', 'existing'], true))
        <p class="cx-notice" role="status">{{ __('customer.'.session('customer_workspace_status'), [], $language) }}</p>
    @endif
    @if ($landingDesign || $hasAccountArtwork)
        {{-- Workflow 01: the design chosen on the landing page or the saved artwork. --}}
        <aside class="cx-notice" aria-label="{{ __('landing.designs', [], $language) }}">
            @if ($landingDesign)
                <span>{{ __('landing.chosen', [], $language) }} · {{ $landingDesign[1] }}</span>
                <a href="{{ route('landing') }}#designs">{{ __('landing.change', [], $language) }}</a>
            @endif
            @if ($hasAccountArtwork)
                <span>{{ __('landing.artwork_on_account', [], $language) }}</span>
                <a href="{{ route('customer.artwork') }}">{{ __('landing.artwork_manage', [], $language) }}</a>
            @endif
        </aside>
    @endif

    @if ($loadError)
        <section class="cx-state" role="alert">
            <span class="cx-state-icon is-error"><x-ui-icon name="alert"/></span>
            <h2 class="cx-state-title">{{ $c('list.error_title') }}</h2>
            <p class="cx-state-body">{{ $c('list.error_body') }}</p>
            <a class="cx-button cx-button-primary" href="{{ $listUrl() }}">{{ $c('list.retry') }}</a>
        </section>
    @elseif (! $hasEvents && ! $searching && ! $filtering)
        <section class="cx-state cx-state-empty" aria-labelledby="cx-empty-title" data-cx-state="empty">
            <img class="cx-state-art" src="{{ asset('assets/reference_ui/04_Choose_Event_Type/04_Choose_Event_Type_Wedding.webp') }}" width="368" height="340" alt="">
            <h2 id="cx-empty-title" class="cx-state-title">{{ $c('list.empty_title') }}</h2>
            <p class="cx-state-body">{{ $c('list.empty_body') }}</p>
            <a class="cx-button cx-button-primary cx-button-wide" href="{{ route('customer.events.create') }}" data-cx-create>
                <x-ui-icon name="plus"/><span>{{ $c('list.empty_action') }}</span>
            </a>
        </section>
    @else
        <form class="cx-search" method="GET" action="{{ route('customer.home') }}" role="search">
            <label class="cx-sr" for="cx-search">{{ $c('list.search_label') }}</label>
            <x-ui-icon name="search"/>
            <input id="cx-search" name="q" type="search" value="{{ $search }}" maxlength="100" autocomplete="off" enterkeyhint="search" placeholder="{{ $c('list.search_placeholder') }}">
            @if ($filtering)
                <input type="hidden" name="status" value="{{ $filter }}">
            @endif
            @if ($searching)
                <a class="cx-search-clear" href="{{ route('customer.home', $filtering ? ['status' => $filter] : []) }}" aria-label="{{ $c('list.clear_search') }}"><x-ui-icon name="close"/></a>
            @endif
        </form>

        <nav class="cx-chips" aria-label="{{ $c('list.filters_label') }}">
            @foreach (CustomerEventList::FILTERS as $option)
                <a @class(['cx-chip', 'is-active' => $filter === $option])
                   href="{{ route('customer.home', array_filter(['q' => $search ?: null, 'status' => $option === 'all' ? null : $option])) }}"
                   @if ($filter === $option) aria-current="true" @endif data-cx-filter="{{ $option }}">{{ $c('list.filters.'.$option) }}</a>
            @endforeach
        </nav>

        @if ($hasEvents)
            <ul class="cx-event-list" data-cx-list>
                @foreach ($events as $event)
                    @php
                        $next = $nextActions[(int) $event->id] ?? null;
                        $past = CustomerEventList::isPast($event, $today);
                        $closed = $event->status !== \App\Models\Event::STATUS_ACTIVE;
                        $progressKey = $closed ? 'closed' : ($next['action'] ?? null);
                        $typeLabel = EventPresenter::typeLabel($event->event_type, $language);
                        $date = EventPresenter::date($event->event_date, $language);
                        $menuId = 'cx-menu-'.$event->id;
                        $canDelete = in_array((int) $event->workspace_id, $ownedWorkspaceIds, true);
                    @endphp
                    <li class="cx-event-card" data-event-id="{{ $event->id }}" @if ($past) data-past @endif>
                        @include('customer.partials.cover', ['type' => $event->event_type, 'class' => 'cx-event-cover'])
                        <div class="cx-event-body">
                            <h2 class="cx-event-name"><a class="cx-card-link" href="{{ route('customer.events.dashboard', ['event' => $event->id]) }}">{{ $event->event_name }}</a></h2>
                            @if ($typeLabel)
                                <span class="cx-type">{{ $typeLabel }}</span>
                            @endif
                            <ul class="cx-meta">
                                <li @class(['is-missing' => $date === null])><x-ui-icon name="calendar"/><span>{{ $date ?? $c('list.date_missing') }}</span></li>
                                <li @class(['is-missing' => blank($event->venue_name)])><x-ui-icon name="pin"/><span>{{ filled($event->venue_name) ? $event->venue_name : $c('list.venue_missing') }}</span></li>
                            </ul>
                            @if ($progressKey)
                                <span class="cx-progress is-{{ $progressKey }}" data-cx-progress="{{ $progressKey }}">{{ $c('progress.'.$progressKey) }}</span>
                            @endif
                        </div>
                        @if (! $closed || $canDelete)
                        <div class="cx-menu">
                            <button class="cx-icon-button cx-menu-button" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $menuId }}" aria-label="{{ $c('list.more', ['name' => $event->event_name]) }}" data-cx-menu><x-ui-icon name="more"/></button>
                            <div id="{{ $menuId }}" class="cx-menu-list" role="menu" hidden>
                                @unless ($closed)
                                    <a role="menuitem" href="{{ route('customer.events.edit', ['event' => $event->id]) }}"><x-ui-icon name="edit"/>{{ $c('dashboard.edit') }}</a>
                                @endunless
                                @if ($canDelete)
                                    <a role="menuitem" class="is-danger" href="{{ route('customer.events.edit', ['event' => $event->id]) }}#delete"><x-ui-icon name="trash"/>{{ $c('dashboard.delete') }}</a>
                                @endif
                            </div>
                        </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($events->hasPages())
                <nav class="cx-pagination" aria-label="{{ $c('list.title') }}">
                    @if ($events->onFirstPage())
                        <span class="cx-page-link is-disabled" aria-disabled="true">{{ $c('list.previous') }}</span>
                    @else
                        <a class="cx-page-link" rel="prev" href="{{ $events->previousPageUrl() }}">{{ $c('list.previous') }}</a>
                    @endif
                    <span class="cx-page-status">{{ $c('list.page', ['current' => $events->currentPage(), 'last' => $events->lastPage()]) }}</span>
                    @if ($events->hasMorePages())
                        <a class="cx-page-link" rel="next" href="{{ $events->nextPageUrl() }}">{{ $c('list.next') }}</a>
                    @else
                        <span class="cx-page-link is-disabled" aria-disabled="true">{{ $c('list.next') }}</span>
                    @endif
                </nav>
            @endif
        @else
            <section class="cx-state" data-cx-state="no-results">
                <span class="cx-state-icon"><x-ui-icon name="search"/></span>
                <h2 class="cx-state-title">{{ $c('list.no_results_title') }}</h2>
                <p class="cx-state-body">{{ $searching ? $c('list.no_results_search', ['search' => $search]) : $c('list.no_results_filter') }}</p>
                <a class="cx-button cx-button-secondary" href="{{ route('customer.home') }}">{{ $c('list.show_all') }}</a>
            </section>
        @endif
    @endif
</div>
@endsection
