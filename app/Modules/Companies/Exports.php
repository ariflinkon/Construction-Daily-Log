<?php

namespace App\Modules\Companies;

use App\Models\DailyLog;
use App\Models\Export;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordFile;
use App\Models\Report;
use App\Models\VoiceNote;
use App\Modules\Figures\Excel;
use App\Modules\Records\Kinds;
use App\Modules\Records\Show;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use App\Support\Soon;
use ZipArchive;

/**
 * Everything a company has, in ZIP files it can open anywhere: the logs as JSON and CSV, then the photos, the sound and the PDFs.
 * One job makes one file and starts the next, because the host stops long work.
 */
final class Exports
{
    /** Files in one ZIP, and their size, whichever comes first. */
    private const FILES = 400;

    private const BYTES = 150 * 1024 * 1024;

    private const DAYS = 7;

    private const KINDS = ['data', 'records', 'photos', 'voice', 'papers', 'reports'];

    public function __construct(private Tenant $tenant, private Files $files, private AuditLogger $audit) {}

    public function start(): Export
    {
        $this->tenant->authorize('company.manage');
        if (Export::query()->whereIn('status', ['waiting', 'building'])->where('created_at', '>', now()->subHours(6))->exists()) {
            throw new ApiException('REQUEST_IN_PROGRESS');
        }
        $export = Export::query()->create(['created_by' => $this->tenant->user()?->id, 'status' => 'waiting', 'files' => [], 'cursor' => ['kind' => 'data', 'after' => null]]);
        $this->audit->record('company.export');
        Soon::push(new BuildExport($export->company_id, $export->id));

        return $export->refresh();
    }

    /** Makes the next ZIP. Returns whether there is more to do. */
    public function next(Export $export): bool
    {
        if (! in_array($export->status, ['waiting', 'building'], true)) {
            return false;
        }
        $export->update(['status' => 'building']);
        ['kind' => $kind, 'after' => $after] = $export->cursor;
        $temporary = tempnam(sys_get_temp_dir(), 'sle');
        $zip = new ZipArchive;
        $zip->open($temporary, ZipArchive::OVERWRITE);
        $sheet = null;
        if ($kind === 'records') {
            [$last, $sheet] = $this->records($zip, $after);
        } else {
            $last = $kind === 'data' ? $this->data($zip) : $this->media($zip, $kind, $after);
        }
        $count = $zip->numFiles;
        $zip->close();
        if ($sheet !== null) {
            @unlink($sheet);
        }
        $files = $export->files;
        if ($count > 0) {
            $name = 'construction-'.now('Asia/Dhaka')->format('Y-m-d').'-'.(count($files) + 1)."-$kind.zip";
            $path = 'companies/'.$export->company_id.'/exports/'.$export->id.'-'.(count($files) + 1).'.zip';
            $stream = fopen($temporary, 'rb');
            $this->files->disk()->put($path, $stream);
            fclose($stream);
            $files[] = ['name' => $name, 'path' => $path, 'bytes' => filesize($temporary)];
        }
        @unlink($temporary);
        $next = $last !== null ? ['kind' => $kind, 'after' => $last] : (($following = self::KINDS[array_search($kind, self::KINDS, true) + 1] ?? null) === null ? null : ['kind' => $following, 'after' => null]);
        $export->update(['files' => $files, 'cursor' => $next, ...($next === null ? ['status' => 'ready', 'expires_at' => now()->addDays(self::DAYS)] : [])]);

        return $next !== null;
    }

    public function prune(): void
    {
        foreach (Export::query()->withoutGlobalScope('company')->where(fn ($query) => $query->where('expires_at', '<', now())->orWhere('created_at', '<', now()->subDays(self::DAYS + 1)))->get() as $export) {
            $this->files->delete(...array_column($export->files ?? [], 'path'));
            $export->delete();
        }
    }

