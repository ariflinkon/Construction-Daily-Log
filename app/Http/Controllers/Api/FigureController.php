<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Figures\Excel;
use App\Modules\Figures\Figures;
use App\Modules\Figures\Handover;
use App\Modules\Figures\Tally;
use App\Modules\Records\Kinds;
use App\Modules\Records\Records;
use App\Modules\Reports\Sheets;
use App\Support\Api;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** Dashboards and reports, and the files people take along: PDF, Excel, CSV and Tally. */
class FigureController extends Controller
{
    private const EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(private Figures $figures, private Tenant $tenant, private Plans $plans) {}

    public function index(): JsonResponse
    {
        return Api::ok(['figures' => $this->figures->list()]);
    }

    public function show(Request $request, string $name): JsonResponse
    {
        return Api::ok($this->ask($request, $name));
    }

    /** @return array<string, mixed> */
    private function ask(Request $request, string $name): array
    {
        $data = $request->validate(self::rules());

        return $this->figures->of($name, $data['project_id'] ?? null, $data['from'] ?? null, $data['to'] ?? null, $data['subject_id'] ?? null);
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return ['project_id' => 'nullable|uuid', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'subject_id' => 'nullable|uuid'];
    }

    public function file(Request $request, string $name, Sheets $sheets, Excel $excel): Response
    {
        $format = $request->validate(['format' => 'required|in:pdf,xlsx,csv', 'language' => 'nullable|in:bn,en'])['format'];
        $language = $request->query('language') ?? app()->getLocale();
        if ($format !== 'pdf') {
            $this->plans->require($this->tenant->company(), 'excel');
        }
        $figure = Sheets::in($language, fn (): array => $this->ask($request, $name));
        $file = str_replace('_', '-', $name).'-'.$figure['to'];
        if ($format === 'pdf') {
            return $this->bytes($sheets->draw($this->tenant->company(), 'pdf.figure', ['figure' => $figure, 'photos' => [], 'signers' => $name === 'wages'], $language, $figure['title'], wide: $figure['wide']), 'application/pdf', "$file.pdf");
        }

        return Sheets::in($language, fn (): Response => $format === 'xlsx' ? $this->temporary($excel->open()->figure($figure)->close(), self::EXCEL, "$file.xlsx") : $this->bytes(self::csv($figure), 'text/csv; charset=UTF-8', "$file.csv"));
    }

    /** @param array<string, mixed> $figure */
    private static function csv(array $figure): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        // A cell that starts like a formula would run in Excel.
        $safe = fn (mixed $cell): mixed => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'$cell" : (is_array($cell) ? implode(', ', $cell) : $cell);
        foreach ($figure['tables'] as $n => $table) {
            if ($n > 0) {
                fwrite($out, "\n");
            }
            fputcsv($out, array_column($table['columns'], 'label'), escape: '');
            foreach ($table['rows'] as $row) {
                fputcsv($out, array_map(fn (array $column): mixed => $safe(match ($column['type']) {
                    'pick' => Kinds::option($row[$column['key']] ?? null), 'status' => Kinds::status($row[$column['key']] ?? null), default => $row[$column['key']] ?? null
                }), $table['columns']), escape: '');
            }
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** One kind of record as an Excel file, with the same filters as the list on the screen. */
    public function records(Request $request, Records $records, Excel $excel): Response
    {
        $data = $request->validate(['kind' => ['required', Rule::in(Kinds::names())]] + RecordController::filters());
        $this->plans->require($this->tenant->company(), 'excel');
        $list = RecordController::filter($records->query($data['kind']), $data)->with('project')->limit(5000)->get();

        return $this->temporary($excel->open()->list($data['kind'], $list->toBase())->close(), self::EXCEL, $data['kind'].'-'.now('Asia/Dhaka')->format('Y-m-d').'.xlsx');
    }

    public function tally(Request $request, Tally $tally): FileResponse
    {
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $this->plans->require($this->tenant->company(), 'excel');

        return $this->bytes($tally->xml(CarbonImmutable::parse($data['from'], 'Asia/Dhaka'), CarbonImmutable::parse($data['to'], 'Asia/Dhaka')), 'application/xml', "tally-{$data['from']}-{$data['to']}.xml");
    }

    public function handover(Request $request, Project $project, Handover $handover): Response
    {
        $data = $request->validate(['part' => 'nullable|integer|min:1|max:200', 'language' => 'nullable|in:bn,en']);
        $this->plans->require($this->tenant->company(), 'handover');
        $part = (int) ($data['part'] ?? 1);

        return $this->temporary($handover->zip($project, $part, $data['language'] ?? $this->tenant->company()->profile->report_language ?? 'bn'), 'application/zip', "handover-{$project->code}-$part.zip");
    }

    private function bytes(string $bytes, string $type, string $name): FileResponse
    {
        return response($bytes, 200, ['Content-Type' => $type, 'Content-Disposition' => ($type === 'application/pdf' && ! request()->boolean('download') ? 'inline' : 'attachment')."; filename=\"$name\"", 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function temporary(string $path, string $type, string $name): BinaryFileResponse
    {
        return response()->download($path, $name, ['Content-Type' => $type, 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'])->deleteFileAfterSend();
    }
}
