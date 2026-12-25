<?php

namespace App\Modules\Reports;

use App\Models\Report;
use App\Support\Brand;
use App\Support\Files;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Draws a report with mPDF. Hind Siliguri with every OpenType feature on is the one setting that shapes
 * Bangla like a browser (section 8.6 of the master prompt). Do not change the font without the picture tests.
 */
final class Pdf
{
    private const STAMP_FONT = 'fonts/HindSiliguri-Bold.ttf';

    public function __construct(private Files $files) {}

    /**
     * @param  array<string, mixed>  $content
     * @return array{string, int} the file and its number of pages
     */
    public function draw(Report $report, array $content): array
    {
        $brand = $content['brand'];
        $words = new Words($report->language, $brand['report_digits']);
        $pdf = self::engine();
        $photos = [];
        $temporary = [];
        foreach ($content['photos'] as $photo) {
            $path = $this->files->disk()->exists($photo['path']) ? $this->files->local($photo['path']) : null;
            if ($path !== null && $brand['photo_date_stamp'] && $photo['taken_at'] !== null) {
                $temporary[] = $path = $this->stamp($path, $photo['taken_at']);
            }
            $photos[] = $photo + ['file' => $path];
        }
        $image = fn (?string $path): ?string => $path !== null && $this->files->disk()->exists($path) ? $this->files->local($path) : null;
        $name = ($report->language === 'bn' ? $brand['name_bn'] ?? $brand['name_en'] : $brand['name_en'] ?? $brand['name_bn']) ?? $brand['name'];
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $brand['color']) ? $brand['color'] : '#2A4E45';
        $view = [
            'report' => $report, 'content' => $content, 'words' => $words, 'brand' => $brand, 'photos' => $photos, 'color' => $color, 'image' => $image,
            'company' => $name, 'address' => $report->language === 'bn' ? $brand['address_bn'] ?? $brand['address_en'] : $brand['address_en'] ?? $brand['address_bn'],
            'logo' => $image($brand['logo_path']), 'verify' => $report->draft ? null : route('verify', $report->verification_hash),
            'number' => $report->daily_log_id === null ? null : $content['project']['code'].'-'.str_pad((string) $content['log']['number'], 3, '0', STR_PAD_LEFT),
        ];
        try {
            $pdf->SetTitle($report->file_name);
            $pdf->SetAuthor($name);
            $pdf->SetCreator(Brand::name('en'));
            if ($report->draft) {
                $pdf->SetWatermarkText('খসড়া / DRAFT', 0.1);
                $pdf->watermark_font = 'hindsiliguri';
                $pdf->showWatermarkText = true;
            }
            $pdf->WriteHTML(view('pdf.style', ['color' => $color])->render(), HTMLParserMode::HEADER_CSS);
            $pdf->defaultPageNumStyle = $report->language === 'bn' && $brand['report_digits'] === 'bn' ? 'bengali' : '1';
            $pdf->SetHTMLFooter(self::shaped(view('pdf.footer', $view)->render()));
            $pdf->WriteHTML(self::shaped(view($report->report_type === 'daily' ? 'pdf.daily' : 'pdf.summary', $view)->render()), HTMLParserMode::HTML_BODY);
            $pages = $pdf->page;

            return [$pdf->Output('', Destination::STRING_RETURN), $pages];
        } finally {
            File::delete($temporary);
        }
    }

    public static function engine(bool $wide = false): Mpdf
    {
        $folder = storage_path('app/mpdf');
        File::ensureDirectoryExists($folder, 0700);
        // mPDF refuses a page that is longer than this, and a year of vouchers is.
        ini_set('pcre.backtrack_limit', (string) max(10_000_000, (int) ini_get('pcre.backtrack_limit')));

        // Only our own font is loaded. The current Noto Bengali files stop mPDF.
        return new Mpdf([
            'tempDir' => $folder, 'fontDir' => [...(new ConfigVariables)->getDefaults()['fontDir'], resource_path('fonts')],
            'fontdata' => ['hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF]],
            'default_font' => 'hindsiliguri', 'default_font_size' => 9.5, 'mode' => 'utf-8', 'format' => $wide ? 'A4-L' : 'A4',
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 13, 'margin_bottom' => 24, 'margin_footer' => 7,
            'autoScriptToLang' => false, 'autoLangToFont' => false, 'shrink_tables_to_fit' => 1, 'img_dpi' => 150,
        ]);
    }

    /**
     * mPDF loses the ya-phala after ক্ষ and জ্ঞ (লক্ষ্য, সাক্ষ্য). A joiner before it gives the right shape.
     */
    public static function shaped(string $html): string
    {
        return str_replace(["ক\u{09CD}ষ\u{09CD}য", "জ\u{09CD}ঞ\u{09CD}য"], ["ক\u{09CD}ষ\u{200D}\u{09CD}য", "জ\u{09CD}ঞ\u{200D}\u{09CD}য"], $html);
    }

    /** One page with hard letters, to see that the font and the private folder work on this host. */
    public function test(): string
    {
        $pdf = self::engine();
        $pdf->WriteHTML('<p>ক্ষেত্র, স্ট্রাকচার, রাজমিস্ত্রি, ঢালাই</p>');

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /** The date goes on a copy for the report. The kept photo stays clean. */
    private function stamp(string $path, string $takenAt): string
    {
        $image = imagecreatefromjpeg($path);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $text = CarbonImmutable::parse($takenAt)->timezone('Asia/Dhaka')->format('d/m/Y  h:i A');
        $size = max(10, (int) round(min($width, $height) / 34));
        $font = resource_path(self::STAMP_FONT);
        $box = imagettfbbox($size, 0, $font, $text);
        $pad = (int) round($size * 0.6);
        [$left, $top] = [$width - ($box[2] - $box[0]) - $pad * 3, $height - $size - $pad * 3];
        imagefilledrectangle($image, $left, $top, $width - $pad, $height - $pad, imagecolorallocatealpha($image, 0, 0, 0, 50));
        imagettftext($image, $size, 0, $left + $pad, $height - $pad * 2, imagecolorallocate($image, 255, 255, 255), $font, $text);
        $copy = sys_get_temp_dir().'/stamp-'.bin2hex(random_bytes(12)).'.jpg';
        imagejpeg($image, $copy, 82);

        return $copy;
    }
}
