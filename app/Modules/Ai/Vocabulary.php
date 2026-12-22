<?php

namespace App\Modules\Ai;

/** Words of a Bangladeshi building site. This is the only list; every prompt reads it. */
final class Vocabulary
{
    public const WORDS = [
        'ঢালাই' => 'casting, concreting', 'শাটারিং' => 'formwork', 'সেন্টারিং' => 'centering, propping', 'রড বাঁধাই' => 'rebar binding', 'রড' => 'rebar, size in mm (মিমি, সুতা)', 'রিং / স্টিরাপ' => 'stirrup',
        'গাঁথুনি' => 'brickwork', 'প্লাস্টার' => 'plaster', 'কিউরিং' => 'curing', 'পাইলিং' => 'piling', 'লিন্টেল' => 'lintel', 'গ্রেড বিম' => 'grade beam', 'কলাম' => 'column', 'ছাদ / স্ল্যাব' => 'slab', 'মাটি কাটা' => 'excavation',
        'মিস্ত্রি / রাজমিস্ত্রি' => 'mason', 'রড মিস্ত্রি' => 'bar bender', 'কাঠমিস্ত্রি / শাটার মিস্ত্রি' => 'formwork carpenter', 'হেলপার / জোগালি / লেবার' => 'helper', 'ফোরম্যান' => 'foreman', 'হাজিরা' => 'attendance, head count',
        'খোয়া' => 'brick chips', 'পাথর / স্টোন চিপস' => 'stone chips', 'সিলেকশন বালু' => 'Sylhet or coarse sand', 'ভিটি বালু' => 'filling sand', 'সিমেন্ট' => 'cement', 'ইট' => 'brick', 'ভাইব্রেটর' => 'vibrator', 'মিক্সার মেশিন' => 'concrete mixer', 'এক্সকাভেটর / ভেকু' => 'excavator',
    ];

    /** Spoken unit => how it is written in the log. */
    public const UNITS = [
        'cft' => ['ঘনফুট', 'সিএফটি', 'cft', 'cubic feet', 'cubic foot'], 'sft' => ['বর্গফুট', 'স্কয়ার ফিট', 'এসএফটি', 'sft', 'square feet', 'sq ft'], 'rft' => ['রানিং ফুট', 'আরএফটি', 'rft', 'running feet'],
        'bag' => ['ব্যাগ', 'বস্তা', 'bag', 'bags'], 'ton' => ['টন', 'ton', 'tons', 'tonne'], 'kg' => ['কেজি', 'kg', 'kilo'], 'truck' => ['ট্রাক', 'truck', 'trucks'], 'trip' => ['গাড়ি', 'ট্রিপ', 'trip', 'trips'],
        'pcs' => ['টা', 'টি', 'পিস', 'pcs', 'pieces', 'nos'], 'm' => ['মিটার', 'meter', 'metre'], 'm3' => ['ঘনমিটার', 'cum', 'cubic metre', 'cubic meter'], 'm2' => ['বর্গমিটার', 'sqm', 'square metre', 'square meter'], 'litre' => ['লিটার', 'litre', 'liter'],
    ];

    /** One spelling per unit, so a month of materials adds up. An unknown unit stays as it was said. */
    public static function unit(?string $unit): ?string
    {
        if ($unit === null) {
            return null;
        }
        $plain = mb_strtolower(trim($unit, " .\t"));
        foreach (self::UNITS as $code => $names) {
            if ($plain === $code || in_array($plain, $names, true)) {
                return $code;
            }
        }

        return $unit;
    }

    public static function forPrompt(): string
    {
        return 'Words of the trade: '.implode('; ', array_map(fn (string $word, string $meaning): string => "$word = $meaning", array_keys(self::WORDS), self::WORDS))
            .".\nUnits: ".implode('; ', array_map(fn (string $code, array $names): string => "$code = ".implode(', ', $names), array_keys(self::UNITS), self::UNITS)).'.';
    }
}
