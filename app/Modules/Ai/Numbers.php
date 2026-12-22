<?php

namespace App\Modules\Ai;

/**
 * Finds the numbers in what was said, in digits and in Bangla or English words.
 * A figure the AI wrote that is not among them is marked for a person to check.
 */
final class Numbers
{
    private const BANGLA = [
        'শূন্য' => 0, 'এক' => 1, 'দুই' => 2, 'তিন' => 3, 'চার' => 4, 'পাঁচ' => 5, 'ছয়' => 6, 'সাত' => 7, 'আট' => 8, 'নয়' => 9, 'দশ' => 10, 'এগারো' => 11, 'এগার' => 11, 'বারো' => 12, 'বার' => 12, 'তেরো' => 13, 'তের' => 13, 'চৌদ্দ' => 14,
        'পনেরো' => 15, 'পনের' => 15, 'ষোলো' => 16, 'ষোল' => 16, 'সতেরো' => 17, 'সতের' => 17, 'আঠারো' => 18, 'আঠার' => 18, 'উনিশ' => 19, 'বিশ' => 20, 'কুড়ি' => 20, 'একুশ' => 21, 'বাইশ' => 22, 'তেইশ' => 23, 'চব্বিশ' => 24, 'পঁচিশ' => 25, 'ছাব্বিশ' => 26,
        'সাতাশ' => 27, 'আটাশ' => 28, 'উনত্রিশ' => 29, 'ত্রিশ' => 30, 'তিরিশ' => 30, 'একত্রিশ' => 31, 'বত্রিশ' => 32, 'তেত্রিশ' => 33, 'চৌত্রিশ' => 34, 'পঁয়ত্রিশ' => 35, 'ছত্রিশ' => 36, 'সাঁইত্রিশ' => 37, 'আটত্রিশ' => 38, 'উনচল্লিশ' => 39, 'চল্লিশ' => 40,
        'একচল্লিশ' => 41, 'বিয়াল্লিশ' => 42, 'তেতাল্লিশ' => 43, 'চুয়াল্লিশ' => 44, 'পঁয়তাল্লিশ' => 45, 'ছেচল্লিশ' => 46, 'সাতচল্লিশ' => 47, 'আটচল্লিশ' => 48, 'উনপঞ্চাশ' => 49, 'পঞ্চাশ' => 50, 'একান্ন' => 51, 'বায়ান্ন' => 52, 'তিপ্পান্ন' => 53, 'চুয়ান্ন' => 54, 'পঞ্চান্ন' => 55,
        'ছাপ্পান্ন' => 56, 'সাতান্ন' => 57, 'আটান্ন' => 58, 'উনষাট' => 59, 'ষাট' => 60, 'একষট্টি' => 61, 'বাষট্টি' => 62, 'তেষট্টি' => 63, 'চৌষট্টি' => 64, 'পঁয়ষট্টি' => 65, 'ছেষট্টি' => 66, 'সাতষট্টি' => 67, 'আটষট্টি' => 68, 'উনসত্তর' => 69, 'সত্তর' => 70, 'একাত্তর' => 71,
        'বাহাত্তর' => 72, 'তিয়াত্তর' => 73, 'চুয়াত্তর' => 74, 'পঁচাত্তর' => 75, 'ছিয়াত্তর' => 76, 'সাতাত্তর' => 77, 'আটাত্তর' => 78, 'উনআশি' => 79, 'আশি' => 80, 'একাশি' => 81, 'বিরাশি' => 82, 'তিরাশি' => 83, 'চুরাশি' => 84, 'পঁচাশি' => 85, 'ছিয়াশি' => 86, 'সাতাশি' => 87,
        'আটাশি' => 88, 'উননব্বই' => 89, 'নব্বই' => 90, 'একানব্বই' => 91, 'বিরানব্বই' => 92, 'তিরানব্বই' => 93, 'চুরানব্বই' => 94, 'পঁচানব্বই' => 95, 'ছিয়ানব্বই' => 96, 'সাতানব্বই' => 97, 'আটানব্বই' => 98, 'নিরানব্বই' => 99, 'দেড়' => 1.5, 'আড়াই' => 2.5,
    ];

    private const ENGLISH = [
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17,
        'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90, 'half' => 0.5,
    ];

