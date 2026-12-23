<?php

namespace App\Modules\Figures;

use App\Models\Record;
use App\Modules\Records\Field;
use App\Modules\Records\Kinds;
use App\Modules\Records\Records;
use App\Modules\Records\Show;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Excel files. Numbers stay numbers and dates stay dates, so people can go on counting with them. */
final class Excel
{
    private Writer $writer;

    private bool $first = true;

    /** @var list<string> */
    private array $used = [];

    private string $path;

    public function __construct(private Records $records) {}

    public function open(): self
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'slx');
        $this->writer = new Writer;
        $this->writer->openToFile($this->path);
        [$this->first, $this->used] = [true, []];

        return $this;
    }

    /** @return string the path of a temporary file */
    public function close(): string
    {
        if ($this->first) {
            $this->writer->addRow(Row::fromValues(['']));
        }
        $this->writer->close();

        return $this->path;
    }

    /** @param array<string, mixed> $figure */
    public function figure(array $figure): self
    {
        $cards = array_map(fn (array $card): array => ['what' => $card['label'], 'value' => $card['type'] === 'pick' ? Kinds::option($card['value']) : $card['value']], $figure['cards']);
        if ($cards !== []) {
            $this->sheet($figure['title'], [['key' => 'what', 'label' => $figure['title'], 'type' => 'text'], ['key' => 'value', 'label' => $figure['subtitle'] ?? '', 'type' => 'any']], $cards);
        }
        foreach ($figure['tables'] as $table) {
            $this->sheet($table['title'] ?? $figure['title'], $table['columns'], $table['rows'], $table['total']);
        }

        return $this;
    }

    /** @param Collection<int, Record> $list of one kind */
    public function list(string $kind, Collection $list): self
    {
        $fields = array_filter(Kinds::get($kind)['fields'], fn (Field $field): bool => ! in_array($field->type, ['list', 'uuid', 'share', 'coord'], true));
        $columns = [['key' => '_number', 'label' => Kinds::label($kind, 'number'), 'type' => 'text'], ['key' => '_project', 'label' => (string) __('records.fields.project'), 'type' => 'text'], ['key' => '_status', 'label' => (string) __('records.fields.status'), 'type' => 'text'],
            ...array_values(array_map(fn (Field $field): array => ['key' => $field->name, 'label' => Kinds::label($kind, $field->name), 'type' => in_array($field->type, ['ref', 'refs', 'person', 'project', 'words'], true) ? 'text' : $field->type], $fields))];
        $points = array_filter($fields, fn (Field $field): bool => in_array($field->type, ['ref', 'refs', 'person', 'project'], true));
        $ids = $list->flatMap(fn (Record $one): array => array_merge(...array_values(array_map(fn (Field $field): array => array_filter((array) ($one->data[$field->name] ?? [])), $points)) ?: [[]]))->unique()->values()->all();
        $names = Show::titles($ids);
        $rows = $list->map(function (Record $one) use ($fields, $points, $names): array {
            $hide = $this->records->hidesMoney($one);
            $row = ['_number' => Kinds::code($one->kind, $one->number), '_project' => $one->project?->code, '_status' => Kinds::status($one->status)];
            foreach ($fields as $name => $field) {
                $value = $hide && $field->isMoney() ? null : $one->data[$name] ?? null;
                $row[$name] = isset($points[$name]) ? implode(', ', array_map(fn (string $id): string => $names[$id]['title'] ?? '', (array) ($value ?? []))) : (is_array($value) ? implode(', ', $value) : $value);
            }

            return $row;
        })->all();

        return $this->sheet((string) __("records.many.$kind"), $columns, $rows);
    }

    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $total
     */
    public function sheet(string $name, array $columns, array $rows, ?array $total = null): self
    {
        $sheet = $this->first ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->first = false;
        $sheet->setName($this->free($name));
        foreach ($columns as $n => $column) {
            $sheet->setColumnWidth(match ($column['type']) {
                'text', 'area' => 30, 'date' => 13, default => 16
            }, $n + 1);
        }
        $bold = new Style(fontBold: true, backgroundColor: 'E4EBE4');
        $this->writer->addRow(Row::fromValuesWithStyle(array_column($columns, 'label'), $bold));
        $styles = ['money' => new Style(format: '#,##0.00'), 'date' => new Style(format: 'yyyy-mm-dd'), 'number' => new Style(format: '#,##0.###'), 'text' => new Style(shouldWrapText: false)];
        foreach ($rows as $row) {
            $this->writer->addRow(new Row(array_map(fn (array $column): Cell => $this->cell($column['type'], $row[$column['key']] ?? null, $styles), $columns)));
        }
        if ($total !== null) {
            $this->writer->addRow(Row::fromValuesWithStyle(array_map(fn (array $column, int $n): mixed => $total[$column['key']] ?? ($n === 0 ? (string) __('records.pdf.page') : null), $columns, array_keys($columns)), new Style(fontBold: true, format: '#,##0.00')));
        }

        return $this;
    }

    /** @param array<string, Style> $styles */
    private function cell(string $type, mixed $value, array $styles): Cell
    {
        return match (true) {
            $value === null || $value === '' => Cell::fromValue(null), $type === 'date' => Cell::fromValue(new DateTimeImmutable(CarbonImmutable::parse($value)->toDateString()), $styles['date']),
            in_array($type, ['money', 'signedmoney', 'rate'], true) => Cell::fromValue($value + 0, $styles['money']), is_int($value) || is_float($value) => Cell::fromValue($value, $styles['number']),
            $type === 'pick' => new Cell\StringCell(Kinds::option($value), $styles['text']), $type === 'status' => new Cell\StringCell(Kinds::status($value), $styles['text']), is_bool($value) => new Cell\StringCell(Kinds::option($value ? 'yes' : 'no'), $styles['text']),
            // Always as text, so a name that begins with "=" is never run as a formula.
            default => new Cell\StringCell((string) $value, $styles['text']),
        };
    }

    /** A sheet has a short name without signs, and no two are the same. */
    private function free(string $name): string
    {
        $name = trim(mb_substr((string) preg_replace('/[\\\\\/?*:\[\]\']+/u', ' ', $name), 0, 26)) ?: 'Sheet';
        $try = $name;
        for ($n = 2; in_array(mb_strtolower($try), $this->used, true); $n++) {
            $try = "$name $n";
        }
        $this->used[] = mb_strtolower($try);

        return $try;
    }
}