    private function data(ZipArchive $zip): null
    {
        $company = $this->tenant->company();
        $json = fn (mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $zip->addFromString('company.json', $json(Resources::company($company, app(Companies::class)->profile())));
        $zip->addFromString('people.json', $json($company->users()->get()->map(Resources::member(...))->all()));
        $zip->addFromString('projects.json', $json(Project::query()->with('members')->get()->map(Resources::project(...))->all()));
        $csv = fopen('php://temp', 'r+');
        self::csvHead($csv);
        foreach (DailyLog::query()->with(Resources::LOG)->orderBy('log_date')->orderBy('id')->lazy(100) as $log) {
            $data = Resources::log($log);
            $zip->addFromString("logs/{$log->project->code}/{$data['date']}-".str_pad((string) $log->number, 3, '0', STR_PAD_LEFT).'.json', $json($data));
            self::csvRow($csv, $log);
        }
        rewind($csv);
        $zip->addFromString('logs.csv', (string) stream_get_contents($csv));

        return null;
    }

    /**
     * The books and papers, a few kinds in each file: an Excel sheet for people and JSON with everything in it.
     *
     * @return array{string|null, string|null} the last kind when there are more, and the temporary Excel file
     */
    private function records(ZipArchive $zip, ?string $after): array
    {
        $kinds = Record::query()->distinct()->orderBy('kind')->when($after, fn ($q) => $q->where('kind', '>', $after))->pluck('kind')->all();
        if ($kinds === []) {
            return [null, null];
        }
        $excel = app(Excel::class)->open();
        $show = app(Show::class);
        $rows = 0;
        $last = null;
        foreach ($kinds as $n => $kind) {
            $list = Record::query()->with('project')->where('kind', $kind)->orderBy('number')->get();
            $excel->list($kind, $list->toBase());
            $json = [];
            foreach ($list->chunk(200) as $some) {
                foreach ($some->load(['lines', 'files', 'author:id,name', 'decider:id,name']) as $record) {
                    $json[] = json_encode(array_diff_key($show->full($record), ['can' => 1]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
            $zip->addFromString("records/$kind.json", "[\n".implode(",\n", $json)."\n]");
            $rows += $list->count();
            if ($rows > 3000 && $n < count($kinds) - 1) {
                $last = $kind;
                break;
            }
        }
        $zip->addFile($path = $excel->close(), 'records/records-'.$kinds[0].'.xlsx');

        return [$last, $path];
    }

    /** @param resource $csv */
    public static function csvHead($csv): void
    {
        // The mark tells Excel that the file is UTF-8, or Bangla turns into signs.
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, ['date', 'project', 'project_name', 'number', 'shift', 'type', 'status', 'revision', 'weather', 'hours_lost', 'manpower', 'summary', 'author', 'approved_by', 'approved_at'], escape: '');
    }

    /** @param resource $csv */
    public static function csvRow($csv, DailyLog $log): void
    {
        $row = [
            $log->log_date->toDateString(), $log->project->code, $log->project->name_bn, $log->number, $log->shift, $log->log_type === 'no_work' ? "no_work: {$log->no_work_reason}" : 'normal', $log->status, $log->revision, $log->weather, $log->hours_lost,
            $log->items->where('section', 'manpower')->sum(fn ($item): int => (int) ($item->data['count'] ?? 0)), $log->summary_bn ?? $log->summary_en, $log->author?->name, $log->approver?->name, Resources::time($log->approved_at),
        ];
        // A cell that starts like a formula would run in Excel.
        fputcsv($csv, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'$cell" : $cell, $row), escape: '');
    }

    private function media(ZipArchive $zip, string $kind, ?string $after): ?string
    {
        $query = match ($kind) {
            'photos' => Photo::query()->with('log.project'), 'voice' => VoiceNote::query()->with('log.project')->whereNotNull('path'), 'papers' => RecordFile::query()->with(['record' => fn ($q) => $q->withTrashed()]), default => Report::query()->with('project')->where('status', 'ready')
        };
        $bytes = 0;
        $last = null;
        foreach ($query->when($after, fn ($q) => $q->where('id', '>', $after))->orderBy('id')->limit(self::FILES + 1)->get() as $n => $record) {
            if ($n === self::FILES || $bytes > self::BYTES) {
                return $last;
            }
            $last = $record->id;
            if (! $this->files->disk()->exists($record->path)) {
                continue;
            }
            if ($record instanceof RecordFile) {
                $entry = "papers/{$record->record->kind}/".Kinds::code($record->record->kind, $record->record->number).'-'.substr($record->id, -6).'.'.pathinfo($record->path, PATHINFO_EXTENSION);
                $zip->addFile($this->files->local($record->path), $entry);
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                $bytes += (int) $record->bytes;

                continue;
            }
            $folder = $record instanceof Report ? $record->project->code : "{$record->log->project->code}/{$record->log->log_date->toDateString()}-{$record->log->shift}";
            $name = $record instanceof Report ? pathinfo($record->file_name, PATHINFO_FILENAME).'-'.substr($record->id, -6).'.pdf' : str_pad((string) $record->position, 2, '0', STR_PAD_LEFT).'-'.substr($record->id, -6).'.'.pathinfo($record->path, PATHINFO_EXTENSION);
            $zip->addFile($this->files->local($record->path), "$kind/$folder/$name");
            // These are packed already. Packing them again only costs time.
            $zip->setCompressionName("$kind/$folder/$name", ZipArchive::CM_STORE);
            $bytes += (int) $record->bytes;
        }

        return null;
    }
}