    private const TIMES = ['ডজন' => 12, 'শ' => 100, 'শো' => 100, 'শত' => 100, 'হাজার' => 1000, 'লাখ' => 100000, 'লক্ষ' => 100000, 'dozen' => 12, 'hundred' => 100, 'thousand' => 1000, 'lakh' => 100000];

    /** Before a number or a hundred: a half more, a quarter less, a quarter more. */
    private const SHIFTS = ['সাড়ে' => 0.5, 'পৌনে' => -0.25, 'সোয়া' => 0.25];

    /** Endings that count or point, as in "আটজন" and "পঞ্চাশটা". */
    private const ENDINGS = '(?:জনের|জনকে|জন|টার|টা|টি|টির|খানা|খান|বার)?';

    /** @return list<float> every value that can be read from the text */
    public static function in(string $text): array
    {
        // Three letters have two spellings in Unicode. The tables above use the one with a separate dot.
        $text = str_replace(["\u{09DF}", "\u{09DC}", "\u{09DD}"], ["\u{09AF}\u{09BC}", "\u{09A1}\u{09BC}", "\u{09A2}\u{09BC}"], mb_strtolower($text));
        $text = strtr($text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $text = (string) preg_replace('/(?<=\d),(?=\d)/', '', $text);
        $found = [];
        $total = 0.0;
        $current = null;
        $shift = 0.0;
        $close = function () use (&$found, &$total, &$current, &$shift): void {
            if ($current !== null || $total > 0) {
                $found[] = $total + ($current ?? 0) + ($current !== null ? $shift : 0);
            }
            [$total, $current, $shift] = [0.0, null, 0.0];
        };
        preg_match_all('/\d+(?:\.\d+)?|[\p{L}\p{M}]+|[.,;:।\n]/u', $text, $words);
        foreach ($words[0] as $word) {
            $value = self::value($word);
            $times = self::TIMES[$word] ?? null;
            if (isset(self::SHIFTS[$word])) {
                $close();
                $shift = self::SHIFTS[$word];
            } elseif ($value !== null) {
                // "twenty five" is one number, "আট দশ" is two.
                if ($current !== null && ! ($current >= 20 && $current < 100 && fmod($current, 10) === 0.0 && $value > 0 && $value < 10 && isset(self::ENGLISH[$word]))) {
                    $found[] = $total + $current + $shift;
                    [$current, $shift] = [null, 0.0];
                }
                $current = ($current ?? 0) + $value;
                if (ctype_digit($word[0])) {
                    $found[] = $value;
                }
            } elseif ($times !== null || preg_match('/^(.+?)(শ|শো|শত)'.self::ENDINGS.'$/u', $word, $joined) && self::value($joined[1]) !== null) {
                if ($times === null) {
                    if ($current !== null) {
                        $total += $current;
                    }
                    [$current, $times] = [(float) self::value($joined[1]), 100];
                }
                $current = (($current ?? 1) + $shift) * $times;
                $shift = 0.0;
                if ($times >= 1000) {
                    [$total, $current] = [$total + $current, null];
                } else {
                    $found[] = $total + $current;
                    [$total, $current] = [$total + $current, null];
                }
            } elseif ($word !== 'and' && $word !== 'of') {
                $close();
            }
        }
        $close();

        return array_values(array_unique($found));
    }

    public static function mentioned(float|int $value, string $text): bool
    {
        foreach (self::in($text) as $found) {
            if (abs($found - $value) < 0.001) {
                return true;
            }
        }

        return false;
    }

    /** The digits of a text in order, to see that a translation kept them. */
    public static function digits(string $text): string
    {
        preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', strtr($text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)))), $all);
        sort($all[0]);

        return implode(' ', $all[0]);
    }

    private static function value(string $word): ?float
    {
        if (is_numeric($word)) {
            return (float) $word;
        }
        $value = self::BANGLA[$word] ?? self::ENGLISH[$word] ?? null;
        if ($value === null && preg_match('/^(.+?)(?:জনের|জনকে|জন|টার|টা|টি|টির|খানা|খান)$/u', $word, $match)) {
            $value = self::BANGLA[$match[1]] ?? null;
        }

        return $value === null ? null : (float) $value;
    }
}
