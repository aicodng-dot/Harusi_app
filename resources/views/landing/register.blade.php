@php
    $t = fn (string $key) => __('register.'.$key, [], $language);
@endphp
@extends('landing.panel')
@section('title', $t('title'))
@section('body')
    <h1>{{ $t('title') }}</h1>
    <p>{{ $t('description') }}</p>

    @if ($design === 'own')
        <p class="panel-status">{{ __('landing.artwork_title', [], $language) }}</p>
    @elseif ($design !== null)
        <div class="panel-selection">
            <img src="{{ asset('assets/workflow-01/'.$design.'-thumb.webp') }}" width="38" height="48" alt="">
            <div><strong>{{ __('landing.chosen', [], $language) }}</strong>{{ \App\Support\LandingDesigns::CARDS[$design][1] }}</div>
        </div>
    @endif
    @foreach (['form', 'design'] as $errorField)
        @error($errorField)<p class="panel-error" role="alert">{{ $message }}</p>@enderror
    @endforeach

    <p class="registration-privacy">
        <a class="panel-link" href="{{ route('privacy', ['lang' => $language]) }}" target="_blank" rel="noopener">{{ __('legal.registration_privacy', [], $language) }}<span class="visually-hidden"> {{ $t('terms_new_tab') }}</span></a>
    </p>

    <form method="POST" action="{{ route('register.store') }}" class="panel-form">
        @csrf
        @if ($design !== null)
            <input type="hidden" name="design" value="{{ $design }}">
        @endif
        @foreach (['name' => ['text', 'name', 120], 'email' => ['email', 'email', 160]] as $field => [$type, $complete, $limit])
            <div class="panel-field">
                <label for="register-{{ $field }}">{{ $t($field) }}</label>
                <input id="register-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" autocomplete="{{ $complete }}" maxlength="{{ $limit }}" required @error($field) aria-invalid="true" aria-describedby="register-{{ $field }}-error" @enderror>
                @error($field)<p class="panel-error" id="register-{{ $field }}-error" role="alert">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div class="panel-field">
            <label for="register-password">{{ $t('password') }}</label>
            <div class="panel-password">
                <input id="register-password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required aria-describedby="register-password-hint @error('password')register-password-error @enderror" @error('password') aria-invalid="true" @enderror>
                <button class="icon-btn" type="button" hidden data-panel-password aria-controls="register-password" aria-pressed="false" aria-label="{{ $t('show_password') }}" data-show="{{ $t('show_password') }}" data-hide="{{ $t('hide_password') }}"><x-auth-icon name="eye"/></button>
            </div>
            <p id="register-password-hint">{{ $t('password_hint') }}</p>
            @error('password')<p class="panel-error" id="register-password-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="panel-terms">
            <input id="register-terms" name="terms" type="checkbox" value="1" required @checked(old('terms')) @error('terms') aria-invalid="true" aria-describedby="register-terms-error" @enderror>
            <label for="register-terms">{{ $t('agree') }} <a href="{{ route('terms', ['lang' => $language]) }}" target="_blank" rel="noopener">{{ $t('terms') }}<span class="visually-hidden"> {{ $t('terms_new_tab') }}</span></a></label>
        </div>
        @error('terms')<p class="panel-error" id="register-terms-error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn btn-gold">{{ __('landing.register', [], $language) }}</button>
    </form>
    <p>{{ $t('have_account') }} <a class="panel-link" href="{{ route('login', array_filter(['design' => $design, 'lang' => $language])) }}">{{ $t('login') }}</a></p>
@endsection