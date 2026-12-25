<?php

namespace App\Modules\Reports;

use App\Models\Company;
use App\Modules\Records\Kinds;
use App\Support\Brand;
use App\Support\Files;
use Closure;
use Mpdf\HTMLParserMode;
use Mpdf\Output\Destination;

/** Draws bills, vouchers, letters and tables of figures on the letterhead of the company. */
final class Sheets
{
    public function __construct(private ReportContent $content, private Files $files) {}

    /** @param array<string, mixed> $data */
    public function draw(Company $company, string $view, array $data, string $language, string $title, bool $draft = false, bool $wide = false): string
    {
        return self::in($language, function () use ($company, $view, $data, $language, $title, $draft, $wide): string {
            $brand = $this->content->brand($company);
            $words = new Words($language, $brand['report_digits'] ?? 'en');
            $image = fn (?string $path): ?string => $path !== null && $this->files->disk()->exists($path) ? $this->files->local($path) : null;
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $brand['color']) ? $brand['color'] : '#2A4E45';
            $name = ($language === 'bn' ? $brand['name_bn'] ?? $brand['name_en'] : $brand['name_en'] ?? $brand['name_bn']) ?? $brand['name'];
            $view = view($view, $data + [
                'brand' => $brand, 'words' => $words, 'image' => $image, 'color' => $color, 'company' => $name, 'draft' => $draft, 'logo' => $image($brand['logo_path']),
                'address' => $language === 'bn' ? $brand['address_bn'] ?? $brand['address_en'] : $brand['address_en'] ?? $brand['address_bn'], 'format' => fn (string $type, mixed $value): string => self::format($words, $type, $value),
            ])->render();
            $pdf = Pdf::engine($wide);
            $pdf->SetTitle($title);
            $pdf->SetAuthor($name);
            $pdf->SetCreator(Brand::name('en'));
            if ($draft) {
                $pdf->SetWatermarkText('খসড়া / DRAFT', 0.1);
                $pdf->watermark_font = 'hindsiliguri';
                $pdf->showWatermarkText = true;
            }
            $pdf->WriteHTML(view('pdf.style', ['color' => $color])->render(), HTMLParserMode::HEADER_CSS);
            $pdf->defaultPageNumStyle = $language === 'bn' && ($brand['report_digits'] ?? 'en') === 'bn' ? 'bengali' : '1';
            $pdf->SetHTMLFooter(Pdf::shaped(view('pdf.foot', ['brand' => $brand, 'words' => $words, 'title' => $title])->render()));
            $pdf->WriteHTML(Pdf::shaped($view), HTMLParserMode::HTML_BODY);

            return $pdf->Output('', Destination::STRING_RETURN);
        });
    }

    /** One value as people read it. */
    public static function format(Words $words, string $type, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return $type === 'sign' ? '' : '—';
        }

        return match ($type) {
            'money', 'signedmoney', 'rate' => self::money($words, $value), 'date' => $words->date((string) $value), 'month' => $words->num(self::month($words, (string) $value)),
            'qty', 'signed', 'number', 'int' => $words->amount($value + 0), 'percent' => $words->amount($value + 0).'%', 'pick' => Kinds::option($value), 'status' => Kinds::status($value),
            'check' => Kinds::option($value ? 'yes' : 'no'), 'unit' => $words->unit((string) $value), 'sign' => '', default => $words->num(is_array($value) ? implode(', ', $value) : (string) $value),
        };
    }

    /** Taka with paisa only when there is any. */
    public static function money(Words $words, int|float $value): string
    {
        $text = $words->amount((float) $value == (int) $value ? (int) abs($value) : (float) number_format(abs($value), 2, '.', ''));

        return ($value < 0 ? '−' : '').$text;
    }

    private static function month(Words $words, string $month): string
    {
        $date = explode(' ', $words->date("$month-01"));

        return implode(' ', array_slice($date, 1));
    }

    /**
     * Everything inside is written in this language.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function in(string $language, Closure $work): mixed
    {
        $before = app()->getLocale();
        app()->setLocale($language);
        try {
            return $work();
        } finally {
            app()->setLocale($before);
        }
    }
}
