<?php

namespace App\Modules\System;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Tells the administrator that something needs a person. The same thing at most once a day. */
final class Alarm
{
    public function raise(string $name, string $text): void
    {
        $day = now('Asia/Dhaka')->toDateString();
        if (! Cache::add("alarm:$name:$day", true, now()->addDay())) {
            return;
        }
        logger()->error("Alarm $name: $text");
        Cache::put('alarms', array_slice([['name' => $name, 'text' => $text, 'at' => now()->toIso8601ZuluString()], ...Cache::get('alarms', [])], 0, 20), now()->addWeek());
        rescue(fn () => Mail::raw($text."\n\n".rtrim((string) config('sitelog.site.url'), '/').'/panel', fn (Message $message) => $message->to(config('sitelog.support_email'))->subject("Construction Management: $name")));
    }
}
