<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>@yield('title') · {{ App\Support\Brand::name() }}</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        @vite('resources/css/app.css')
    </head>
    <body>
        <main class="mx-auto w-full max-w-2xl px-4 py-8 sm:py-14">
            @yield('body')
            <p class="mt-10 border-t border-line pt-4 text-sm text-soft">@section('foot'){{ App\Support\Brand::name() }} · <a class="link" href="{{ App\Modules\Site\MainSite::url() }}">geckox.net</a>@show</p>
        </main>
    </body>
</html>
