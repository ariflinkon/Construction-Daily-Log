<?php

namespace App\Modules\Records;

/** An amount of money in words, for bills and vouchers. */
final class Taka
{
    private const BANGLA = ['শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়', 'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ', 'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ', 'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ', 'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ', 'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট', 'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর', 'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি', 'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'ঊননব্বই', 'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই'];

    private const ONES = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = [2 => 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    private const NAMES = ['bn' => ['কোটি', 'লাখ', 'হাজার', 'শ'], 'en' => ['Crore', 'Lakh', 'Thousand', 'Hundred']];

    public static function words(int|float $amount, string $language): string
    {
        $paisa = (int) round(abs($amount) * 100);
        [$taka, $rest] = [intdiv($paisa, 100), $paisa % 100];
        $minus = $amount < 0 ? ($language === 'bn' ? 'ঋণাত্মক ' : 'Minus ') : '';

        return $language === 'bn'
            ? $minus.self::number($taka, 'bn').' টাকা'.($rest > 0 ? ' '.self::BANGLA[$rest].' পয়সা' : '').' মাত্র'
            : $minus.'Taka '.self::number($taka, 'en').($rest > 0 ? ' and '.self::small($rest).' Paisa' : '').' Only';
    }

    private static function number(int $number, string $language): string
    {
        $small = $language === 'bn' ? fn (int $n): string => self::BANGLA[$n] : self::small(...);
        if ($number < 100) {
            return $small($number);
        }
        $names = self::NAMES[$language];
        $space = $language === 'bn' ? '' : ' ';
        $parts = [];
        if ($number >= 10_000_000) {
            $parts[] = self::number(intdiv($number, 10_000_000), $language).' '.$names[0];
            $number %= 10_000_000;
        }
        foreach ([[100_000, $names[1], ' '], [1000, $names[2], ' '], [100, $names[3], $space]] as [$size, $name, $gap]) {
            if ($number >= $size) {
                $parts[] = $small(intdiv($number, $size)).$gap.$name;
                $number %= $size;
            }
        }
        if ($number > 0) {
            $parts[] = $small($number);
        }

        return implode(' ', $parts);
    }

    private static function small(int $number): string
    {
        return $number < 20 ? self::ONES[$number] : self::TENS[intdiv($number, 10)].($number % 10 === 0 ? '' : '-'.self::ONES[$number % 10]);
    }
}
