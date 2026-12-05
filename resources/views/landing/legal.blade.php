@extends('landing.panel')

@php
    $label = fn (string $key) => __('legal.'.$key, [], $language);
    $t = fn (string $key) => __($document.'.'.$key, [], $language);
    $isPrivacy = $document === 'privacy';
    $related = $isPrivacy ? 'terms' : 'privacy';
    $operator = config('legal.operator');
    $address = config('legal.address');
    $registrationNumber = config('legal.registration_number');
    $supportEmail = filter_var(config('app.support_email'), FILTER_VALIDATE_EMAIL);
    $privacyEmail = filter_var(config('legal.privacy_email'), FILTER_VALIDATE_EMAIL);
    $date = config('legal.effective_date');
    $effective = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    $effective = $effective && $effective->format('Y-m-d') === $date ? $effective : null;
    $contact = array_filter(['operator' => $operator, 'address' => $address, 'registration_number' => $registrationNumber, 'support_email' => $supportEmail, 'privacy_email' => $privacyEmail]);
    $sections = $t('sections');
@endphp

@section('title', $t('title'))
@section('panel-class', 'legal-panel')

@section('body')
    <h1>{{ $t('title') }}</h1>
    @if ($effective)
        <p class="legal-date">{{ $label('effective') }} <time datetime="{{ $date }}">{{ $date }}</time></p>
    @endif
    <p>{{ $t('intro') }}</p>

    <nav class="legal-contents" aria-label="{{ $label('contents') }}">
        <h2>{{ $label('contents') }}</h2>
        <ul>
            @foreach ($sections as $key => $section)
                <li><a href="#{{ $key }}">{{ $section['title'] }}</a></li>
            @endforeach
            @if ($contact)
                <li><a href="#legal-contact">{{ $label('contact') }}</a></li>
            @endif
        </ul>
    </nav>

    @foreach ($sections as $key => $section)
        <section class="legal-section" id="{{ $key }}">
            <h2>{{ $section['title'] }}</h2>
            @foreach ($section['paragraphs'] as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
            @if ($isPrivacy && $key === 'storage')
                @if ($locations = config('legal.hosting_locations'))
                    <p><strong>{{ $label('hosting_locations') }}</strong> · {{ $locations }}</p>
                @endif
                @if ($retention = config('legal.retention.'.$language))
                    <p><strong>{{ $label('retention') }}</strong> · {{ $retention }}</p>
                @endif
            @endif
            @if ($isPrivacy && $key === 'rights')
                <p><a href="{{ $language === 'sw' ? 'https://pdpc.go.tz/sw/feedback-faqs/?faq_page=3' : 'https://pdpc.go.tz/data-subject-rights/' }}">{{ $label('pdpc') }}</a></p>
            @endif
            @if (!$isPrivacy && $key === 'commercial' && ($commercial = config('legal.commercial_terms.'.$language)))
                <p>{{ $commercial }}</p>
            @endif
        </section>
    @endforeach

    @if ($contact)
        <section class="legal-section" id="legal-contact">
            <h2>{{ $label('contact') }}</h2>
            <dl class="legal-contact">
                @foreach ($contact as $key => $value)
                    <div>
                        <dt>{{ $label($key) }}</dt>
                        <dd>
                            @if (in_array($key, ['support_email', 'privacy_email'], true))
                                <a href="mailto:{{ $value }}">{{ $value }}</a>
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    <div class="legal-links">
        <a class="btn btn-green" href="{{ $isPrivacy ? route('landing') : route('register', ['lang' => $language]) }}">
            {{ $isPrivacy ? __('landing.back', [], $language) : $t('back') }}
        </a>
        <a class="panel-link" href="{{ route($related, ['lang' => $language]) }}">{{ __($related.'.title', [], $language) }}</a>
    </div>
@endsection