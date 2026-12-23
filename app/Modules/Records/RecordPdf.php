<?php

namespace App\Modules\Records;

use App\Models\Record;
use App\Models\RecordFile;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Ledger;
use App\Modules\Reports\Sheets;
use App\Modules\Reports\Words;
use App\Support\Files;
use Carbon\CarbonImmutable;

/** The paper of one record: voucher, bill, order, letter or claim. */
final class RecordPdf
{
    private const MOST_PHOTOS = 12;

    public function __construct(private Tenant $tenant, private Sheets $sheets, private Files $files, private Records $records, private Ledger $ledger) {}

    /** @return array{string, string} the file and its name */
    public function of(Record $record, string $language): array
    {
        $record->loadMissing(['project', 'lines', 'files']);
        $it = Kinds::get($record->kind);
        $code = Kinds::code($record->kind, $record->number);
        $draft = in_array($record->status, Kinds::UNFINISHED, true);
        $company = $this->tenant->company();
        $words = new Words($language, $company->profile->report_digits ?? 'en');
        [$view, $data] = Sheets::in($language, fn (): array => match ($it['pdf']) {
            'letter' => ['pdf.letter', $this->letter($record, $words)], 'payslips' => ['pdf.payslips', $this->payslips($record, $words)], default => ['pdf.record', $this->paper($record, $words)],
        });

        return [$this->sheets->draw($company, $view, $data + ['number' => $code], $language, $code, $draft), "{$code}_{$language}.pdf"];
    }

    /** @return array<string, mixed> */
    private function letter(Record $record, Words $words): array
    {
        $d = $record->data;

        return ['date' => $words->date($d['date']), 'to' => $d['to'], 'subject' => $d['subject'], 'body' => $d['body'], 'signer' => $d['signer'] ?? null];
    }

    /** @return array<string, mixed> */
    private function payslips(Record $record, Words $words): array
    {
        $staff = Record::query()->withTrashed()->findMany($record->lines->pluck('ref_id'))->keyBy('id');
        $fields = Kinds::get('payroll')['lines']['people'];

        return ['month' => Sheets::format($words, 'month', $record->data['month']), 'slips' => $record->lines->map(function (RecordLine $line) use ($staff, $fields, $words): array {
            $person = $staff[$line->ref_id] ?? null;
            $facts = [[__('records.fields.name'), $person->title ?? '—'], [__('records.fields.post'), $words->num($person->data['post'] ?? '—')]];
            foreach (['basic', 'allowance', 'bonus', 'absent', 'deduct', 'amount'] as $name) {
                if (($line->data[$name] ?? null) !== null) {
                    $facts[] = [Kinds::label('payroll', $name), Sheets::format($words, $fields[$name]->type, $line->data[$name])];
                }
            }

            return ['facts' => $facts, 'words' => Taka::words($line->data['amount'], $words->language)];
        })->all()];
    }

