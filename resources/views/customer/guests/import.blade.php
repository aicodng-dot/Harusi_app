@php
    $g = fn (string $key, array $replace = []) => __('guest_book.'.$key, $replace, $language);
    $i = fn (string $key, array $replace = []) => __('guest_book.import_page.'.$key, $replace, $language);
    $id = (int) $event->id;
    $list = route('customer.events.guests', ['event' => $id]);
    $section = 'events';
    $groups = [];
    if ($preview) {
        foreach ($preview['rows'] as $row) {
            $key = match ($row['status']) { 'possible' => 'possible', 'invalid' => 'invalid', 'exists', 'repeat' => 'skipped', default => null };
            if ($key !== null) {
                $groups[$key][] = $row;
            }
        }
        $counts = $preview['counts'];
        $needsReview = $counts['possible'] + $counts['invalid'] + $counts['skipped'];
        $rowLabel = fn (int $row) => $preview['source'] === 'paste' ? $i('line', ['row' => $row]) : $i('row', ['row' => $row]);
    }
    $limit = 50;
@endphp
@extends('customer.layout')
@section('title', $i('title'))
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ $preview ? route('customer.events.guests.import', ['event' => $id, 'mode' => $mode === 'paste' ? 'paste' : null]) : $list }}" aria-label="{{ $g('back_to_guests') }}"><x-ui-icon name="back"/></a>
        <h1 class="cx-appbar-title">{{ $i('title') }}</h1>
        <span class="cx-appbar-spacer"></span>
    </header>
