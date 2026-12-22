<?php

namespace App\Modules\Reports;

use Carbon\CarbonImmutable;

/** Labels, dates and numbers of a report in its own language and digits. */
final readonly class Words
{
    private const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    private const DAYS = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];

    public function __construct(public string $language, private string $digits = 'en') {}

    /** @param array<string, string|int> $values */
    public function say(string $key, array $values = []): string
    {
        return $this->num((string) __("report.$key", $values, $this->language));
    }

    public function num(string|int|float|null $value): string
    {
        $bangla = $this->language === 'bn' && $this->digits === 'bn';

        return $bangla ? strtr((string) $value, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : strtr((string) $value, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
    }

    /** An amount with commas the way Bangladesh writes them: 1,20,000. Null is a dash, because nobody said it. */
    public function amount(int|float|null $value): string
    {
        if ($value === null) {
            return '—';
        }
        [$whole, $part] = explode('.', (string) $value) + [1 => ''];
        $whole = strlen($whole) > 3 ? preg_replace('/\B(?=(\d\d)+$)/', ',', substr($whole, 0, -3)).','.substr($whole, -3) : $whole;

        return $this->num($part === '' ? $whole : "$whole.$part");
    }

    public function unit(?string $unit): string
    {
        $key = "report.units.$unit";

        return $unit === null ? '' : (($text = __($key, [], $this->language)) === $key ? $this->num($unit) : (string) $text);
    }

    public function date(string $date, bool $weekday = false): string
    {
        $day = CarbonImmutable::parse($date);
        $text = $this->language === 'bn' ? $day->day.' '.self::MONTHS[$day->month - 1].' '.$day->year : $day->format('j F Y');

        return $this->num($weekday ? $text.', '.($this->language === 'bn' ? self::DAYS[$day->dayOfWeek] : $day->format('l')) : $text);
    }

    public function time(string $iso): string
    {
        $time = CarbonImmutable::parse($iso)->timezone('Asia/Dhaka');

        return $this->num($this->date($time->toDateString()).', '.$time->format('g:i').' '.($this->language === 'bn' ? $this->partOfDay($time->hour) : $time->format('A')));
    }

    private function partOfDay(int $hour): string
    {
        return match (true) {
            $hour < 4 => 'রাত', $hour < 6 => 'ভোর', $hour < 12 => 'সকাল', $hour < 15 => 'দুপুর', $hour < 18 => 'বিকেল', $hour < 20 => 'সন্ধ্যা', default => 'রাত',
        };
    }
}
