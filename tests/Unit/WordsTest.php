<?php

/* The page and the PDF must call the same thing by the same name, and neither may have a key that the other language lacks. */

/** @return array<string, string> */
function pageWords(string $locale): array
{
    preg_match_all("/^\\s+'([^']+)':\\s*(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\"),?$/m", (string) file_get_contents(base_path("resources/js/lang/$locale.ts")), $found, PREG_SET_ORDER);

    return array_combine(array_column($found, 1), array_map(fn (array $one): string => stripslashes($one[2] !== '' ? $one[2] : $one[3] ?? ''), $found));
}

test('the page uses the words of the PDF', function (string $locale) {
    $words = pageWords($locale);
    expect(count($words))->toBeGreaterThan(400);
    $same = 0;
    foreach (['shifts', 'weathers', 'no_work_reasons', 'sections', 'fields', 'work_status', 'condition', 'issue_type', 'safety_type', 'units'] as $group) {
        foreach (__("report.$group", [], $locale) as $key => $word) {
            expect($words["$group.$key"] ?? null)->toBe($word, "$locale $group.$key");
            $same++;
        }
    }
    expect($same)->toBeGreaterThan(70);
})->with(['bn', 'en']);

test('both languages of the server have the same keys', function () {
    foreach (glob(lang_path('en/*.php')) as $file) {
        $name = basename($file, '.php');
        expect(array_keys(Arr::dot(require $file)))->toEqualCanonicalizing(array_keys(Arr::dot(require lang_path("bn/$name.php"))), $name);
    }
});
