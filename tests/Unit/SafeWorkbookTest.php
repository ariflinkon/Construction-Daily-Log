<?php

use App\Modules\Records\SafeWorkbook;

/** @param array<string, string> $entries */
function workbook(array $entries): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

it('lets an ordinary workbook through, pictures and long cells too', function () {
    $sheet = '<?xml version="1.0"?><worksheet><c><v>'.str_repeat('ক', 32_767).'</v></c>'.str_repeat('<row r="1"><c r="A1"/></row>', 40_000).'</worksheet>';
    expect(SafeWorkbook::check(workbook(['xl/worksheets/sheet1.xml' => $sheet, 'xl/media/image1.png' => "\x89PNG".str_repeat("\0", 900_000)])))->toBeTrue();
});

it('refuses a workbook that would fill the memory', function (string $content) {
    expect(SafeWorkbook::check(workbook(['xl/worksheets/sheet1.xml' => $content])))->toBeFalse();
})->with([
    'one long attribute' => fn () => '<worksheet><row r="'.str_repeat('1', 2_000_000).'"/></worksheet>',
    'an attribute with ">" in it' => fn () => '<worksheet a="'.str_repeat('>x', 1_000_000).'"/>',
    'many attributes' => fn () => '<worksheet '.implode(' ', array_map(fn (int $n): string => "a$n=\"1\"", range(1, 60_000))).'/>',
    'two bytes a letter' => fn () => "\xFF\xFE".mb_convert_encoding('<worksheet a="'.str_repeat('1', 400_000).'"/>', 'UTF-16LE'),
    'spaces first' => fn () => str_repeat(' ', 600_000).'<worksheet/>',
    'far too much of everything' => fn () => '<worksheet>'.str_repeat('<row r="1"/>', 7_000_000).'</worksheet>',
]);

it('refuses what is no workbook', function () {
    file_put_contents($path = tempnam(sys_get_temp_dir(), 'xlsx'), "PK\x03\x04 and nothing more");
    expect(SafeWorkbook::check($path))->toBeFalse();
});
