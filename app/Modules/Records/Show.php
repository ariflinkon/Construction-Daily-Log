<?php

namespace App\Modules\Records;

use App\Models\Project;
use App\Models\Record;
use App\Models\RecordEvent;
use App\Models\RecordFile;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use App\Support\Resources;
use Illuminate\Support\Collection;

/** Records as the outside sees them. Prices are left out for those who may not see money. */
final class Show
{
    public function __construct(private Records $records) {}

    /**
     * @param  Collection<int, Record>  $list  with project and author
     * @return list<array<string, mixed>>
     */
    public function lines(Collection $list): array
    {
        $names = $this->names($list);

        return $list->map(fn (Record $record): array => $this->head($record, $names))->values()->all();
    }

    /** @return array<string, mixed> */
    public function full(Record $record): array
    {
        $record->load(['project', 'author:id,name', 'decider:id,name', 'lines', 'files']);
        $hide = $this->records->hidesMoney($record);
        $it = Kinds::get($record->kind);
        $lines = [];
        foreach ($it['lines'] as $part => $fields) {
            $lines[$part] = $record->lines->where('part', $part)->map(fn (RecordLine $line): array => ['id' => $line->id] + $this->values($fields, $line->data, $hide))->values()->all();
        }
        $changeable = $this->records->mayChange($record);

        return $this->head($record, $this->names(collect([$record]))) + [
            'lines' => (object) $lines, 'files' => $record->files->map(self::file(...))->all(), 'decided_by' => $record->decider?->only(['id', 'name']), 'decided_at' => Resources::time($record->decided_at),
            'checked_by' => $record->data['checked_by'] ?? null, 'can' => ['change' => $changeable, 'files' => $it['files'] && $changeable, 'steps' => array_map(fn (string $step): array => ['value' => $step, 'label' => (string) __('records.moves.'.($step === 'submitted' && ! in_array($record->status, ['draft', 'rejected'], true) ? 'back' : $step)), 'decides' => in_array($step, $it['steps']['decide'], true)], $this->records->steps($record))],
        ];
    }

    /** @return array<string, mixed> */
    public static function file(RecordFile $file): array
    {
        return ['id' => $file->id, 'name' => $file->name, 'mime' => $file->mime, 'bytes' => $file->bytes, 'created_at' => Resources::time($file->created_at)];
    }

    /** @return array<string, mixed> */
    public function event(RecordEvent $event, bool $hide): array
    {
        $changes = [];
        $it = Kinds::get($event->kind);
        foreach ($event->changes ?? [] as $name => [$old, $new]) {
            [$part, $n, $field] = [...explode('.', $name), null, null];
            $found = $n === null ? ($it['fields'][$name] ?? null) : ($it['lines'][$part][$field] ?? null);
            if ($name === 'status') {
                [$old, $new] = [Kinds::status($old), Kinds::status($new)];
            } elseif ($found === null || ($hide && $found->isMoney()) || $found->type === 'uuid') {
                continue;
            }
            $say = fn (mixed $value): mixed => $found?->type === 'pick' ? Kinds::option($value) : (is_array($value) ? count($value) : $value);
            $changes[] = ['field' => $found === null ? Kinds::label($event->kind, 'status') : Kinds::label($event->kind, $found->name, $n !== null).($n === null ? '' : " ($n)"), 'type' => $found->type ?? 'text', 'old' => $say($old), 'new' => $say($new)];
        }

        return ['id' => $event->id, 'record_id' => $event->record_id, 'kind' => $event->kind, 'label' => Records::shown($event->label), 'action' => $event->action, 'by' => $event->by_name, 'note' => $event->note, 'changes' => $changes, 'created_at' => Resources::time($event->created_at)];
    }

    /**
     * @param  array<string, array{title: string, kind: string}>  $names
     * @return array<string, mixed>
     */
    private function head(Record $record, array $names): array
    {
        $it = Kinds::get($record->kind);
        $hide = $this->records->hidesMoney($record);
        $data = $this->values($it['fields'], $record->data, $hide);

        return [
            'id' => $record->id, 'kind' => $record->kind, 'number' => Kinds::code($record->kind, $record->number), 'title' => Records::shown($record->title), 'status' => $record->status, 'status_label' => Kinds::status($record->status),
            'project' => $record->project === null ? null : ['id' => $record->project->id, 'code' => $record->project->code, 'name' => app()->getLocale() === 'en' ? $record->project->name_en ?? $record->project->name_bn : $record->project->name_bn],
            'date' => $record->on_date?->toDateString(), 'due' => $record->due_on?->toDateString(), 'amount' => $hide ? null : $record->amount, 'data' => (object) $data,
            'refs' => (object) array_intersect_key($names, array_flip($this->ids($record))), 'lock_version' => $record->lock_version, 'created_by' => $record->author?->only(['id', 'name']), 'created_at' => Resources::time($record->created_at), 'updated_at' => Resources::time($record->updated_at),
        ];
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $fields, array $data, bool $hide): array
    {
        return array_map(fn (Field $field): mixed => $hide && $field->isMoney() ? null : $data[$field->name] ?? null, $fields);
    }

    /** @return list<string> every record, person and project it points to */
    private function ids(Record $record): array
    {
        $it = Kinds::get($record->kind);
        $ids = [];
        $collect = function (array $fields, array $data) use (&$ids): void {
            foreach ($fields as $field) {
                if (in_array($field->type, ['ref', 'refs', 'person', 'project'], true)) {
                    array_push($ids, ...array_filter((array) ($data[$field->name] ?? [])));
                }
            }
        };
        $collect($it['fields'], $record->data);
        if ($record->relationLoaded('lines')) {
            foreach ($record->lines as $line) {
                $collect($it['lines'][$line->part] ?? [], $line->data);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  Collection<int, Record>  $list
     * @return array<string, array{title: string, kind: string}>
     */
    private function names(Collection $list): array
    {
        return self::titles($list->flatMap($this->ids(...))->unique()->all());
    }

    /**
     * Titles of records, projects and people of this company.
     *
     * @param  array<int, string>  $ids
     * @return array<string, array{title: string, kind: string}>
     */
    public static function titles(array $ids): array
    {
        $names = [];
        foreach (array_chunk($ids, 500) as $some) {
            foreach (Record::query()->withTrashed()->whereIn('id', $some)->get(['id', 'kind', 'title', 'company_id']) as $found) {
                $names[$found->id] = ['title' => Records::shown($found->title), 'kind' => $found->kind];
            }
            foreach (Project::query()->whereIn('id', $some)->get() as $project) {
                $names[$project->id] = ['title' => app()->getLocale() === 'en' ? $project->name_en ?? $project->name_bn : $project->name_bn, 'kind' => 'project'];
            }
        }
        foreach (app(Tenant::class)->company()->users()->whereIn('users.id', $ids)->get(['users.id', 'users.name']) as $user) {
            $names[$user->id] = ['title' => $user->name, 'kind' => 'person'];
        }

        return $names;
    }
}
