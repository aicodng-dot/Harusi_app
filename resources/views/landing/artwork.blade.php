@extends('landing.panel')
@section('title', __('landing.artwork_title', [], $language))
@section('body')
    <h1>{{ __('landing.artwork_title', [], $language) }}</h1>
    <p>{{ __('landing.artwork_help', [], $language) }}</p>
    @if (session('artwork_saved'))
        <p class="panel-status" role="status">{{ __('landing.artwork_saved', [], $language) }}</p>
    @elseif ($hasArtwork)
        <p>{{ __('landing.artwork_replace', [], $language) }}</p>
    @endif
    <form method="post" action="{{ route('customer.artwork.store') }}" enctype="multipart/form-data" class="panel-form">
        @csrf
        <label for="artwork">{{ __('landing.artwork_file', [], $language) }}</label>
        <input id="artwork" type="file" name="artwork" accept=".jpg,.jpeg,.png,.webp,.pdf" required @error('artwork') aria-invalid="true" aria-describedby="artwork-error" @enderror>
        @error('artwork')<p id="artwork-error" class="panel-error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn btn-green">{{ __('landing.artwork_save', [], $language) }}</button>
    </form>
    <a class="panel-link" href="{{ route('customer.home') }}">{{ __('landing.events', [], $language) }}</a>
@endsection