@endsection
@section('main')
<div class="cx-page cx-form-page gb-import" data-gb-import-page>
    <nav class="gb-crumbs cx-desktop-only" aria-label="{{ $g('back_to_guests') }}">
        <a href="{{ $list }}"><x-ui-icon name="back"/><span>{{ $event->event_name }}</span></a>
        <span aria-hidden="true">/</span>
        <a href="{{ $list }}">{{ $g('title') }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $i('title') }}</span>
    </nav>

    @if ($error)
        <p class="cx-notice is-error" role="alert" data-gb-import-error="{{ $error }}">{{ $i('errors.'.$error) }}</p>
    @endif
    @if ($readOnly)
        <p class="cx-notice is-warning" role="status">{{ $g('form.closed') }}</p>
    @endif

    @if (! $preview)
        <div>
            <h2 class="gb-form-title">{{ $i('heading') }}</h2>
            <p class="gb-intro">{{ $i('intro') }}</p>
        </div>

        <nav class="gb-tabs" aria-label="{{ $i('title') }}">
            <a @class(['gb-tab', 'is-active' => $mode === 'file']) href="{{ route('customer.events.guests.import', ['event' => $id]) }}" @if ($mode === 'file') aria-current="page" @endif><x-ui-icon name="file"/>{{ $i('file_tab') }}</a>
            <a @class(['gb-tab', 'is-active' => $mode === 'paste']) href="{{ route('customer.events.guests.import', ['event' => $id, 'mode' => 'paste']) }}" @if ($mode === 'paste') aria-current="page" @endif><x-ui-icon name="edit"/>{{ $i('paste_tab') }}</a>
        </nav>

        @if ($mode === 'file')
            <form class="cx-form gb-upload" method="POST" enctype="multipart/form-data" action="{{ route('customer.events.guests.import.preview', ['event' => $id]) }}" data-cx-form data-busy-label="{{ $i('checking') }}">
                @csrf
                <input type="hidden" name="mode" value="file">
                <fieldset class="cx-fields" @disabled($readOnly)>
                    <label class="gb-file" for="gb-file">
                        <x-ui-icon name="upload"/>
                        <span class="gb-file-button">{{ $i('select') }}</span>
                        <span class="gb-file-name" data-gb-file-name data-template="{{ $i('selected', ['name' => '__NAME__']) }}">{{ $i('file_help') }}</span>
                    </label>
                    <input id="gb-file" class="gb-file-input" name="file" type="file" required accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">
                </fieldset>
                <p class="cx-hint">{{ $i('columns') }}</p>
                <p class="gb-samples">
                    <a href="{{ route('customer.events.guests.import.sample', ['event' => $id]) }}"><x-ui-icon name="download"/>{{ $i('sample') }}</a>
                    <a href="{{ route('customer.events.guests.import.sample_csv', ['event' => $id]) }}">{{ $i('sample_csv') }}</a>
                </p>
                @unless ($readOnly)
                    <button class="cx-button cx-button-primary cx-button-block" type="submit" data-cx-submit>
                        <span class="cx-spinner" aria-hidden="true"></span>
                        <span data-cx-submit-label>{{ $i('check') }}</span>
                    </button>
                @endunless
            </form>
        @else
            <form class="cx-form" method="POST" action="{{ route('customer.events.guests.import.preview', ['event' => $id]) }}" data-cx-form data-busy-label="{{ $i('checking') }}">
                @csrf
                <input type="hidden" name="mode" value="paste">
                <fieldset class="cx-fields" @disabled($readOnly)>
                    <div class="cx-field">
                        <label for="gb-text">{{ $i('paste_label') }}</label>
                        <textarea id="gb-text" class="gb-textarea" name="text" rows="9" maxlength="100000" required placeholder="{{ $i('paste_placeholder') }}" aria-describedby="gb-text-help">{{ $text }}</textarea>
                        <p id="gb-text-help" class="cx-hint">{{ $i('paste_help') }}</p>
                    </div>
                </fieldset>
                @unless ($readOnly)
                    <button class="cx-button cx-button-primary cx-button-block" type="submit" data-cx-submit>
                        <span class="cx-spinner" aria-hidden="true"></span>
                        <span data-cx-submit-label>{{ $i('check') }}</span>
                    </button>
                @endunless
            </form>
        @endif
    @else
        <div>
            <h2 class="gb-form-title">{{ $i('review_title') }}</h2>
            <p class="gb-intro">{{ $i('review_intro') }}</p>
        </div>

        <div class="gb-file-card">
            <x-ui-icon :name="$preview['source'] === 'paste' ? 'edit' : 'file'"/>
            <div><strong>{{ $preview['label'] }}</strong><span>{{ trans_choice('guest_book.import_page.row_count', $counts['rows'], ['count' => number_format($counts['rows'])], $language) }}</span></div>
        </div>

        <dl class="cx-stats gb-import-stats">
            <div class="cx-stat"><dd data-gb-count="rows">{{ number_format($counts['rows']) }}</dd><dt>{{ $i('rows') }}</dt></div>
            <div class="cx-stat"><dd data-gb-count="ready">{{ number_format($counts['ready']) }}</dd><dt>{{ $i('valid') }}</dt></div>
            <div class="cx-stat"><dd data-gb-count="review">{{ number_format($needsReview) }}</dd><dt>{{ $i('review') }}</dt></div>
        </dl>

        @if ($needsReview > 0)
            <div class="cx-notice is-warning gb-review-notice">
                <strong>{{ trans_choice('guest_book.import_page.review_notice', $needsReview, ['count' => number_format($needsReview)], $language) }}</strong>
                <span>{{ $i('review_notice_body') }}</span>
            </div>
        @endif

        @foreach (['possible' => 'possible_title', 'invalid' => 'invalid_title', 'skipped' => 'skipped_title'] as $group => $heading)
            @if (! empty($groups[$group]))
                <section class="gb-problems" data-gb-group="{{ $group }}">
                    <h3>{{ $i($heading) }}</h3>
                    @if ($group === 'possible')<p class="cx-hint">{{ $i('possible_help') }}</p>@endif
                    <ul>
                        @foreach (array_slice($groups[$group], 0, $limit) as $row)
                            <li>
                                <strong>{{ $rowLabel($row['row']) }} · {{ $i('problems.'.($group === 'skipped' ? $row['status'] : $group)) }}</strong>
                                <span class="gb-problem-guest">{{ $row['name'] !== '' ? $row['name'] : '—' }}@if ($row['phone'] !== '') · {{ $row['phone'] }}@endif</span>
                                <span class="gb-problem-reason">
                                    @if ($group === 'invalid')
                                        {{ implode(' ', array_map(fn ($field) => $i('field_errors.'.$field), $row['errors'])) }}
                                    @elseif ($group === 'possible')
                                        {{ $i('reasons.'.$row['reason']) }}
                                    @else
                                        {{ $i('reasons.'.$row['status']) }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if (count($groups[$group]) > $limit)
                        <p class="cx-hint">{{ $i('more', ['count' => number_format(count($groups[$group]) - $limit)]) }}</p>
                    @endif
                </section>
            @endif
        @endforeach

        @if ($preview['token'])
            <form class="cx-form" method="POST" action="{{ route('customer.events.guests.import.confirm', ['event' => $id]) }}" data-cx-form data-busy-label="{{ $i('importing') }}"
                  data-gb-confirm data-ready="{{ $counts['ready'] }}" data-possible="{{ $counts['possible'] }}"
                  data-label-one="{{ trans_choice('guest_book.import_page.confirm', 1, ['count' => 1], $language) }}"
                  data-label-many="{{ trans_choice('guest_book.import_page.confirm', 2, ['count' => '__COUNT__'], $language) }}">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                @if ($counts['possible'] > 0)
                    <label class="gb-check">
                        <input type="checkbox" name="include_possible" value="1" data-gb-include @if ($counts['ready'] === 0) required @endif>
                        <span>{{ $i('include_possible') }}</span>
                    </label>
                @endif
                @php($shown = $counts['ready'] > 0 ? $counts['ready'] : $counts['possible'])
                <button class="cx-button cx-button-primary cx-button-block" type="submit" data-cx-submit>
                    <span class="cx-spinner" aria-hidden="true"></span>
                    <span data-cx-submit-label data-gb-confirm-label>{{ trans_choice('guest_book.import_page.confirm', $shown, ['count' => number_format($shown)], $language) }}</span>
                </button>
            </form>
        @else
            <p class="cx-notice is-error" role="status">{{ $i('nothing') }}</p>
        @endif
        <a class="cx-button cx-button-secondary" href="{{ route('customer.events.guests.import', ['event' => $id, 'mode' => $preview['source'] === 'paste' ? 'paste' : null]) }}">{{ $preview['source'] === 'paste' ? $i('start_over') : $i('another') }}</a>
    @endif
</div>
@endsection
