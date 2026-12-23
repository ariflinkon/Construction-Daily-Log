<?php

namespace App\Modules\Records;

use App\Models\Company;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordEvent;
use App\Models\RecordFile;
use App\Models\RecordLine;
use App\Models\User;
use App\Modules\Billing\Plans;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Words;
use App\Modules\System\Notifier;
use App\Support\ApiException;
use App\Support\Files;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Makes, changes, moves and finds records of every kind, with the same checks for all of them. */
final class Records
{
    private const MAX_LINES = 500;

    public function __construct(private Tenant $tenant, private Plans $plans, private Compute $compute, private Books $books, private Effects $effects, private Options $options, private Notifier $notifier, private Webhooks $webhooks, private Files $files, private Quota $quota) {}

    /** What this person may find of a kind. */
    public function query(string $kind): Builder
    {
        $it = Kinds::get($kind);
        $me = $this->tenant->user()?->id;
        $query = Record::query()->where('records.kind', $kind);
        $all = $this->tenant->seesEverything();
        $sees = $this->tenant->can($it['see']);
        if (! $sees) {
            // Somebody who may only hand in sees what they handed in.
            return $this->tenant->can($it['write']) ? $query->where('records.created_by', $me) : $query->whereRaw('1 = 0');
        }
        if ($all) {
            return $query;
        }
        $projects = Project::query()->visible()->select('projects.id');
        $companyWide = $it['see'] !== 'money.see';

        return $query->where(fn (Builder $q) => $q->whereIn('records.project_id', $projects)->orWhere('records.created_by', $me)->when($companyWide, fn (Builder $q) => $q->orWhereNull('records.project_id')));
    }

    public function find(string $kind, string $id): Record
    {
        return $this->query($kind)->find($id) ?? throw new ApiException('NOT_FOUND');
    }

