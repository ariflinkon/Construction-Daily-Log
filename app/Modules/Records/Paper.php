<?php

namespace App\Modules\Records;

use App\Models\Project;
use App\Models\Record;
use Illuminate\Validation\ValidationException;

/** A record while it is being written: checked fields that the rules of its kind may still fill in or refuse. */
final class Paper
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<array<string, mixed>>>  $lines
     * @param  array<string, Record>  $refs  every record it points to, by id
     */
    public function __construct(public readonly string $kind, public readonly ?Project $project, public readonly ?Record $record, public array $data, public array $lines, public readonly array $refs) {}

    public function ref(?string $id): ?Record
    {
        return $id === null ? null : $this->refs[$id] ?? null;
    }

    /** @param array<string, string|int|float> $values */
    public function refuse(string $field, string $reason, array $values = []): never
    {
        throw ValidationException::withMessages([$field => __("records.refusals.$reason", $values)]);
    }

    public function need(string $field): void
    {
        if (($this->data[$field] ?? null) === null) {
            $this->refuse("data.$field", 'needed', ['field' => Kinds::label($this->kind, $field)]);
        }
    }

    public function sum(string $part, string $field, int $places = 2): int|float
    {
        return Num::sum(array_column($this->lines[$part] ?? [], $field), $places);
    }
}
