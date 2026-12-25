@extends('public.layout')
@section('title', $bn ? 'গোপনীয়তা' : 'Privacy')
@section('foot'){{ App\Support\Brand::name() }} · <a class="link" href="{{ route('privacy', ['lang' => $bn ? 'en' : 'bn']) }}">{{ $bn ? 'English' : 'বাংলা' }}</a>@endsection
@section('body')
    @php($digits = fn (int $number): string => $bn ? strtr((string) $number, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : (string) $number)
    <h1 class="text-2xl">{{ $bn ? App\Support\Brand::name().': গোপনীয়তা' : App\Support\Brand::name().': privacy' }}</h1>
    <p class="mt-3">{{ $bn ? 'এই পাতা ওয়েবসাইট আর ফোনের অ্যাপ, দুটোর জন্যই।' : 'This page is for the website and for the phone app.' }}</p>
    @foreach ($bn ? [
        'আমরা কী রাখি' => [
            'আপনার নাম আর ইমেইল, geckox.net-এর অ্যাকাউন্ট থেকে।',
            'আপনি যা দেন: ভয়েস রেকর্ডিং, ছবি, লেখা, আর তা থেকে তৈরি লগ ও রিপোর্ট।',
            'কোম্পানি ও প্রজেক্টের তথ্য, যা আপনি বা আপনার দল লেখেন। যেমন টাকার হিসাব, শ্রমিকের নাম ও হাজিরা, মালামাল, চুক্তি আর কাগজ।',
            'আপনার জায়গা (লোকেশন), শুধু যখন আপনি সাইটে আসা বা যাওয়ার বোতামে চাপেন, বা প্রজেক্টের জায়গা দেন। একবারই নেওয়া হয়, আর আপনি না-ও দিতে পারেন।',
            'ফোনের মডেল, অ্যাপের ভার্সন আর সাইন ইন করার সময়, যাতে আপনার ডিভাইসগুলো চেনা যায়।',
        ],
        'কী কাজে লাগে' => [
            'শুধু আপনার সাইট লগ তৈরি, দেখানো আর পাঠানোর জন্য। বিজ্ঞাপনের জন্য নয়।',
            'আমরা আপনার তথ্য বিক্রি করি না। আপনি কোথায় যান তা আমরা অনুসরণ করি না, আর অন্য কোনো কোম্পানির নজরদারির কোডও এতে নেই।',
        ],
        'AI' => [
            'আপনি রাজি হলে রেকর্ডিং, ছবি আর লেখা Google-এর Gemini-তে যায়, যাতে লগ লেখা যায়। Gemini কাজ না করলে রেকর্ডিং Soniox-এ যেতে পারে।',
            'রাজি না হলেও লগ হাতে লেখা যায়। সেটিংস থেকে যেকোনো সময় অনুমতি তুলে নেওয়া যায়।',
        ],
        'কে দেখতে পায়' => [
            'আপনার কোম্পানির যাঁরা ওই প্রজেক্টে আছেন, আর যাঁদের আপনি রিপোর্ট বা লিংক পাঠান।',
            'GeckoX সাপোর্ট আপনার লগ পড়তে পারে না, যদি না আপনি অল্প সময়ের জন্য অনুমতি দেন।',
        ],
        'কত দিন থাকে' => [
            'রেকর্ডিং '.$digits($days).' দিন পরে মুছে যায়। লেখা থাকে। যে রেকর্ডিং এখনো লেখা হয়নি, সেটি থেকে যায়।',
            'লগ, ছবি আর রিপোর্ট থাকে যত দিন আপনার কোম্পানি থাকে। ব্যাকআপ থাকে '.$digits($backup).' দিন।',
            'ফোনে রাখা সবকিছু সাইন আউট করলে মুছে যায়।',
        ],
        'ছবিতে মানুষ' => ['সাইটের ছবিতে মানুষ থাকতে পারে। তোলার আগে তাঁদের জানান। AI ছবি দেখে কাউকে চেনার চেষ্টা করে না।'],
        'আপনার অধিকার' => ['আপনার তথ্য দেখতে, ঠিক করতে আর মুছতে পারেন। কোম্পানির মালিক ওয়েবসাইটের সেটিংস থেকে সব তথ্য নামাতে পারেন।'],
    ] : [
        'What we keep' => [
            'Your name and email address, from your account at geckox.net.',
            'What you give: voice recordings, photos, text, and the logs and reports made from them.',
            'What you or your team write about the company and its projects, such as money, the names and attendance of workers, materials, contracts and papers.',
            'Your place (location), only when you press the button for arriving at a site or leaving it, or give the place of a project. It is taken once, and you may leave it out.',
            'The model of the phone, the version of the app and the time of signing in, so your devices can be recognised.',
        ],
        'What it is used for' => [
            'Only to make, show and send your site logs. Not for advertising.',
            'We do not sell your data. We do not follow where you go, and there is no tracking code of other companies.',
        ],
        'AI' => [
            'If you agree, recordings, photos and text go to Google Gemini, which helps to write the log. When Gemini does not work, recordings may go to Soniox.',
            'Without it you can still write logs by hand. You can withdraw your permission in the settings at any time.',
        ],
        'Who can see it' => [
            'The people of your company who are on that project, and those you send a report or a link to.',
            'GeckoX support cannot read your logs, unless you allow it for a short time.',
        ],
        'How long it is kept' => [
            "Recordings are deleted after $days days. The written words stay. A recording that was not written down yet is kept.",
            "Logs, photos and reports stay as long as your company does. Backups are kept for $backup days.",
            'Signing out deletes everything that was kept on the phone.',
        ],
        'People in photos' => ['Photos of a site may show people. Tell them before you take one. The AI does not try to recognise anybody.'],
        'Your rights' => ['You can see, correct and delete your data. The owner of a company can download everything in the settings of the website.'],
    ] as $title => $lines)
        <h2 class="mt-8 text-lg">{{ $title }}</h2>
        <ul class="mt-2 list-disc space-y-1 ps-5">
            @foreach ($lines as $line)<li>{{ $line }}</li>@endforeach
        </ul>
    @endforeach
    <p class="mt-8"><a class="link" href="{{ route('delete-account', ['lang' => $bn ? 'bn' : 'en']) }}">{{ $bn ? 'অ্যাকাউন্ট কীভাবে মুছবেন' : 'How to delete your account' }}</a></p>
    <p class="mt-2">{{ $bn ? 'প্রশ্ন থাকলে লিখুন:' : 'Questions:' }} <a class="link" href="mailto:{{ $support }}">{{ $support }}</a></p>
@endsection