    /** @return array<string, mixed> */
    private function paper(Record $record, Words $words): array
    {
        $it = Kinds::get($record->kind);
        $hide = $this->records->hidesMoney($record);
        $ids = [];
        foreach ([[$it['fields'], $record->data], ...$record->lines->map(fn (RecordLine $line): array => [$it['lines'][$line->part], $line->data])->all()] as [$fields, $data]) {
            foreach ($fields as $field) {
                if (in_array($field->type, ['ref', 'refs', 'person', 'project'], true)) {
                    array_push($ids, ...array_filter((array) ($data[$field->name] ?? [])));
                }
            }
        }
        $names = Show::titles(array_values(array_unique($ids)));
        $say = fn (Field $field, mixed $value): string => in_array($field->type, ['ref', 'refs', 'person', 'project'], true)
            ? $words->num(implode(', ', array_map(fn (string $id): string => $names[$id]['title'] ?? '—', (array) $value))) : Sheets::format($words, $field->type, $value);
        $facts = $totals = $texts = [];
        foreach ($it['fields'] as $field) {
            $value = $record->data[$field->name] ?? null;
            if ($value === null || $value === [] || in_array($field->type, ['uuid', 'list', 'share', 'coord'], true) || ($hide && $field->isMoney())) {
                continue;
            }
            $label = Kinds::label($record->kind, $field->name);
            if ($field->type === 'area') {
                $texts[] = [$label, $words->num($value)];
            } elseif ($it['lines'] !== [] && ($field->computed || $field->isMoney()) && $field->isNumber()) {
                if ((float) $value !== 0.0 || $field->name === 'amount') {
                    $totals[] = [$label, $say($field, $value), $field->name === 'amount'];
                }
            } else {
                $facts[] = [$label, $say($field, $value)];
            }
        }
        $tables = [];
        foreach ($it['lines'] as $part => $fields) {
            $rows = $record->lines->where('part', $part);
            // A column that nobody filled in has no place on paper.
            $shown = array_filter($fields, fn (Field $field): bool => $field->type !== 'uuid' && ! ($hide && $field->isMoney()) && $rows->contains(fn (RecordLine $line): bool => ($line->data[$field->name] ?? null) !== null && $line->data[$field->name] !== false));
            if ($rows->isEmpty() || $shown === []) {
                continue;
            }
            $tables[] = [
                'title' => (string) __("records.parts.{$record->kind}.$part"),
                'columns' => [['key' => '#', 'label' => __('records.pdf.no'), 'type' => 'text'], ...array_values(array_map(fn (Field $field): array => ['key' => $field->name, 'label' => Kinds::label($record->kind, $field->name, true), 'type' => in_array($field->type, ['ref', 'refs', 'person', 'project', 'unit', 'pick', 'date'], true) ? 'text' : $field->type], $shown))],
                'rows' => $rows->values()->map(fn (RecordLine $line, int $n): array => ['#' => $n + 1] + array_map(fn (Field $field): mixed => in_array($field->type, ['ref', 'refs', 'person', 'project', 'unit', 'pick', 'date'], true) ? $say($field, $line->data[$field->name] ?? null) : $line->data[$field->name] ?? null, $shown))->all(),
            ];
        }
        if ($it['pdf'] === 'eot') {
            [$more, $photos] = $this->stops($record, $words);
            $tables = [...$tables, ...$more];
        }
        $signature = $it['signature'] ? $record->files->first(fn (RecordFile $file): bool => str_starts_with($file->name, 'signature.')) : null;
        $pictures = $record->files->filter(fn (RecordFile $file): bool => $file->mime === 'image/jpeg' && $file->id !== $signature?->id)->take(self::MOST_PHOTOS)->map(fn (RecordFile $file): ?array => $this->photo($file->path, $file->name))->filter()->values()->all();
        $number = $record->kind === 'bill' ? Record::query()->where('kind', 'bill')->where('project_id', $record->project_id)->where('number', '<=', $record->number)->count() : null;
        $project = $record->project;

        return [
            'heading' => Kinds::name($record->kind).($number === null ? '' : ' '.$words->num($number)), 'status' => Kinds::status($record->status),
            'project' => $project === null ? null : ($words->language === 'en' ? $project->name_en ?? $project->name_bn : $project->name_bn),
            'facts' => $facts, 'tables' => $tables, 'totals' => $totals, 'texts' => $texts, 'photos' => [...$photos ?? [], ...$pictures],
            'inWords' => $hide || ($record->amount ?? 0) == 0 || ! in_array($it['pdf'], ['voucher', 'bill', 'paper'], true) ? null : Taka::words($record->amount, $words->language),
            'signature' => $signature === null || ! $this->files->disk()->exists($signature->path) ? null : $this->files->local($signature->path), 'signer' => $record->data['signed_by'] ?? '', 'signed' => $record->decided_by !== null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function photo(string $path, string $caption, ?string $takenAt = null): ?array
    {
        if (! $this->files->disk()->exists($path)) {
            return null;
        }
        $file = $this->files->local($path);
        [$width, $height] = getimagesize($file) ?: [4, 3];

        return ['file' => $file, 'width' => $width, 'height' => $height, 'caption' => pathinfo($caption, PATHINFO_FILENAME), 'taken_at' => $takenAt];
    }

    /**
     * Days without work and days of rain, from approved logs only, with their photos.
     *
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    private function stops(Record $claim, Words $words): array
    {
        $rows = $photos = [];
        foreach ($this->ledger->approved($claim->project, CarbonImmutable::parse($claim->data['from']), CarbonImmutable::parse($claim->data['to'])) as $content) {
            $log = $content['log'];
            $wet = in_array($log['weather'] ?? null, ['rain', 'storm'], true);
            if ($log['log_type'] !== 'no_work' && ! $wet && (float) ($log['hours_lost'] ?? 0) === 0.0) {
                continue;
            }
            $rows[] = [
                'date' => $log['date'], 'log' => $words->num($claim->project->code.'-'.str_pad((string) $log['number'], 3, '0', STR_PAD_LEFT)), 'what' => $log['log_type'] === 'no_work' ? $words->say("no_work_reasons.{$log['no_work_reason']}") : __('records.pdf.partly'),
                'weather' => $log['weather'] === null ? '—' : $words->say("weathers.{$log['weather']}"), 'hours' => $log['hours_lost'] ?? null, 'day' => $log['log_type'] === 'no_work' ? 1 : 0,
            ];
            foreach (array_slice($content['photos'], 0, 2) as $photo) {
                if (count($photos) < self::MOST_PHOTOS && ($found = $this->photo($photo['path'], $words->date($log['date']), $photo['taken_at'])) !== null) {
                    $photos[] = $found;
                }
            }
        }
        $column = fn (string $key, string $label, string $type = 'text'): array => ['key' => $key, 'label' => $label, 'type' => $type];

        return [[[
            'title' => (string) __('records.pdf.stops'),
            'columns' => [$column('date', (string) __('records.fields.date'), 'date'), $column('log', (string) __('records.fields.log')), $column('what', (string) __('records.fields.reason')), $column('weather', $words->say('weather')), $column('hours', $words->say('hours_lost'), 'number'), $column('day', (string) __('records.pdf.whole_days'), 'number')],
            'rows' => $rows, 'total' => ['hours' => Num::sum(array_column($rows, 'hours'), 1), 'day' => array_sum(array_column($rows, 'day'))],
        ]], $photos];
    }
}