    public function mayRead(Record $record): bool
    {
        return $this->query($record->kind)->whereKey($record->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $lines
     */
    public function create(string $kind, ?string $projectId, array $data, array $lines): Record
    {
        $it = Kinds::get($kind);
        $this->plans->require($this->tenant->company(), $kind);
        $this->tenant->authorize($it['write']);
        $project = $this->project($it, $projectId);

        return DB::transaction(function () use ($kind, $it, $project, $data, $lines): Record {
            // Numbers are given out one at a time.
            Company::query()->whereKey($this->tenant->idOrFail())->lockForUpdate()->first();
            $paper = $this->paper($kind, $project, null, $data, $lines);
            $start = $it['steps']['start'];
            // What one may approve need not wait for oneself.
            $status = $start === 'submitted' && in_array($it['flow'], ['check'], true) && $this->tenant->can($it['approve']) ? 'approved' : $start;
            $record = Record::query()->create([
                'kind' => $kind, 'project_id' => $project?->id, 'number' => self::next($kind), 'status' => $status, 'created_by' => $this->tenant->user()?->id, ...$this->columns($paper),
                ...($status === 'approved' ? ['decided_by' => $this->tenant->user()?->id, 'decided_at' => now()] : []),
            ]);
            $this->keepLines($record, $paper->lines);
            $this->finish($record, 'created', null);
            if ($status === 'submitted') {
                $this->tellApprovers($record);
            }

            return $record->refresh();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $lines  null leaves the lines as they are
     */
    public function update(Record $record, array $data, ?array $lines, int $version): Record
    {
        $it = Kinds::get($record->kind);
        $this->plans->require($this->tenant->company(), $record->kind);

        return DB::transaction(function () use ($record, $it, $data, $lines, $version): Record {
            Company::query()->whereKey($this->tenant->idOrFail())->lockForUpdate()->first();
            $record = Record::query()->with('lines')->lockForUpdate()->findOrFail($record->id);
            $this->assertChangeable($record, $it);
            $this->assertVersion($record, $version);
            $before = $this->flat($record);
            // Fields that were not sent stay. Somebody who may not see money cannot change what they do not see.
            $hidden = $this->hidesMoney($record);
            $keep = array_filter($it['fields'], fn (Field $field): bool => ! array_key_exists($field->name, $data) || ($hidden && $field->isMoney()));
            $data = [...$data, ...array_intersect_key($record->data, $keep)];
            $sent = $lines ?? $this->linesOf($record);
            if ($hidden && $lines !== null) {
                $sent = $this->withMoney($record, $sent);
            }
            $paper = $this->paper($record->kind, $record->project_id === null ? null : Project::query()->findOrFail($record->project_id), $record, $data, $sent);
            $record->fill($this->columns($paper));
            $record->lock_version++;
            $record->save();
            if ($lines !== null || $record->kind !== 'checkin') {
                $this->keepLines($record, $paper->lines);
            }
            $record->unsetRelation('lines');
            $changes = $this->difference($before, $this->flat($record));
            $this->finish($record, 'changed', null, $changes);

            return $record->refresh();
        }, 3);
    }

    /** Moves a record to its next step. */
    public function move(Record $record, string $status, int $version, ?string $note = null, ?string $byName = null): Record
    {
        $it = Kinds::get($record->kind);
        $this->plans->require($this->tenant->company(), $record->kind);

        return DB::transaction(function () use ($record, $it, $status, $version, $note, $byName): Record {
            Company::query()->whereKey($this->tenant->idOrFail())->lockForUpdate()->first();
            $record = Record::query()->with('lines')->lockForUpdate()->findOrFail($record->id);
            $this->assertVersion($record, $version);
            if ($byName === null && ! in_array($status, $this->steps($record), true)) {
                throw new ApiException(in_array($status, $it['steps']['to'][$record->status] ?? [], true) ? 'FORBIDDEN' : 'WRONG_STATE');
            }
            $old = $record->status;
            $decides = in_array($status, $it['steps']['decide'], true);
            if ($decides && $this->overLimit($record, $it)) {
                // The first look is written down, and the owner has the last word.
                $record->update(['data' => ['checked_by' => $this->tenant->user()?->name] + $record->data, 'lock_version' => $record->lock_version + 1]);
                $this->event($record, 'checked', null, $note);
                $this->notifier->tell($this->owners(), 'record_over_limit', $this->names($record), $record->id);

                return $record->refresh();
            }
            // Goods or claims may have changed since the draft was written, so the sums are worked out once more.
            if (in_array($status, $it['steps']['effective'], true) && ! in_array($old, $it['steps']['effective'], true)) {
                $paper = $this->paper($record->kind, $record->project, $record, $record->data, $this->linesOf($record));
                $record->fill($this->columns($paper));
                $this->keepLines($record, $paper->lines);
                $record->unsetRelation('lines');
            }
            $data = $record->data;
            $day = now('Asia/Dhaka')->toDateString();
            if ($record->kind === 'cheque') {
                $data['cleared_on'] = $status === 'cleared' ? max($data['cleared_on'] ?? $day, $data['date']) : null;
            } elseif ($record->kind === 'milestone') {
                $data['reached_on'] = $status === 'reached' ? $data['reached_on'] ?? $day : null;
            } elseif ($record->kind === 'rfi' && $status === 'answered' && ($data['answered_on'] ?? null) === null) {
                $data['answered_on'] = $day;
            }
            if ($byName !== null) {
                $data = ['answered_by' => $byName, 'answered_on' => now('Asia/Dhaka')->format('Y-m-d H:i'), 'answer' => $note] + $data;
            }
            if ($old === 'submitted' && $status === 'draft') {
                unset($data['checked_by']);
            }
            $record->fill(['data' => $data, 'status' => $status, 'lock_version' => $record->lock_version + 1]);
            if ($decides) {
                $record->fill(['decided_by' => $this->tenant->user()?->id, 'decided_at' => now()]);
            }
            $record->save();
            $this->finish($record, 'moved', $note, ['status' => [$old, $status]], $byName, $old);
            if ($status === 'submitted' && $old === 'draft') {
                $this->tellApprovers($record);
            } elseif ($byName !== null) {
                $this->notifier->tell($this->owners()->merge($this->author($record))->unique('id'), "client_$status", $this->names($record) + ['name' => $byName], $record->id);
            } elseif ($decides || $old === 'submitted') {
                $this->notifier->tell($this->author($record), $decides && $status !== 'rejected' ? 'record_approved' : 'record_returned', $this->names($record), $record->id);
            }

            return $record->refresh();
        }, 3);
    }

    public function delete(Record $record, int $version): void
    {
        $it = Kinds::get($record->kind);
        DB::transaction(function () use ($record, $it, $version): void {
            Company::query()->whereKey($this->tenant->idOrFail())->lockForUpdate()->first();
            $record = Record::query()->lockForUpdate()->findOrFail($record->id);
            $this->assertChangeable($record, $it);
            $this->assertVersion($record, $version);
            $used = Record::query()->where(fn (Builder $query) => $query->where('party_id', $record->id)->orWhere('item_id', $record->id)->orWhere('ref_id', $record->id)->orWhere('data->account', $record->id)->orWhere('data->to_account', $record->id)->orWhere('data->phase', $record->id))->exists()
                || RecordLine::query()->where('ref_id', $record->id)->whereIn('record_id', Record::query()->select('id'))->exists();
            if ($used) {
                throw new ApiException('IN_USE');
            }
            $record->delete();
            $this->finish($record, 'deleted', null);
        }, 3);
    }

    /** @return Collection<int, RecordFile> */
    public function addFile(Record $record, string $name, string $bytes): RecordFile
    {
        $it = Kinds::get($record->kind);
        $this->plans->require($this->tenant->company(), $record->kind);
        if (! $it['files']) {
            throw new ApiException('WRONG_STATE');
        }
        if (! $this->mayWrite($record, $it)) {
            throw new ApiException('FORBIDDEN');
        }
        if ($record->files()->count() >= 20) {
            throw new ApiException('PHOTO_LIMIT_REACHED', ['limit' => 20]);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($mime === 'application/pdf' && str_starts_with($bytes, '%PDF-')) {
            $extension = 'pdf';
        } else {
            // A picture is drawn again, so nothing hidden comes along, not even the place where it was taken.
            $bytes = self::jpeg($bytes);
            [$mime, $extension] = ['image/jpeg', 'jpg'];
        }
        $this->quota->take($this->tenant->company(), Quota::STORAGE, strlen($bytes), 'record_file', $record->id);
        try {
            $path = $this->files->put('records', $extension, $bytes);
        } catch (\Throwable $error) {
            $this->quota->giveBack($this->tenant->company(), Quota::STORAGE, strlen($bytes), 'all', 'record_file', $record->id);
            throw $error;
        }
        $name = mb_substr(trim((string) preg_replace('/[\x00-\x1f\/\\\\]+/u', ' ', pathinfo($name, PATHINFO_FILENAME))) ?: 'file', 0, 120).".$extension";
        $file = RecordFile::query()->create(['record_id' => $record->id, 'name' => $name, 'mime' => $mime, 'bytes' => strlen($bytes), 'path' => $path, 'created_by' => $this->tenant->user()?->id]);
        $this->event($record, 'file_added', null, $name);

        return $file;
    }

    public function removeFile(RecordFile $file): void
    {
        $record = $file->record;
        $it = Kinds::get($record->kind);
        $this->assertChangeable($record, $it);
        $file->delete();
        $this->files->delete($file->path);
        $this->quota->giveBack($this->tenant->company(), Quota::STORAGE, $file->bytes, 'all', 'record_file_removed', $record->id);
        $this->event($record, 'file_removed', null, $file->name);
    }

    /** At most 2000 pixels on the longer side, the right way up. */
    private static function jpeg(string $bytes): string
    {
        $image = Files::image($bytes, ['image/jpeg', 'image/png', 'image/webp'], 50_000_000);
        $long = max(imagesx($image), imagesy($image));
        if ($long > 2000) {
            $image = imagescale($image, (int) round(imagesx($image) * 2000 / $long), (int) round(imagesy($image) * 2000 / $long), IMG_BICUBIC);
        }
        $sheet = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($sheet, 0, 0, (int) imagecolorallocate($sheet, 255, 255, 255));
        imagecopy($sheet, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        ob_start();
        imagejpeg($sheet, null, 84);

        return (string) ob_get_clean();
    }

    /** The steps this person may take from here. @return list<string> */
    public function steps(Record $record): array
    {
        $it = Kinds::get($record->kind);
        $decide = $it['steps']['decide'];
        $approves = $this->tenant->can($it['approve']);
        $writes = $this->mayWrite($record, $it);

        return array_values(array_filter($it['steps']['to'][$record->status] ?? [], fn (string $to): bool => in_array($to, $decide, true) || in_array($record->status, $decide, true) ? $approves : $writes));
    }

    public function mayChange(Record $record): bool
    {
        $it = Kinds::get($record->kind);

        return $this->mayWrite($record, $it) && ! in_array($record->status, $it['steps']['locked'], true) && ! ($record->kind === 'checkin' && $record->created_by !== $this->tenant->user()?->id);
    }

    /** Prices are for those who may see money, and for whoever wrote them. */
    public function hidesMoney(Record $record): bool
    {
        return ! $this->tenant->can('money.see') && $record->created_by !== $this->tenant->user()?->id;
    }

    /** The next number of a kind. Deleted numbers are not used again. */
    public static function next(string $kind): int
    {
        return (int) Record::query()->withTrashed()->where('kind', $kind)->max('number') + 1;
    }

    /** @param array<string, mixed> $it */
    private function mayWrite(Record $record, array $it): bool
    {
        return $this->tenant->can($it['write']) || ($this->tenant->can('money.see') && $it['approve'] === 'money.see');
    }

    /** @param array<string, mixed> $it */
    private function assertChangeable(Record $record, array $it): void
    {
        if (! $this->mayWrite($record, $it) || ($record->kind === 'checkin' && $record->created_by !== $this->tenant->user()?->id)) {
            throw new ApiException('FORBIDDEN');
        }
        if (in_array($record->status, $it['steps']['locked'], true)) {
            throw new ApiException('RECORD_LOCKED');
        }
    }

    private function assertVersion(Record $record, int $version): void
    {
        if ($record->lock_version !== $version) {
            throw new ApiException('CONFLICT', ['current' => ['lock_version' => $record->lock_version, 'status' => $record->status]]);
        }
    }

    /** @param array<string, mixed> $it */
    private function project(array $it, ?string $id): ?Project
    {
        if ($it['scope'] === 'company') {
            return null;
        }
        if ($id === null) {
            if ($it['scope'] === 'project') {
                throw ValidationException::withMessages(['project_id' => __('records.refusals.project')]);
            }

            return null;
        }

        return Project::query()->visible()->find($id) ?? throw new ApiException('NOT_FOUND');
    }

    /**
     * Checks everything that was sent against the fields of the kind, and works out the rest.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $lines
     */
    private function paper(string $kind, ?Project $project, ?Record $record, array $data, array $lines): Paper
    {
        $it = Kinds::get($kind);
        $rules = $names = [];
        $open = fn (array $fields): array => array_filter($fields, fn (Field $field): bool => ! $field->computed);
        foreach ($open($it['fields']) as $field) {
            $rules["data.{$field->name}"] = $field->rules();
            $names["data.{$field->name}"] = Kinds::label($kind, $field->name);
            if (in_array($field->type, ['refs', 'words'], true)) {
                $rules["data.{$field->name}.*"] = $field->type === 'refs' ? ['uuid'] : ['string', 'max:40'];
            }
        }
        foreach ($it['lines'] as $part => $fields) {
            $lines[$part] = array_values(array_filter((array) ($lines[$part] ?? []), 'is_array'));
            // A list a paper cannot be without. The plan of instalments may be empty.
            $rules["lines.$part"] = [$part === 'plan' ? 'nullable' : 'required', 'array', 'max:'.self::MAX_LINES];
            $names["lines.$part"] = (string) __("records.parts.$kind.$part");
            foreach ($open($fields) as $field) {
                $rules["lines.$part.*.{$field->name}"] = $field->rules();
                $names["lines.$part.*.{$field->name}"] = Kinds::label($kind, $field->name, true);
            }
        }
        $data = array_map(fn (mixed $value): mixed => is_string($value) ? $this->digits($value) : $value, $data);
        Validator::make(['data' => $data, 'lines' => $lines], $rules, [], $names)->validate();
        $clean = [];
        foreach ($open($it['fields']) as $field) {
            $clean[$field->name] = $field->clean($data[$field->name] ?? null);
        }
        $kept = [];
        foreach ($it['lines'] as $part => $fields) {
            $kept[$part] = array_map(function (array $line) use ($fields, $open): array {
                $row = [];
                foreach ($open($fields) as $field) {
                    $row[$field->name] = $field->clean($line[$field->name] ?? null);
                }

                return $row;
            }, $lines[$part]);
        }
        $paper = new Paper($kind, $project, $record, $clean, $kept, $this->refs($it, $project, $clean, $kept));
        $this->compute->run($paper);

        return $paper;
    }

    /** Bangla digits in a date or a number are as good as others. */
    private function digits(string $value): string
    {
        $plain = strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return preg_match('/^[\d.,\- ]+$/', $plain) && preg_match('/\p{Bengali}/u', $value) ? $plain : $value;
    }

    /**
     * Every record that is pointed to. It must exist in this company, be of the right kind, and belong to the same project if it belongs to one.
     *
     * @param  array<string, mixed>  $it
     * @param  array<string, mixed>  $data
     * @param  array<string, list<array<string, mixed>>>  $lines
     * @return array<string, Record>
     */
    private function refs(array $it, ?Project $project, array $data, array $lines): array
    {
        $wanted = [];
        $collect = function (Field $field, mixed $value, string $at) use (&$wanted): void {
            foreach (array_filter((array) $value) as $id) {
                if (in_array($field->type, ['ref', 'refs', 'person', 'project'], true)) {
                    $wanted[] = [$field, $id, $at];
                }
            }
        };
        foreach ($it['fields'] as $field) {
            $collect($field, $data[$field->name] ?? null, "data.{$field->name}");
        }
        foreach ($it['lines'] as $part => $fields) {
            foreach ($lines[$part] as $n => $line) {
                foreach ($fields as $field) {
                    $collect($field, $line[$field->name] ?? null, "lines.$part.$n.{$field->name}");
                }
            }
        }
        $records = Record::query()->with('lines')->findMany(array_unique(array_map(fn (array $one): string => $one[1], array_filter($wanted, fn (array $one): bool => str_starts_with($one[0]->type, 'ref')))))->keyBy('id');
        $people = $this->tenant->company()->users()->pluck('users.id')->flip();
        $projects = Project::query()->visible()->pluck('id')->flip();
        foreach ($wanted as [$field, $id, $at]) {
            $right = match ($field->type) {
                'person' => $people->has($id), 'project' => $projects->has($id),
                default => ($found = $records[$id] ?? null) !== null && in_array($found->kind, $field->options, true)
                    && (in_array(Kinds::get($found->kind)['scope'], ['company', 'either'], true) || $found->project_id === $project?->id || $project === null),
            };
            if (! $right) {
                throw ValidationException::withMessages([$at => __('records.refusals.unknown')]);
            }
        }

        return $records->all();
    }

    /** @return array<string, mixed> the columns that are copies of the data */
    private function columns(Paper $paper): array
    {
        $it = Kinds::get($paper->kind);
        $data = $paper->data;
        $extra = array_intersect_key($paper->record->data ?? [], ['checked_by' => 1]);

        return [
            'title' => $this->title($it, $paper), 'data' => $data + $extra, 'on_date' => $data[$it['date']] ?? null, 'due_on' => $it['due'] === null ? null : $data[$it['due']] ?? null,
            'party_id' => $data['party'] ?? null, 'item_id' => $data['item'] ?? null, 'ref_id' => $it['ref'] === null ? null : $data[$it['ref']] ?? null, 'amount' => isset($it['fields']['amount']) ? $data['amount'] ?? null : null,
        ];
    }

    /** @param array<string, mixed> $it */
    private function title(array $it, Paper $paper): string
    {
        $parts = [];
        foreach ($it['title'] as $name) {
            $value = $paper->data[$name] ?? null;
            $parts[] = match (true) {
                $value === null => null, $it['fields'][$name]->type === 'ref' => $paper->ref($value)?->title,
                // Kept as a word of the lists, so it can be shown in the reader's language.
                $it['fields'][$name]->type === 'pick' => "@$value", default => (string) $value,
            };
        }

        return mb_substr(implode(' · ', array_filter($parts)) ?: $it['name'], 0, 240);
    }

    /** The title in the reader's language. */
    public static function shown(string $title): string
    {
        $words = new Words($language = app()->getLocale() === 'en' ? 'en' : 'bn', $language);
        $title = (string) preg_replace_callback('/(?<=^| · )\d{4}-\d\d-\d\d(?=$| · )/', fn (array $match): string => $words->date($match[0]), $title);

        return (string) preg_replace_callback('/(^| · )@([a-z0-9_]+)/', fn (array $match): string => $match[1].Kinds::option($match[2]), $title);
    }

    /** @param array<string, list<array<string, mixed>>> $lines */
    private function keepLines(Record $record, array $lines): void
    {
        $it = Kinds::get($record->kind);
        // The lines keep their ids where they can: bills point to lines of an order.
        $old = RecordLine::query()->where('record_id', $record->id)->orderBy('position')->get()->groupBy('part');
        foreach ($it['lines'] as $part => $fields) {
            $first = collect($fields)->first(fn (Field $field): bool => $field->type === 'ref');
            $had = $old[$part] ?? collect();
            foreach ($lines[$part] ?? [] as $n => $data) {
                $values = ['position' => $n + 1, 'ref_id' => $first === null ? null : $data[$first->name] ?? null, 'amount' => $data['amount'] ?? null, 'data' => $data];
                isset($had[$n]) ? $had[$n]->update($values) : RecordLine::query()->create($values + ['record_id' => $record->id, 'part' => $part]);
            }
            $had->slice(count($lines[$part] ?? []))->each->delete();
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function linesOf(Record $record): array
    {
        return $record->lines->groupBy('part')->map(fn (Collection $lines): array => $lines->map(fn (RecordLine $line): array => $line->data)->values()->all())->all();
    }

    /**
     * Puts the prices back that this person could not see.
     *
     * @param  array<string, mixed>  $sent
     * @return array<string, mixed>
     */
    private function withMoney(Record $record, array $sent): array
    {
        $old = $this->linesOf($record);
        foreach (Kinds::get($record->kind)['lines'] as $part => $fields) {
            $first = collect($fields)->first(fn (Field $field): bool => $field->type === 'ref')?->name;
            $money = array_filter($fields, fn (Field $field): bool => $field->isMoney() && ! $field->computed);
            foreach ($sent[$part] ?? [] as $n => $line) {
                $same = $first === null ? $old[$part][$n] ?? [] : collect($old[$part] ?? [])->firstWhere($first, $line[$first] ?? null) ?? [];
                $sent[$part][$n] = [...(array) $line, ...array_map(fn (Field $field) => $same[$field->name] ?? null, $money)];
            }
        }

        return $sent;
    }

    /** @param array<string, array{mixed, mixed}>|null $changes */
    private function finish(Record $record, string $action, ?string $note, ?array $changes = null, ?string $byName = null, ?string $old = null): void
    {
        $this->books->write($record);
        $this->effects->after($record, $old);
        $this->event($record, $action, $changes, $note, $byName);
        $this->webhooks->tell('record.'.$action, $record);
    }

    /** @param array<string, array{mixed, mixed}>|null $changes */
    private function event(Record $record, string $action, ?array $changes = null, ?string $note = null, ?string $byName = null): void
    {
        RecordEvent::query()->create([
            'record_id' => $record->id, 'kind' => $record->kind, 'label' => Kinds::code($record->kind, $record->number).' '.$record->title, 'user_id' => $this->tenant->user()?->id, 'by_name' => $byName ?? $this->tenant->user()?->name,
            'action' => $action, 'changes' => $changes === [] ? null : $changes, 'note' => $note === null ? null : mb_substr($note, 0, 500), 'created_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function flat(Record $record): array
    {
        $flat = $record->data;
        foreach ($record->load('lines')->lines as $line) {
            foreach ($line->data as $name => $value) {
                $flat["{$line->part}.{$line->position}.$name"] = $value;
            }
        }

        return $flat;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{mixed, mixed}>
     */
    private function difference(array $before, array $after): array
    {
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $name) {
            [$old, $new] = [$before[$name] ?? null, $after[$name] ?? null];
            // The same number in another form is no change.
            if ($old != $new && $name !== 'history') {
                $changes[$name] = [$old, $new];
            }
        }

        return array_slice($changes, 0, 60, true);
    }

    /** @param array<string, mixed> $it */
    private function overLimit(Record $record, array $it): bool
    {
        $limit = $this->options->get('approval_limit');

        return $it['approve'] === 'money.approve' && $limit !== null && $this->plans->has($this->tenant->company(), 'limits') && $this->tenant->user() !== null && $this->tenant->role() !== 'owner' && ($record->amount ?? 0) > $limit;
    }

    private function tellApprovers(Record $record): void
    {
        $right = Kinds::get($record->kind)['approve'];
        $assigned = DB::table('project_user')->where('project_id', $record->project_id)->pluck('user_id')->flip();
        $people = $this->tenant->company()->users()->get()->filter(fn (User $user): bool => Tenant::allows($right, $user->pivot->role, (bool) $user->pivot->can_approve, (bool) $user->pivot->can_money)
            && (in_array($user->pivot->role, ['owner', 'manager', 'accountant'], true) || $assigned->has($user->id)));
        $this->notifier->tell($people, 'record_submitted', $this->names($record), $record->id);
    }

    /** @return Collection<int, User> */
    private function owners(): Collection
    {
        return $this->tenant->company()->users()->wherePivot('role', 'owner')->get()->toBase();
    }

    /** @return Collection<int, User> */
    private function author(Record $record): Collection
    {
        return $this->tenant->company()->users()->whereKey($record->created_by)->get()->toBase();
    }

    /** @return array<string, string> */
    private function names(Record $record): array
    {
        return ['kind' => $record->kind, 'code' => Kinds::code($record->kind, $record->number), 'title' => Str::limit($record->title, 80), 'project' => $record->project->code ?? ''];
    }
}
