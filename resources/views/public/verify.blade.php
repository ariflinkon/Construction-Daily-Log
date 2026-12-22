@extends('public.layout')
@section('title', 'রিপোর্ট যাচাই')
@php
    $states = [
        'valid' => ['বৈধ / Valid', 'text-good', 'রিপোর্টটি আসল এবং এটিই সর্বশেষ সংস্করণ। / This report is genuine and the latest revision.'],
        'superseded' => ["নতুন সংস্করণ আছে / Superseded by R$newest", 'text-gap', 'রিপোর্টটি আসল, তবে এর পরে নতুন সংস্করণ অনুমোদিত হয়েছে। / This report is genuine, but a newer revision was approved later.'],
        'revoked' => ['বাতিল / Revoked', 'text-stop', 'কোম্পানি রিপোর্টটি বাতিল করেছে। এটি ব্যবহার করবেন না। / The company revoked this report. Do not rely on it.'],
    ];
    [$label, $colour, $meaning] = $states[$status];
    $kind = $type === 'daily' ? 'title' : "title_$type";
@endphp
@section('body')
    <p class="text-soft">রিপোর্ট যাচাই / Report check</p>
    <h1 class="mt-1 text-3xl {{ $colour }}">{{ $label }}</h1>
    <p class="mt-3">{{ $meaning }}</p>
    @include('public.facts', ['facts' => [
        ['কোম্পানি', 'Company', $company.($company_en !== null && $company_en !== $company ? " / $company_en" : '')],
        ['রিপোর্ট', 'Report', $words['bn']->say($kind).' / '.$words['en']->say($kind)],
        ['প্রজেক্ট কোড', 'Project code', $project_code],
        ['নম্বর', 'Number', $number],
        ['তারিখ', 'Date', $from === $to ? $words['bn']->date($from).' / '.$words['en']->date($from) : $words['en']->date($from).' – '.$words['en']->date($to)],
        ['সংস্করণ', 'Revision', "R$revision"],
        ['অনুমোদনের সময়', 'Approved', $approved_at === null ? null : $words['en']->time($approved_at->toIso8601String())],
    ]])
    <p class="mt-6 text-sm text-soft">হাতের কাগজের সঙ্গে উপরের তথ্য মিলিয়ে দেখুন। রিপোর্টের ভেতরের কিছু এখানে দেখানো হয় না। / Compare these facts with the paper you hold. Nothing from inside the report is shown here.</p>
@endsection
