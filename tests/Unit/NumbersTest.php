<?php

use App\Modules\Ai\Numbers;

test('numbers are found in digits and in words', function (string $text, array $numbers) {
    $found = Numbers::in($text);
    foreach ($numbers as $number) {
        expect($found)->toContain((float) $number);
    }
})->with([
    'digits' => ['আজ ৩৫০ বর্গফুট আর 12.5 cft', [350, 12.5]],
    'grouped digits' => ['মোট ১,২৫,০০০ ইট', [125000]],
    'people' => ['রাজমিস্ত্রি আটজন আর হেলপার বারোজন', [8, 12]],
    'hundreds in one word' => ['সাড়ে তিনশ ঘনফুট ঢালাই', [350]],
    'hundreds in two words' => ['দুই হাজার পাঁচশ ইট', [2500]],
    'a quarter less' => ['পৌনে দুই ঘণ্টা কাজ বন্ধ', [1.75]],
    'one and a half' => ['দেড় ঘণ্টা বৃষ্টি, আড়াই টন রড', [1.5, 2.5]],
    'either spelling of the letter' => ["ছ\u{09DF}জন", [6]],
    'two numbers side by side' => ['আট দশ জন', [8, 10]],
    'English' => ['twenty five bags and two hundred bricks', [25, 200]],
]);

test('a figure nobody said is not found', function (float|int $value, string $text) {
    expect(Numbers::mentioned($value, $text))->toBeFalse();
})->with([
    [9, 'রাজমিস্ত্রি আটজন'], [15, 'আজ পঞ্চাশ ব্যাগ সিমেন্ট এসেছে'], [1, 'আজ বৃষ্টিতে কাজ হয়নি'], [3, ''], [100, 'শেষ হয়েছে'],
]);

test('a translation that lost or changed a figure is noticed', function () {
    expect(Numbers::digits('৩য় তলায় ১২টি কলাম'))->toBe(Numbers::digits('12 columns on floor 3'))
        ->and(Numbers::digits('১২টি কলাম'))->not->toBe(Numbers::digits('21 columns'))
        ->and(Numbers::digits('১,২০০ ইট'))->toBe(Numbers::digits('1200 bricks'));
});
