@extends('public.layout')
@section('title', $portal->project->code)
@section('body')
    <p class="text-soft">{{ $company }}</p>
    <h1 class="mt-1 text-2xl">{{ __('portal.pin_title') }}</h1>
    <p class="mt-3 text-soft">{{ __('portal.pin_text') }}</p>
    <form class="mt-6 grid max-w-xs gap-4" method="post" action="{{ route('portal.open', $token) }}">
        @csrf
        <div>
            <label class="mb-1 block font-medium" for="pin">{{ __('portal.pin') }}</label>
            <input class="field text-lg tracking-widest" id="pin" name="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" required autofocus @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
            @error('pin')<p class="mt-1 text-stop" id="pin-error">{{ $message }}</p>@enderror
        </div>
        <button class="min-h-12 rounded-[10px] bg-teal px-5 font-medium text-on-teal" type="submit">{{ __('portal.open') }}</button>
    </form>
    @include('public.portal-language')
@endsection
