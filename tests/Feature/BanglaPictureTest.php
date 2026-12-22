<?php

use App\Modules\Reports\Pdf;
use Mpdf\Output\Destination;

/** The pages of a PDF as pictures. @return list<GdImage> */
function pictures(string $pdf, int $dpi = 150): array
{
    $folder = sys_get_temp_dir().'/pdf-'.bin2hex(random_bytes(6));
    mkdir($folder);
    file_put_contents("$folder/in.pdf", $pdf);
    exec("pdftoppm -r $dpi -png ".escapeshellarg("$folder/in.pdf").' '.escapeshellarg("$folder/page").' 2>&1', $said, $code);
    expect($code)->toBe(0, implode("\n", $said));
    $pages = array_map(imagecreatefrompng(...), glob("$folder/page*.png"));
    array_map(unlink(...), glob("$folder/*"));
    rmdir($folder);

    return $pages;
}

/** Where the ink of a cell is, from its own top left corner. @return array{array<int, true>, int, int} */
function ink(GdImage $picture, int $left, int $top, int $width, int $height): array
{
    $dots = [];
    [$x0, $y0, $x1, $y1] = [PHP_INT_MAX, PHP_INT_MAX, 0, 0];
    for ($y = $top; $y < min($top + $height, imagesy($picture)); $y++) {
        for ($x = $left; $x < min($left + $width, imagesx($picture)); $x++) {
            if ((imagecolorat($picture, $x, $y) & 0xFF) < 128) {
                $dots[] = [$x, $y];
                [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
            }
        }
    }
    $map = [];
    foreach ($dots as [$x, $y]) {
        $map[($y - $y0) * 4096 + $x - $x0] = true;
    }

    return [$map, $x1 - $x0, $y1 - $y0];
}

/** The part of the ink of one picture that has ink of the other within a dot or two. */
function covered(array $one, array $other): float
{
    $found = 0;
    foreach ($one as $at => $_) {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                if (isset($other[$at + $dy * 4096 + $dx])) {
                    $found++;

                    continue 3;
                }
            }
        }
    }

    return $found / max(1, count($one));
}

it('draws Bangla with the same shapes as Chrome', function (string $kind, int $weight): void {
    $words = json_decode(file_get_contents(base_path('tests/Fixtures/bangla/words.json')), true)[$kind];
    [$columns, $line] = $kind === 'conjuncts' ? [4, 12] : [1, 9];
    $pdf = Pdf::engine();
    $place = fn (int $n): array => [15 + ($n % $columns) * (180 / $columns), 12 + intdiv($n, $columns) * $line];
    foreach ($words as $n => $word) {
        [$left, $top] = $place($n);
        $pdf->WriteFixedPosHTML(Pdf::shaped('<div style="font-size:14pt;line-height:1.5;color:#000;font-weight:'.($weight === 700 ? 'bold' : 'normal')."\">$word</div>"), $left, $top, 190, $line + 4);
    }
    $page = pictures($pdf->Output('', Destination::STRING_RETURN))[0];
    $chrome = imagecreatefrompng(base_path("tests/Fixtures/bangla/$kind-$weight.png"));
    imagepalettetotruecolor($page);
    imagepalettetotruecolor($chrome);
    $dots = fn (float $mm): int => (int) round($mm / 25.4 * 150);
    $wrong = [];
    foreach ($words as $n => $word) {
        [$left, $top] = $place($n);
        $cell = [$dots($left) - 4, $dots($top) - 6, $dots(180 / $columns) - 2, $dots($line) - 1];
        [$a, $aw, $ah] = ink($page, ...$cell);
        [$b, $bw, $bh] = ink($chrome, ...$cell);
        // Both draw to whole dots. A wide line may be a dot off every few letters, and the hook of কর্মী ends 5 dots apart.
        $same = min(covered($a, $b), covered($b, $a));
        if (count($a) < 50 || abs($aw - $bw) > 5 + $bw / 250 || abs($ah - $bh) > 2 || $same < ($kind === 'conjuncts' ? 0.96 : 0.9)) {
            $wrong[$word] = sprintf('%.3f, %dx%d against %dx%d', $same, $aw, $ah, $bw, $bh);
        }
    }
    expect(count($words))->toBeGreaterThanOrEqual($kind === 'conjuncts' ? 60 : 30)->and($wrong)->toBe([]);
})->with([['conjuncts', 400], ['conjuncts', 700], ['sentences', 400], ['sentences', 700]]);

it('would notice a letter drawn wrong', function (): void {
    // Two words that differ only in a joined letter must not pass for each other.
    $draw = function (string $word): array {
        $pdf = Pdf::engine();
        $pdf->WriteFixedPosHTML("<div style=\"font-size:14pt\">$word</div>", 15, 12, 100, 16);
        $page = pictures($pdf->Output('', Destination::STRING_RETURN))[0];
        imagepalettetotruecolor($page);

        return ink($page, 60, 60, 500, 90)[0];
    };
    [$a, $b] = [$draw('মিস্ত্রি'), $draw('মিস্‌ত্রি')];
    expect(min(covered($a, $b), covered($b, $a)))->toBeLessThan(0.9);
});
