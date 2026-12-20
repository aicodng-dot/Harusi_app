@php
    use App\Models\Guest;

    $g = fn (string $key, array $replace = []) => __('guest_book.'.$key, $replace, $language);
    $id = (int) $event->id;
    $editing = $guest !== null;
    $title = $editing ? $g('form.edit_title') : $g('form.add_title');
    $back = $editing ? route('customer.events.guests.show', ['event' => $id, 'guest' => $guest['id']] + $listQuery) : route('customer.events.guests', ['event' => $id]);
    $has = fn (string $field) => in_array($field, $errors, true);
    $fieldErrors = array_intersect($errors, ['name', 'phone_number', 'pass_type', 'allowed_entries', 'allowed_below_used']);
    $pass = $values['pass_type'];
    $notice = session('guest_notice');
    $section = 'events';
@endphp
@extends('customer.layout')
@section('title', $title)
@section('body-class', 'cx-has-appbar')
@section('appbar')
    <header class="cx-appbar">
        <a class="cx-icon-button" href="{{ $back }}" aria-label="{{ $g('back_to_guests') }}"><x-ui-icon name="back"/></a>
        <h1 class="cx-appbar-title">{{ $title }}</h1>
        <span class="cx-appbar-spacer"></span>
    </header>
@endsection
@section('main')
<div class="cx-page cx-form-page gb-form-page">
    <nav class="gb-crumbs cx-desktop-only" aria-label="{{ $g('back_to_guests') }}">
        <a href="{{ route('customer.events.guests', ['event' => $id]) }}"><x-ui-icon name="back"/><span>{{ $event->event_name }}</span></a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $title }}</span>
    </nav>
    <div>
        <h2 class="gb-form-title">{{ $editing ? $guest['name'] : $g('form.heading') }}</h2>
        <p class="gb-intro">{{ $editing ? $g('form.kept') : $g('form.intro') }}</p>
    </div>

    @if (is_string($notice) && $notice !== '' && ! $editing)
        <p class="cx-notice" role="status" data-gb-notice>{{ $notice }}</p>
    @endif
    @if ($readOnly)
        <p class="cx-notice is-warning" role="status">{{ $g('form.closed') }}</p>
    @endif
    @if ($has('locked'))
        <p class="cx-notice is-error" role="alert">{{ $g('errors.locked') }}</p>
    @elseif ($fieldErrors !== [])
        <p class="cx-notice is-error" role="alert">{{ $g('form.check_fields') }}</p>
    @endif

    <form class="cx-form" method="POST" novalidate data-cx-form data-busy-label="{{ $g('form.saving') }}"
          action="{{ $editing ? route('customer.events.guests.update', ['event' => $id, 'guest' => $guest['id']]) : route('customer.events.guests.store', ['event' => $id]) }}">
        @csrf
        {{-- Enter in a field saves normally (implicit submission uses the first submit button). --}}
        <button type="submit" class="cx-sr" tabindex="-1" aria-hidden="true"></button>
        @if ($editing)
            @method('PUT')
            @foreach ($listQuery as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
        @else
            <input type="hidden" name="request_key" value="{{ $requestKey }}">
        @endif


        <fieldset class="cx-fields" @disabled($readOnly)>
            <div @class(['cx-field', 'has-error' => $has('name')])>
                <label for="gb-name">{{ $g('form.name') }}</label>
                <div class="cx-control">
                    <input id="gb-name" name="name" type="text" value="{{ $values['name'] }}" maxlength="120" required autocomplete="off" autocapitalize="words" placeholder="{{ $g('form.name_placeholder') }}" @if (! $editing && ! $duplicate) autofocus @endif @if ($has('name')) aria-invalid="true" aria-describedby="gb-name-error" @endif>
                </div>
                @if ($has('name'))<p id="gb-name-error" class="cx-error">{{ $g('errors.name') }}</p>@endif
            </div>

            <div @class(['cx-field', 'has-error' => $has('phone_number')])>
                <label for="gb-phone">{{ $g('form.phone') }}</label>
                <div class="cx-control">
                    <input id="gb-phone" name="phone_number" type="tel" inputmode="tel" value="{{ $values['phone_number'] }}" maxlength="40" autocomplete="off" placeholder="{{ $g('form.phone_placeholder') }}" aria-describedby="gb-phone-hint @if ($has('phone_number')) gb-phone-error @endif" @if ($has('phone_number')) aria-invalid="true" @endif>
                </div>
                <p id="gb-phone-hint" class="cx-hint">{{ $g('form.phone_hint') }}</p>
                @if ($has('phone_number'))<p id="gb-phone-error" class="cx-error">{{ $g('errors.phone_number') }}</p>@endif
            </div>

            <div @class(['cx-field', 'has-error' => $has('pass_type')])>
                <label for="gb-pass">{{ $g('form.pass') }}</label>
                <div class="cx-control cx-select">
                    <select id="gb-pass" name="pass_type" data-gb-pass>
                        @foreach ([Guest::PASS_SINGLE, Guest::PASS_DOUBLE, Guest::PASS_SPECIAL] as $option)
                            <option value="{{ $option }}" @selected($pass === $option)>{{ $g('passes.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($has('pass_type'))<p class="cx-error">{{ $g('errors.pass_type') }}</p>@endif
            </div>

            <div class="gb-pass-info" aria-live="polite" data-gb-pass-info>
                @foreach ([Guest::PASS_SINGLE, Guest::PASS_DOUBLE, Guest::PASS_SPECIAL] as $option)
                    <div data-gb-pass-card="{{ $option }}" @if ($pass !== $option) hidden @endif>
                        <strong>{{ $g('pass_info.'.$option.'.title') }}</strong>
                        <span>{{ $g('pass_info.'.$option.'.body') }}</span>
                    </div>
                @endforeach
            </div>

            <div @class(['cx-field', 'gb-entries-field', 'has-error' => $has('allowed_entries') || $has('allowed_below_used')]) data-gb-entries @if ($pass !== Guest::PASS_SPECIAL) hidden @endif>
                <label for="gb-entries">{{ $g('form.entries') }}</label>
                <div class="gb-stepper">
                    <button type="button" class="gb-step" data-gb-step="-1" aria-label="{{ $g('form.minus') }}" aria-controls="gb-entries"><x-ui-icon name="minus"/></button>
                    <input id="gb-entries" name="allowed_entries" type="number" inputmode="numeric" min="{{ Guest::MIN_SPECIAL_ENTRIES }}" max="{{ Guest::MAX_ALLOWED_ENTRIES }}" value="{{ $values['allowed_entries'] }}" aria-describedby="gb-entries-hint" @if ($pass !== Guest::PASS_SPECIAL) disabled @endif>
                    <button type="button" class="gb-step" data-gb-step="1" aria-label="{{ $g('form.plus') }}" aria-controls="gb-entries"><x-ui-icon name="plus"/></button>
                </div>
                <p id="gb-entries-hint" class="cx-hint">{{ $g('form.entries_hint') }}</p>
                @if ($has('allowed_entries'))<p class="cx-error">{{ $g('errors.allowed_entries') }}</p>@endif
                @if ($has('allowed_below_used'))<p class="cx-error">{{ $g('errors.allowed_below_used') }}</p>@endif
            </div>
        </fieldset>

        @if ($duplicate)
            <div class="cx-notice is-warning gb-duplicate" role="alert" data-gb-duplicate="{{ $duplicate }}">
                <p>{{ $g('form.duplicate.'.$duplicate) }}</p>
                <button class="cx-button cx-button-secondary" type="submit" name="allow_duplicate" value="1">{{ $g('form.save_anyway') }}</button>
            </div>
        @endif

        @unless ($readOnly)
            <div class="gb-form-actions">
                <button class="cx-button cx-button-primary cx-button-block" type="submit" data-cx-submit>
                    <span class="cx-spinner" aria-hidden="true"></span>
                    <span data-cx-submit-label>{{ $editing ? $g('form.save_changes') : $g('form.save') }}</span>
                </button>
                @unless ($editing)
                    <button class="gb-link-button" type="submit" name="again" value="1" data-gb-again>{{ $g('form.save_another') }}</button>
                @endunless
            </div>
        @endunless
    </form>
</div>
@endsection
