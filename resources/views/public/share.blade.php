@extends('public.layout')
@section('title', $report->file_name)
@php
    $bn = $words['bn'];
    $en = $words['en'];
    $daily = $report->daily_log_id !== null;
    $date = fn (string $day): string => $bn->date($day).' / '.$en->date($day);
    $kind = $daily ? 'title' : "title_{$report->report_type}";
@endphp
@section('body')
    <p class="text-soft">{{ $company }}</p>
    <h1 class="mt-1 text-2xl sm:text-3xl">{{ $bn->say($kind) }} <span class="block text-lg font-normal text-soft">{{ $en->say($kind) }}</span></h1>
    @include('public.facts', ['facts' => [
        ['প্রজেক্ট', 'Project', $project['name_bn'].' ('.$project['code'].')'],
        ['তারিখ', 'Date', $daily ? $date($report->from_date->toDateString()) : $bn->date($report->from_date->toDateString()).' – '.$bn->date($report->to_date->toDateString())],
        ['সংস্করণ', 'Revision', 'R'.$report->revision],
        ['ফাইল', 'File', $report->file_name],
    ]])
    <div class="mt-6 flex flex-wrap gap-3">
        <a class="inline-flex min-h-12 items-center rounded-[10px] bg-teal px-5 font-medium text-on-teal" href="{{ route('share.file', $token) }}">রিপোর্ট দেখুন / View PDF</a>
        <a class="inline-flex min-h-12 items-center rounded-[10px] border border-edge px-5 font-medium" href="{{ route('share.file', [$token, 'download' => 1]) }}">ডাউনলোড / Download</a>
    </div>

    <section class="mt-10 border-t border-line pt-6">
        <h2 class="text-xl">প্রাপ্তি স্বীকার করুন / Acknowledge receipt</h2>
        @if ($done)
            <p class="mt-3 font-medium text-good" role="status">ধন্যবাদ। আপনার প্রাপ্তি স্বীকার পাঠানো হয়েছে। / Thank you. Your receipt was sent.</p>
        @else
            <p class="mt-2 text-soft">নাম লিখে জানিয়ে দিন যে রিপোর্টটি পেয়েছেন। এটি রিপোর্টের অনুমোদন নয়। / Tell the company that you received this report. This is not an approval of its content.</p>
            <form class="mt-4 grid gap-4" method="post" action="{{ route('share.acknowledge', $token) }}">
                @csrf
                @foreach ([['name', 'আপনার নাম / Your name', 120, true], ['organisation', 'প্রতিষ্ঠান (না দিলেও চলবে) / Organisation (optional)', 160, false], ['note', 'মন্তব্য (না দিলেও চলবে) / Note (optional)', 500, false]] as [$name, $label, $most, $required])
                    <div>
                        <label class="mb-1 block font-medium" for="{{ $name }}">{{ $label }}</label>
                        <input class="field" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $most }}" value="{{ old($name) }}" @required($required) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                        @error($name)<p class="mt-1 text-stop" id="{{ $name }}-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <button class="min-h-12 justify-self-start rounded-[10px] border border-edge bg-sheet px-5 font-medium" type="submit">প্রাপ্তি স্বীকার / Confirm receipt</button>
            </form>
        @endif
        @if ($receipts->isNotEmpty())
            <h3 class="mt-8 font-medium">যাঁরা জানিয়েছেন / Confirmed by</h3>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($receipts as $receipt)
                    <li class="py-2">{{ $receipt->name }}@if ($receipt->organisation), {{ $receipt->organisation }}@endif <span class="text-soft">{{ $en->time($receipt->created_at->toIso8601String()) }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
