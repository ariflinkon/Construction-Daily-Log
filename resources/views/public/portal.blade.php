@extends('public.layout')
@php
    $project = $portal->project;
    $name = app()->getLocale() === 'en' ? $project->name_en ?? $project->name_bn : $project->name_bn;
    $money = fn ($sum): string => '৳ '.App\Modules\Reports\Sheets::money($words, $sum);
    $bar = fn ($percent): string => min(100, max(0, (float) $percent)).'%';
@endphp
@section('title', $name)
@section('body')
    <p class="text-soft">{{ $company }}</p>
    <h1 class="mt-1 text-2xl sm:text-3xl">{{ $name }}</h1>
    <p class="mt-1 text-soft">{{ $project->code }}@if ($project->location) · {{ $project->location }}@endif</p>

    @if ($requests !== null && $requests->isNotEmpty())
        <section class="mt-8" id="requests">
            <h2 class="text-xl">{{ __('portal.requests') }}</h2>
            @if (session('answered'))<p class="mt-2 font-medium text-good" role="status">{{ __('portal.thanks') }}</p>@endif
            @error('name')<p class="mt-2 text-stop">{{ $message }}</p>@enderror
            @foreach ($requests as $one)
                <article class="sheet mt-3 p-4">
                    <h3 class="font-medium">{{ $one->data['name'] }}</h3>
                    <p class="mt-1 whitespace-pre-line">{{ $one->data['question'] }}</p>
                    @foreach ($one->files as $file)
                        <p class="mt-2"><a class="link" href="{{ route('portal.request.file', [$token, $one->id, $file->id]) }}">{{ $file->name }}</a></p>
                    @endforeach
                    @if ($one->status === 'sent')
                        <form class="mt-4 grid gap-3" method="post" action="{{ route('portal.answer', [$token, $one->id]) }}">
                            @csrf
                            <label class="block"><span class="mb-1 block font-medium">{{ __('portal.name') }}</span><input class="field" name="name" maxlength="120" required></label>
                            <label class="block"><span class="mb-1 block font-medium">{{ __('portal.note') }}</span><input class="field" name="note" maxlength="500"></label>
                            <div class="flex flex-wrap gap-3">
                                <button class="min-h-12 rounded-[10px] bg-teal px-5 font-medium text-on-teal" name="status" value="accepted" type="submit">{{ __('portal.accept') }}</button>
                                <button class="min-h-12 rounded-[10px] border border-edge bg-sheet px-5 font-medium" name="status" value="refused" type="submit">{{ __('portal.refuse') }}</button>
                            </div>
                        </form>
                    @else
                        <p @class(['mt-3 font-medium', 'text-good' => $one->status === 'accepted', 'text-stop' => $one->status !== 'accepted'])>{{ App\Modules\Records\Kinds::status($one->status) }} · {{ $one->data['answered_by'] ?? '' }} · {{ $words->num($one->data['answered_on'] ?? '') }}</p>
                        @if ($one->data['answer'] ?? null)<p class="mt-1 text-soft">{{ $one->data['answer'] }}</p>@endif
                    @endif
                </article>
            @endforeach
        </section>
    @endif

    @if ($progress !== null)
        <section class="mt-8">
            <h2 class="text-xl">{{ __('portal.progress') }}</h2>
            @if ($progress['done'] !== null)
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $words->amount($progress['done']) }}%</p>
                <div class="mt-2 h-3 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-teal" style="width: {{ $bar($progress['done']) }}"></div></div>
                @if ($progress['planned'] !== null)<p class="mt-2 text-soft">{{ __('portal.planned', ['n' => $words->amount($progress['planned'])]) }}</p>@endif
            @else
                <p class="mt-2 text-soft">{{ __('portal.no_progress') }}</p>
            @endif
            @if ($progress['dates'][1])<p class="mt-1 text-soft">{{ __('portal.ends', ['date' => $words->date($progress['dates'][1])]) }}</p>@endif
            @if ($progress['milestones']->isNotEmpty())
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($progress['milestones'] as $one)
                        <li class="flex justify-between gap-3 py-2"><span>{{ $one->title }}</span><span @class(['shrink-0', 'font-medium text-good' => $one->status === 'reached', 'text-soft' => $one->status !== 'reached'])>{{ $one->status === 'reached' ? '✓ ' : '' }}{{ $words->date($one->data['reached_on'] ?? $one->data['date']) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($bills !== null && $bills !== [])
        <section class="mt-8">
            <h2 class="text-xl">{{ __('portal.bills') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($bills as $one)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 py-3">
                        <a class="link" href="{{ route('portal.bill', [$token, $one['id']]) }}">{{ $one['title'] }} {{ $one['number'] }}</a>
                        <span class="tabular-nums">{{ $money($one['amount']) }}</span>
                        <span class="w-full text-sm text-soft">{{ $words->date($one['date']) }} · {{ $one['left'] > 0 ? __('portal.left', ['sum' => $money($one['left'])]) : __('portal.paid') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($reports !== null && $reports->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-xl">{{ __('portal.reports') }}</h2>
            <ul class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach ($reports as $log)
                    <li><a class="sheet flex min-h-12 items-center justify-center px-3 text-center" href="{{ route('portal.report', [$token, $log->id]) }}">{{ $words->date($log->log_date->toDateString()) }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($photos !== null && $photos->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-xl">{{ __('portal.photos') }}</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach ($photos as $photo)
                    @php($caption = App\Modules\Companies\Portals::caption($photo))
                    <a class="block" href="{{ route('portal.photo', [$token, $photo->id]) }}">
                        <img class="aspect-4/3 w-full rounded-[10px] bg-line object-cover" loading="lazy" src="{{ route('portal.photo', [$token, $photo->id, 'size' => 'thumb']) }}" alt="{{ $caption['text'] }}">
                        <span class="mt-1 block text-sm text-soft">{{ $words->date(substr($caption['date'], 0, 10)) }}@if ($caption['text']) · {{ $caption['text'] }}@endif</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @include('public.portal-language')
@endsection
