{{-- Event cover: the category photo, or the category icon on the brand colours. --}}
@php
    $coverPath = \App\Support\EventTypes::cover($type ?? null);
    $coverIcon = ['corporate' => 'corporate', 'anniversary' => 'anniversary', 'kitchen_party' => 'kitchen', 'send_off' => 'send_offs'][$type ?? ''] ?? 'weddings';
@endphp
<span class="cx-cover {{ $class ?? '' }}" aria-hidden="true">
    @if ($coverPath)
        <img src="{{ asset($coverPath) }}" width="368" height="340" alt="" loading="lazy" decoding="async">
    @else
        <span class="cx-cover-icon is-{{ $type }}"><x-ui-icon :name="$coverIcon"/></span>
    @endif
</span>
