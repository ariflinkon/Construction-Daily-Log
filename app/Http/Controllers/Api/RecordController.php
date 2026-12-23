<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Record;
use App\Models\RecordEvent;
use App\Models\RecordFile;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Prefill;
use App\Modules\Records\RecordPdf;
use App\Modules\Records\Records;
use App\Modules\Records\Show;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** One door for every kind of record. What a kind may hold is in App\Modules\Records\Kinds. */
class RecordController extends Controller
{
    public function __construct(private Records $records, private Show $show, private Tenant $tenant) {}

    public function kinds(): JsonResponse
    {
        // The phone app has no page of the server to say what this person may open.
        $may = fn (string $kind): array => ['see' => $this->tenant->can(Kinds::get($kind)['see']) || $this->tenant->can(Kinds::get($kind)['write']), 'write' => $this->tenant->can(Kinds::get($kind)['write'])];

        return Api::ok(['kinds' => array_map(fn (string $kind): array => Kinds::describe($kind) + $may($kind), Kinds::names())]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(Kinds::names())]] + self::filters());
        $page = self::filter($this->records->query($data['kind']), $data)->with(['project', 'author:id,name'])->cursorPaginate(50);

        return Api::ok(['items' => $this->show->lines(collect($page->items())), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    /** @return array<string, mixed> */
    public static function filters(): array
    {
        return ['project_id' => 'nullable|uuid', 'status' => 'nullable|string|max:16', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:80', 'party_id' => 'nullable|uuid', 'ref_id' => 'nullable|uuid'];
    }

    /** @param array<string, mixed> $data */
    public static function filter(Builder $query, array $data): Builder
    {
        $kind = $data['kind'];
        $order = Kinds::get($kind)['order'];

        return $query
            ->when($data['project_id'] ?? null, fn (Builder $q, string $id) => $q->where('records.project_id', $id))->when($data['status'] ?? null, fn (Builder $q, string $status) => $q->where('records.status', $status))
            ->when($data['from'] ?? null, fn (Builder $q, string $day) => $q->whereDate('on_date', '>=', $day))->when($data['to'] ?? null, fn (Builder $q, string $day) => $q->whereDate('on_date', '<=', $day))
            ->when($data['party_id'] ?? null, fn (Builder $q, string $id) => $q->where('party_id', $id))->when($data['ref_id'] ?? null, fn (Builder $q, string $id) => $q->where('ref_id', $id))
            ->when($data['q'] ?? null, function (Builder $q, string $words): void {
                $number = preg_match('/^(?:[A-Za-z]+-)?0*(\d{1,9})$/', trim($words), $match) ? (int) $match[1] : null;
                $like = '%'.addcslashes(trim($words), '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->where('title', 'like', $like)->when($number, fn (Builder $n) => $n->orWhere('number', $number)));
            })
            // Masters read best by name, a plan by its order, and papers with the newest first.
            ->when($order === 'number', fn (Builder $q) => $q->orderBy('number'))->when($order === 'on_date', fn (Builder $q) => $q->orderBy('on_date'))
            ->when($order === null && ! isset(Kinds::get($kind)['fields'][Kinds::get($kind)['date']]), fn (Builder $q) => $q->orderBy('title'))
            ->when($order === null && isset(Kinds::get($kind)['fields'][Kinds::get($kind)['date']]), fn (Builder $q) => $q->orderByDesc('on_date'))->orderByDesc('records.id');
    }

    /** Short names for choosing one in a form. */
    public function choices(Request $request): JsonResponse
    {
        $data = $request->validate(['kinds' => 'required|string|max:100', 'project_id' => 'nullable|uuid', 'q' => 'nullable|string|max:80', 'type' => 'nullable|string|max:24']);
        $items = [];
        foreach (array_intersect(explode(',', $data['kinds']), Kinds::names()) as $kind) {
            $it = Kinds::get($kind);
            $query = self::filter($this->records->query($kind), ['kind' => $kind, 'q' => $data['q'] ?? null])
                ->when($it['scope'] !== 'company' && isset($data['project_id']), fn (Builder $q) => $q->where(fn (Builder $in) => $in->where('records.project_id', $data['project_id'])->when($it['scope'] === 'either', fn (Builder $i) => $i->orWhereNull('records.project_id'))))
                ->when($kind === 'party' && isset($data['type']), fn (Builder $q) => $q->where('data->type', $data['type']))
                ->when($kind === 'drawing', fn (Builder $q) => $q->where('records.status', 'current'));
            foreach ($query->limit(500)->get() as $record) {
                if (($record->data['active'] ?? true) === false && in_array($kind, ['worker', 'staff'], true)) {
                    continue;
                }
                $hide = $this->records->hidesMoney($record);
                $items[] = ['id' => $record->id, 'kind' => $kind, 'title' => Records::shown($record->title), 'number' => Kinds::code($kind, $record->number), 'unit' => $record->data['unit'] ?? null, 'rate' => $hide ? null : $record->data['rate'] ?? $record->data['wage'] ?? null, 'type' => $record->data['type'] ?? $record->data['trade'] ?? null, 'status' => $record->status];
            }
        }

        return Api::ok(['items' => $items]);
    }

    /** A new record with everything filled in that is known already. */
    public function prefill(Request $request, Prefill $prefill): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(Kinds::names())], 'project_id' => 'nullable|uuid', 'from_id' => 'nullable|uuid', 'template' => 'nullable|string|max:24', 'language' => 'nullable|in:bn,en']);
        $filled = $prefill->of($data['kind'], $data['project_id'] ?? null, $data['from_id'] ?? null, $data['template'] ?? null, $data['language'] ?? app()->getLocale());

        return Api::ok(['data' => (object) $filled['data'], 'lines' => (object) $filled['lines'], 'refs' => (object) $filled['refs']]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(Kinds::names())], 'project_id' => 'nullable|uuid', 'data' => 'present|array', 'lines' => 'sometimes|array']);

        return Api::ok($this->show->full($this->records->create($data['kind'], $data['project_id'] ?? null, $request->input('data'), $request->input('lines', []))), 201);
    }

    public function show(Record $record): JsonResponse
    {
        return Api::ok($this->show->full($record));
    }

    public function update(Request $request, Record $record): JsonResponse
    {
        $data = $request->validate(['data' => 'present|array', 'lines' => 'sometimes|array', 'lock_version' => 'required|integer']);

        return Api::ok($this->show->full($this->records->update($record, $request->input('data'), $request->input('lines'), $data['lock_version'])));
    }

    public function move(Request $request, Record $record): JsonResponse
    {
        $data = $request->validate(['status' => 'required|string|max:16', 'note' => 'nullable|string|max:500', 'lock_version' => 'required|integer']);

        return Api::ok($this->show->full($this->records->move($record, $data['status'], $data['lock_version'], $data['note'] ?? null)));
    }

    public function destroy(Request $request, Record $record): JsonResponse
    {
        $this->records->delete($record, $request->validate(['lock_version' => 'required|integer'])['lock_version']);

        return Api::ok();
    }

    public function history(Record $record): JsonResponse
    {
        $hide = $this->records->hidesMoney($record);

        return Api::ok(['events' => RecordEvent::query()->where('record_id', $record->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()->map(fn (RecordEvent $event): array => $this->show->event($event, $hide))->all()]);
    }

    public function addFile(Request $request, Record $record): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:'.(Kinds::get($record->kind)['big'] ? 25600 : 12288)]);
        $this->records->addFile($record, $data['file']->getClientOriginalName(), $data['file']->getContent());

        return Api::ok($this->show->full($record), 201);
    }

    public function file(Request $request, RecordFile $file, Files $files): Response
    {
        return $files->send($file->path, $file->mime, $file->name, ! $request->boolean('download'));
    }

    public function removeFile(RecordFile $file): JsonResponse
    {
        $record = $file->record;
        $this->records->removeFile($file);

        return Api::ok($this->show->full($record->refresh()));
    }

    public function pdf(Request $request, Record $record, RecordPdf $pdf): Response
    {
        $language = $request->validate(['language' => 'nullable|in:bn,en'])['language'] ?? $this->tenant->company()->profile->report_language ?? 'bn';
        if (Kinds::get($record->kind)['pdf'] === null) {
            throw new ApiException('NOT_FOUND');
        }
        [$bytes, $name] = $pdf->of($record, $language);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"$name\"", 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
