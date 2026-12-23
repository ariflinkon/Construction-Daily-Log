<?php

namespace App\Modules\Records;

use App\Models\Project;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\CSV\Reader as Csv;
use OpenSpout\Reader\XLSX\Reader as Xlsx;
use Throwable;

/** Reads a bill of quantities out of an Excel or CSV file. A person says which column is what before anything is kept. */
final class BoqFile
{
    private const ROWS = 3000;

    private const COLUMNS = 15;

    /** Words that stand above the columns, as people here write them. */
    private const WORDS = [
        'item_no' => ['item no', 'item', 'sl', 'serial', 'code', 'no', 'ক্রম', 'আইটেম নং', 'নং'], 'about' => ['description', 'particulars', 'name of work', 'item description', 'বিবরণ', 'কাজের বিবরণ', 'কাজের নাম'],
        'unit' => ['unit', 'একক'], 'qty' => ['quantity', 'qty', 'পরিমাণ'], 'rate' => ['rate', 'unit rate', 'unit price', 'price', 'দর', 'রেট', 'একক দর'], 'group' => ['group', 'section', 'head', 'গ্রুপ', 'ভাগ'],
    ];

    public function __construct(private Tenant $tenant, private Plans $plans, private Records $records) {}

    /** @return array{rows: list<list<string|int|float|null>>, columns: array<string, int|null>, head: int|null} */
    public function read(string $path, string $name): array
    {
        $this->plans->require($this->tenant->company(), 'boq');
        $this->tenant->authorize('plan.write');
        $zip = str_starts_with((string) file_get_contents($path, length: 4), "PK\x03\x04");
        if (! $zip && ! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['csv', 'txt'], true)) {
            throw new ApiException('WRONG_FILE_TYPE');
        }
        if ($zip && ! SafeWorkbook::check($path)) {
            throw new ApiException('WRONG_FILE_TYPE');
        }
        $reader = $zip ? new Xlsx : new Csv;
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = array_map(self::plain(...), array_slice($row->toArray(), 0, self::COLUMNS));
                    if (array_filter($cells, fn ($cell): bool => $cell !== null) !== [] && count($rows) < self::ROWS) {
                        $rows[] = array_values($cells);
                    }
                }
                // The first sheet with something on it is the one.
                if ($rows !== []) {
                    break;
                }
            }
            $reader->close();
        } catch (Throwable) {
            throw new ApiException('WRONG_FILE_TYPE');
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('records.refusals.no_rows')]);
        }

        return ['rows' => $rows] + $this->guess($rows);
    }

    private static function plain(mixed $cell): string|int|float|null
    {
        return match (true) {
            $cell === null || $cell === '' => null, is_int($cell) || is_float($cell) => $cell, $cell instanceof DateTimeInterface => $cell->format('Y-m-d'),
            is_scalar($cell) => ($text = mb_substr(trim(mb_convert_encoding((string) $cell, 'UTF-8', 'UTF-8')), 0, 1000)) === '' ? null : $text, default => null,
        };
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @return array{columns: array<string, int|null>, head: int|null}
     */
    private function guess(array $rows): array
    {
        $best = [array_fill_keys(array_keys(self::WORDS), null), null, 0];
        foreach (array_slice($rows, 0, 20) as $n => $row) {
            $found = array_fill_keys(array_keys(self::WORDS), null);
            foreach ($row as $column => $cell) {
                $text = trim((string) preg_replace('/[\s.:()]+/u', ' ', mb_strtolower((string) $cell)));
                foreach (self::WORDS as $field => $words) {
                    if ($found[$field] === null && in_array($text, $words, true)) {
                        $found[$field] = $column;
                        break;
                    }
                }
            }
            // "Description of item" and "Qty (approx)" are not the exact words, but they contain one.
            foreach ($row as $column => $cell) {
                $text = ' '.trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower((string) $cell))).' ';
                foreach (mb_strlen($text) > 60 || in_array($column, $found, true) ? [] : ['about', 'qty', 'rate', 'unit'] as $field) {
                    if ($found[$field] === null && array_filter(self::WORDS[$field], fn (string $word): bool => str_contains($text, " $word ")) !== []) {
                        $found[$field] = $column;
                        break;
                    }
                }
            }
            $score = count(array_filter($found, fn (?int $column): bool => $column !== null));
            if ($score > $best[2]) {
                $best = [$found, $n, $score];
            }
        }

        return ['columns' => $best[0], 'head' => $best[1]];
    }

    /** @param list<array<string, mixed>> $rows @return int how many lines were made */
    public function keep(Project $project, array $rows): int
    {
        $this->plans->require($this->tenant->company(), 'boq');

        return DB::transaction(function () use ($project, $rows): int {
            foreach ($rows as $n => $row) {
                try {
                    $this->records->create('boq', $project->id, array_intersect_key($row, self::WORDS), []);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(["rows.$n" => collect($error->errors())->flatten()->first()]);
                }
            }

            return count($rows);
        }, 3);
    }
}
