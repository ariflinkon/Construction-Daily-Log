<?php

namespace App\Modules\Figures;

use App\Models\Project;
use App\Models\Record;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\RecordPdf;
use App\Modules\Records\Records;
use App\Support\Files;
use ZipArchive;

/** The papers a client gets at the end, in ZIP files that can be opened anywhere. */
final class Handover
{
    /** So many PDFs are drawn for one ZIP. The host stops longer work. */
    private const DRAWN = 60;

    private const BYTES = 120 * 1024 * 1024;

    /** Which papers go along: only finished ones. @var array<string, callable(Record): bool> */
    public const PARTS = ['drawing' => [self::class, 'current'], 'checklist' => [self::class, 'approved'], 'lab_test' => [self::class, 'tested'], 'document' => [self::class, 'any'], 'letter' => [self::class, 'sent'], 'client_request' => [self::class, 'accepted']];

    public function __construct(private Tenant $tenant, private Files $files, private RecordPdf $pdf) {}

    public static function current(Record $one): bool
    {
        return $one->status === 'current';
    }

    public static function approved(Record $one): bool
    {
        return $one->status === 'approved';
    }

    public static function tested(Record $one): bool
    {
        return $one->data['result'] !== 'waiting';
    }

    public static function any(Record $one): bool
    {
        return $one->project_id !== null;
    }

    public static function sent(Record $one): bool
    {
        return $one->status === 'sent';
    }

    public static function accepted(Record $one): bool
    {
        return $one->status === 'accepted';
    }

    /** What goes into each ZIP. @return list<list<string>> ids of records */
    public function plan(Project $project): array
    {
        $parts = [[]];
        $drawn = $bytes = 0;
        foreach (self::PARTS as $kind => $test) {
            foreach (Record::query()->where('kind', $kind)->where('project_id', $project->id)->withSum('files', 'bytes')->orderBy('number')->get()->filter($test) as $one) {
                $draws = (int) (Kinds::get($kind)['pdf'] !== null);
                $weight = (int) $one->files_sum_bytes;
                if (end($parts) !== [] && ($drawn + $draws > self::DRAWN || $bytes + $weight > self::BYTES)) {
                    $parts[] = [];
                    $drawn = $bytes = 0;
                }
                $parts[array_key_last($parts)][] = $one->id;
                $drawn += $draws;
                $bytes += $weight;
            }
        }

        return $parts === [[]] ? [] : $parts;
    }

    /** @return string the path of a temporary file */
    public function zip(Project $project, int $part, string $language): string
    {
        $this->tenant->authorize('plan.write');
        $path = (string) tempnam(sys_get_temp_dir(), 'slh');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('README.txt', $project->code.' · '.$project->name_bn."\n".now('Asia/Dhaka')->toDateString()."\n");
        foreach (Record::query()->with(['files', 'project', 'lines'])->findMany($this->plan($project)[$part - 1] ?? []) as $one) {
            $folder = $one->kind;
            $name = Kinds::code($one->kind, $one->number).'_'.self::clean(Records::shown($one->title));
            if (Kinds::get($one->kind)['pdf'] !== null) {
                $zip->addFromString("$folder/$name.pdf", $this->pdf->of($one, $language)[0]);
            }
            foreach ($one->files as $n => $file) {
                if ($this->files->disk()->exists($file->path)) {
                    $entry = "$folder/{$name}_".($n + 1).'.'.pathinfo($file->path, PATHINFO_EXTENSION);
                    $zip->addFile($this->files->local($file->path), $entry);
                    // Photos and PDFs do not get smaller.
                    $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                }
            }
        }
        $zip->close();

        return $path;
    }

    private static function clean(string $name): string
    {
        return mb_substr(trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $name), '-'), 0, 60);
    }
}
