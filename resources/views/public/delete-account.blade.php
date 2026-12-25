@extends('public.layout')
@section('title', $bn ? 'অ্যাকাউন্ট মুছুন' : 'Delete your account')
@section('foot'){{ App\Support\Brand::name() }} · <a class="link" href="{{ route('delete-account', ['lang' => $bn ? 'en' : 'bn']) }}">{{ $bn ? 'English' : 'বাংলা' }}</a>@endsection
@section('body')
    <h1 class="text-2xl">{{ $bn ? App\Support\Brand::name().': অ্যাকাউন্ট মুছুন' : App\Support\Brand::name().': delete your account' }}</h1>
    <h2 class="mt-6 text-lg">{{ $bn ? 'যেভাবে মুছবেন' : 'How to do it' }}</h2>
    <ol class="mt-2 list-decimal space-y-1 ps-5">
        @if ($bn)
            <li>অ্যাপে: আরও, তারপর সেটিংস, তারপর “আমার অ্যাকাউন্ট মুছুন”।</li>
            <li>ওয়েবসাইটে: <a class="link" href="{{ route('settings') }}">সেটিংস</a>, তারপর “আমার অ্যাকাউন্ট মুছুন”।</li>
            <li>সাইন ইন করতে না পারলে অ্যাকাউন্টের ইমেইল থেকে <a class="link" href="mailto:{{ $support }}">{{ $support }}</a> ঠিকানায় লিখুন।</li>
        @else
            <li>In the app: More, then Settings, then “Delete my account”.</li>
            <li>On the website: <a class="link" href="{{ route('settings') }}">Settings</a>, then “Delete my account”.</li>
            <li>If you cannot sign in, write to <a class="link" href="mailto:{{ $support }}">{{ $support }}</a> from the email address of the account.</li>
        @endif
    </ol>
    <h2 class="mt-8 text-lg">{{ $bn ? 'কী হয়' : 'What happens' }}</h2>
    <ul class="mt-2 list-disc space-y-1 ps-5">
        @foreach ($bn ? [
            '৩০ দিন পরে আপনার নাম, ইমেইল, ডিভাইস আর নোটিফিকেশন মুছে যায়। এর মধ্যে মত বদলালে একই জায়গা থেকে থামানো যায়।',
            'আপনি কোম্পানির মালিক হলে কোম্পানির সব প্রজেক্ট, লগ, ছবি, রেকর্ডিং আর রিপোর্টও মুছে যায়।',
            'অন্যের কোম্পানিতে কাজ করলে, সেখানে লেখা লগ আর অনুমোদিত রিপোর্ট ওই কোম্পানির কাছে থেকে যায়।',
            'geckox.net-এর অ্যাকাউন্টও আমরা মুছে দিই। কেনাকাটার হিসাব আইন অনুযায়ী যত দিন রাখতে হয়, তত দিন থাকে।',
        ] : [
            'After 30 days your name, email address, devices and notifications are deleted. Until then you can stop it in the same place.',
            'If you own the company, all its projects, logs, photos, recordings and reports are deleted too.',
            'If you work for the company of somebody else, the logs you wrote and the approved reports stay with that company.',
            'We also delete your account at geckox.net. Records of purchases are kept for as long as the law asks.',
        ] as $line)<li>{{ $line }}</li>@endforeach
        <li>{{ $bn ? 'ব্যাকআপ থেকে মুছতে আরও '.strtr((string) $backup, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']).' দিন লাগে।' : "Backups are gone $backup days later." }}</li>
    </ul>
@endsection
