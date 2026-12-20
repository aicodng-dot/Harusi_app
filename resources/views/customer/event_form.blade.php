@php
    use App\Support\EventTypes;

    $c = fn (string $key, array $replace = []) => __('customer_events.'.$key, $replace, $language);
    $m = fn (string $key, array $replace = []) => __('customer_manage.event.'.$key, $replace, $language);
    $editing = $mode === 'edit';
    $title = $editing ? $c('form.edit_title') : $c('form.create_title');
    $back = $editing ? route('customer.events.dashboard', ['event' => $event->id]) : route('customer.home');
    $err = fn (string $field) => $formErrors[$field] ?? null;
    $fieldErrors = array_diff_key($formErrors, array_flip(['form', 'delete', 'confirm_name']));
    $types = EventTypes::CREATABLE;
    if ($editing && ($values['event_type'] ?? '') === 'other') {
        $types[] = 'other';
    }
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $title)
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ $back }}" aria-label="{{ $c('form.back') }}"><x-ui-icon name="back"/></a>
        <h1 class="cx-appbar-title">{{ $title }}</h1>
        <span class="cx-appbar-spacer"></span>
    </header>
@endsection
@section('main')
<div class="cx-page cx-form-page">
    <h1 class="cx-title cx-desktop-only">{{ $title }}</h1>

    @if ($readOnly)
        <p class="cx-notice is-warning" role="status">{{ $c('form.closed') }}</p>
    @endif
    @if ($err('form'))
        <p class="cx-notice is-error" role="alert">{{ $err('form') }}</p>
    @elseif ($fieldErrors !== [])
        <p class="cx-notice is-error" role="alert">{{ $c('form.check_fields') }}</p>
    @endif

    <form class="cx-form" method="POST" novalidate data-cx-form data-busy-label="{{ $editing ? $c('form.saving') : $c('form.creating') }}"
          action="{{ $editing ? route('customer.events.update', ['event' => $event->id]) : route('customer.events.store') }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @else
            <input type="hidden" name="request_key" value="{{ $requestKey }}">
        @endif
        <fieldset class="cx-fields" @disabled($readOnly)>
            <div @class(['cx-field', 'has-error' => $err('event_type')])>
                <label for="cx-type">{{ $c('form.type') }}</label>
                <div class="cx-control cx-select">
                    <select id="cx-type" name="event_type" required @if ($err('event_type')) aria-invalid="true" aria-describedby="cx-type-error" @endif>
                        <option value="" @selected(($values['event_type'] ?? '') === '') disabled>{{ $c('form.type_placeholder') }}</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(($values['event_type'] ?? '') === $type)>{{ $c('types.'.$type) }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($err('event_type'))<p id="cx-type-error" class="cx-error">{{ $err('event_type') }}</p>@endif
            </div>

            <div @class(['cx-field', 'has-error' => $err('event_name')])>
                <label for="cx-name">{{ $c('form.name') }}</label>
                <div class="cx-control">
                    <input id="cx-name" name="event_name" type="text" value="{{ $values['event_name'] ?? '' }}" maxlength="160" required autocomplete="off" placeholder="{{ $c('form.name_placeholder') }}" @if ($err('event_name')) aria-invalid="true" aria-describedby="cx-name-error" @endif>
                </div>
                @if ($err('event_name'))<p id="cx-name-error" class="cx-error">{{ $err('event_name') }}</p>@endif
            </div>

            <div class="cx-field-row">
                <div @class(['cx-field', 'has-error' => $err('event_date')])>
                    <label for="cx-date">{{ $c('form.date') }}</label>
                    <div class="cx-control">
                        <input id="cx-date" name="event_date" type="date" value="{{ $values['event_date'] ?? '' }}" @if (! $editing) min="{{ $minDate }}" @endif required @if ($err('event_date')) aria-invalid="true" aria-describedby="cx-date-error" @endif>
                    </div>
                    @if ($err('event_date'))<p id="cx-date-error" class="cx-error">{{ $err('event_date') }}</p>@endif
                </div>
                <div @class(['cx-field', 'has-error' => $err('event_time')])>
                    <label for="cx-time">{{ $c('form.time') }}</label>
                    <div class="cx-control">
                        <input id="cx-time" name="event_time" type="time" value="{{ $values['event_time'] ?? '' }}" required @if ($err('event_time')) aria-invalid="true" aria-describedby="cx-time-error" @endif>
                    </div>
                    @if ($err('event_time'))<p id="cx-time-error" class="cx-error">{{ $err('event_time') }}</p>@endif
                </div>
            </div>

            <div @class(['cx-field', 'has-error' => $err('venue_name')])>
                <label for="cx-venue">{{ $c('form.location') }}</label>
                <div class="cx-control has-icon">
                    <input id="cx-venue" name="venue_name" type="text" value="{{ $values['venue_name'] ?? '' }}" maxlength="160" required autocomplete="off" placeholder="{{ $c('form.location_placeholder') }}" @if ($err('venue_name')) aria-invalid="true" aria-describedby="cx-venue-error" @endif>
                    <x-ui-icon name="pin"/>
                </div>
                @if ($err('venue_name'))<p id="cx-venue-error" class="cx-error">{{ $err('venue_name') }}</p>@endif
            </div>

            @if ($editing)
                <div @class(['cx-field', 'has-error' => $err('support_phone')])>
                    <label for="cx-support">{{ $c('form.support_phone') }}</label>
                    <div class="cx-control">
                        <input id="cx-support" name="support_phone" type="tel" value="{{ $values['support_phone'] ?? '' }}" maxlength="40" autocomplete="tel" aria-describedby="cx-support-hint @if ($err('support_phone')) cx-support-error @endif">
                    </div>
                    <p id="cx-support-hint" class="cx-hint">{{ $c('form.support_phone_hint') }}</p>
                    @if ($err('support_phone'))<p id="cx-support-error" class="cx-error">{{ $err('support_phone') }}</p>@endif
                </div>
            @elseif ($workspaces->count() > 1)
                <div class="cx-field">
                    <label for="cx-workspace">{{ $c('form.workspace') }}</label>
                    <div class="cx-control cx-select">
                        <select id="cx-workspace" name="workspace_id">
                            @foreach ($workspaces as $workspace)
                                <option value="{{ $workspace->id }}" @selected((string) $selectedWorkspace === (string) $workspace->id)>{{ $workspace->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
        </fieldset>

        @unless ($editing)
            <p class="cx-hint cx-form-hint">{{ $c('form.optional_later') }}</p>
        @endunless
        @unless ($readOnly)
            <button class="cx-button cx-button-primary cx-button-block" type="submit" data-cx-submit>
                <span class="cx-spinner" aria-hidden="true"></span>
                <span data-cx-submit-label>{{ $editing ? $c('form.save') : $c('form.create') }}</span>
            </button>
        @endunless
    </form>

    @if ($editing)
        <section id="delete" class="cx-danger" aria-labelledby="cx-delete-title">
            <h2 id="cx-delete-title">{{ $m('delete_title') }}</h2>
            @if ($err('delete'))<p class="cx-notice is-error" role="alert">{{ $err('delete') }}</p>@endif
            @if (! $canDelete)
                <p>{{ $m('owner_only') }}</p>
            @elseif ($deleteBlocker !== null)
                <p>{{ $m('blocked.'.$deleteBlocker) }}</p>
            @else
                <p>{{ $m('delete_intro') }}</p>
                <form method="POST" action="{{ route('customer.events.destroy', ['event' => $event->id]) }}" class="cx-delete-form" data-cx-confirm="{{ $m('delete_intro') }}">
                    @csrf
                    @method('DELETE')
                    <div @class(['cx-field', 'has-error' => $err('confirm_name')])>
                        <label for="cx-confirm">{{ $m('confirm_label') }}</label>
                        <div class="cx-control">
                            <input id="cx-confirm" name="confirm_name" autocomplete="off" required maxlength="160" @if ($err('confirm_name')) aria-invalid="true" aria-describedby="cx-confirm-error" @endif>
                        </div>
                        @if ($err('confirm_name'))<p id="cx-confirm-error" class="cx-error">{{ $err('confirm_name') }}</p>@endif
                    </div>
                    <button type="submit" class="cx-button cx-button-danger">{{ $m('delete_button') }}</button>
                </form>
            @endif
        </section>
    @endif
</div>
@endsection
