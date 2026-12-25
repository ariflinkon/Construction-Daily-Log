@php($look = App\Support\Brand::head())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="base-path" content="{{ rtrim(route('home', absolute: false), '/') }}">
        <meta name="asset-path" content="{{ rtrim(asset(''), '/') }}">
        <meta name="theme-color" content="{{ $look['theme'] }}">
        <meta name="app-title" content="{{ App\Support\Brand::title() }}">
        {{-- Picks the dark theme before the first paint --}}
        <script nonce="{{ Vite::cspNonce() }}">
            if (@js($appearance ?? 'system') === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
            }
        </script>
        <link rel="icon" href="{{ $look['favicon'] }}">
        <link rel="apple-touch-icon" href="{{ $look['touch'] }}">
        <link rel="manifest" href="{{ route('manifest') }}">
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- The colours and typefaces of Branding, after the style sheet --}}
        <style nonce="{{ Vite::cspNonce() }}">{!! App\Support\Brand::css() !!}</style>
        <x-inertia::head>
            <title>{{ App\Support\Brand::title() }}</title>
        </x-inertia::head>
        <meta name="robots" content="noindex">
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
