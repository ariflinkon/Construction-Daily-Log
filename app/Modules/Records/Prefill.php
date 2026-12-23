<?php

namespace App\Modules\Records;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Ledger;
use App\Modules\Reports\Sheets;
use App\Modules\Reports\Words;
use Carbon\CarbonImmutable;

/** Fills a new form with what the app knows already. A person sees everything and saves it; nothing is written here. */
final class Prefill
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $lines = [];

    public function __construct(private Tenant $tenant, private Records $records, private Options $options, private Ledger $ledger) {}

    /** @return array{data: array<string, mixed>, lines: array<string, mixed>, refs: array<string, mixed>} */
    public function of(string $kind, ?string $projectId, ?string $from, ?string $template, string $language): array
    {
        $it = Kinds::get($kind);
        $this->tenant->authorize($it['write']);
        $project = $projectId === null || $it['scope'] === 'company' ? null : Project::query()->visible()->findOrFail($projectId);
        $source = $from === null ? null : $this->source($from);
        [$this->data, $this->lines] = [[], []];
        $today = now('Asia/Dhaka')->toDateString();
        foreach ($it['fields'] as $name => $field) {
            $this->data[$name] = match (true) {
                $field->computed => null, $name === $it['date'] && $field->type === 'date' && $field->required => $today,
                $name === 'urgency' => 'normal', $name === 'pay' && $kind !== 'service' => 'paid', $name === 'active' => true, $name === 'type' && $kind === 'advance' => 'khoraki', $name === 'month' => now('Asia/Dhaka')->format('Y-m'),
                $name === 'account' && $field->required => $this->onlyAccount($project), $name === 'language' => $language, in_array($name, ['tds', 'vds', 'vat', 'retention'], true) && $field->type === 'percent' => $this->options->get($name), default => null,
            };
        }
        $method = 'of'.str_replace('_', '', ucwords($kind, '_'));
        if (method_exists($this, $method)) {
            $this->$method($project, $source, $template, $language);
        }
        $ids = [];
        array_walk_recursive($this->data, function (mixed $value) use (&$ids): void {
            $ids[] = $value;
        });
        array_walk_recursive($this->lines, function (mixed $value) use (&$ids): void {
            $ids[] = $value;
        });
        $ids = array_values(array_unique(array_filter($ids, fn (mixed $value): bool => is_string($value) && strlen($value) === 36)));

        return ['data' => array_intersect_key($this->data, $it['fields']), 'lines' => $this->lines, 'refs' => Show::titles($ids)];
    }

    private function source(string $id): ?Record
    {
        $record = Record::query()->with('lines')->find($id);

        return $record !== null && $this->records->mayRead($record) ? $record : null;
    }

    private function onlyAccount(?Project $project): ?string
    {
        $mine = Record::query()->where('kind', 'account')->where('project_id', $project?->id)->limit(2)->pluck('id');

        return count($mine) === 1 ? $mine[0] : (count($all = Record::query()->where('kind', 'account')->limit(2)->pluck('id')) === 1 ? $all[0] : null);
    }

    private function contract(?Project $project): ?Record
    {
        return $project === null ? null : Record::query()->where('kind', 'contract')->where('project_id', $project->id)->first();
    }

    /** @return list<array<string, mixed>> */
    private function copy(?Record $source, string $part, string ...$fields): array
    {
        return $source === null ? [] : $source->lines->where('part', $part)->map(fn (RecordLine $line): array => array_intersect_key($line->data, array_flip($fields)))->values()->all();
    }

    private function ofBill(?Project $project): void
    {
        $contract = $this->contract($project);
        foreach (['party', 'retention', 'tds', 'vds'] as $name) {
            $this->data[$name] = $contract->data[$name] ?? $this->data[$name];
        }
        if ($project === null) {
            return;
        }
        // Measured work comes first. Without a measurement book the approved progress is taken.
        $sums = fn (string $book): array => Posting::query()->where('book', $book)->where('project_id', $project->id)->groupBy('subject_id')->selectRaw('subject_id, sum(qty) as q')->toBase()->pluck('q', 'subject_id')->all();
        [$measured, $work, $billed] = [$sums('measured'), $sums('work'), $sums('billed')];
        $this->lines['work'] = [];
        foreach (Record::query()->where('kind', 'boq')->where('project_id', $project->id)->orderBy('number')->get() as $item) {
            $new = Num::round(($measured[$item->id] ?? $work[$item->id] ?? 0) - ($billed[$item->id] ?? 0), 3);
            if ($new > 0) {
                $this->lines['work'][] = ['boq' => $item->id, 'about' => trim(($item->data['item_no'] ?? '').' '.$item->data['about']), 'unit' => $item->data['unit'], 'qty' => $new, 'rate' => $item->data['rate']];
            }
        }
        $gross = Num::sum(array_map(fn (array $line): int|float => Num::times($line['qty'], $line['rate']), $this->lines['work']));
        $this->data['advance_cut'] = ($contract->data['advance_cut'] ?? null) === null || $gross == 0 ? null : Num::percent($gross, $contract->data['advance_cut']);
    }

    private function ofSubbill(?Project $project, ?Record $order): void
    {
        if ($order?->kind !== 'subcontract') {
            return;
        }
        $this->data['subcontract'] = $order->id;
        $this->data['retention'] = $order->data['retention'] ?? $this->data['retention'];
        $this->lines['work'] = $order->lines->where('part', 'work')->map(fn (RecordLine $line): array => ['source' => $line->id, 'about' => $line->data['about'], 'unit' => $line->data['unit'], 'qty' => 0, 'rate' => $line->data['rate']])->values()->all();
    }

    private function ofQuote(?Project $project, ?Record $requisition): void
    {
        if ($requisition?->kind === 'requisition') {
            $this->data['requisition'] = $requisition->id;
            $this->lines['items'] = $this->copy($requisition, 'items', 'item', 'qty');
        }
    }

    private function ofOrder(?Project $project, ?Record $source): void
    {
        if ($source?->kind === 'quote') {
            $this->data = ['party' => $source->data['party'], 'requisition' => $source->data['requisition'], 'transport' => $source->data['transport']] + $this->data;
            $this->lines['items'] = $this->copy($source, 'items', 'item', 'qty', 'rate');
        } elseif ($source?->kind === 'requisition') {
            $this->data = ['requisition' => $source->id, 'delivery_on' => $source->data['needed']] + $this->data;
            $this->lines['items'] = $this->copy($source, 'items', 'item', 'qty');
        }
        $this->data['delivery_to'] = $project?->location;
    }

    private function ofGrn(?Project $project, ?Record $order): void
    {
        if ($order?->kind !== 'order') {
            return;
        }
        $this->data = ['party' => $order->data['party'], 'order' => $order->id] + $this->data;
        $came = self::received($order->id);
        foreach ($order->lines->where('part', 'items') as $line) {
            $rest = Num::round($line->data['qty'] - ($came[$line->ref_id] ?? 0), 3);
            if ($rest > 0) {
                $this->lines['items'][] = ['item' => $line->ref_id, 'sent' => $rest, 'qty' => $rest, 'rate' => $line->data['rate']];
            }
        }
    }

    /** What already came in on an order, by item. @return array<string, int|float> */
    public static function received(string $order): array
    {
        $sums = [];
        foreach (RecordLine::query()->whereIn('record_id', Record::query()->where('kind', 'grn')->where('ref_id', $order)->select('id'))->get() as $line) {
            $sums[$line->ref_id] = Num::sum([$sums[$line->ref_id] ?? 0, $line->data['qty']], 3);
        }

        return $sums;
    }

    private function ofAttendance(?Project $project): void
    {
        $workers = Record::query()->where('kind', 'worker')->where(fn ($query) => $query->whereNull('project_id')->orWhere('project_id', $project?->id))->orderBy('title')->get()->filter(fn (Record $worker): bool => $worker->data['active'] ?? true);
        $this->lines['workers'] = $workers->map(fn (Record $worker): array => ['worker' => $worker->id, 'day' => 'full', 'overtime' => null, 'wage' => $worker->data['wage'], 'overtime_rate' => null])->values()->all();
    }

    private function ofPayroll(): void
    {
        $month = CarbonImmutable::parse($this->data['month'].'-01');
        $this->data['date'] = $month->endOfMonth()->toDateString();
        $leaves = Record::query()->where('kind', 'leave')->where('status', 'approved')->whereDate('on_date', '<=', $month->endOfMonth())->get()->filter(fn (Record $leave): bool => $leave->data['type'] === 'unpaid' && $leave->data['date'] >= $month->toDateString())->groupBy('party_id');
        $this->lines['people'] = Record::query()->where('kind', 'staff')->orderBy('title')->get()->filter(fn (Record $staff): bool => $staff->data['active'] ?? true)->map(function (Record $staff) use ($leaves, $month): array {
            $absent = Num::sum(($leaves[$staff->id] ?? collect())->map(fn (Record $leave) => $leave->data['days']), 1);

            return ['staff' => $staff->id, 'project' => null, 'basic' => $staff->data['salary'], 'allowance' => $staff->data['allowance'], 'bonus' => null, 'absent' => $absent ?: null, 'deduct' => $absent > 0 ? Num::round($staff->data['salary'] / $month->daysInMonth * $absent, 2) : null];
        })->values()->all();
    }

    private function ofInvoice(?Project $project, ?Record $offer): void
    {
        $this->data['party'] = $this->contract($project)->data['party'] ?? null;
        if ($offer?->kind === 'quotation') {
            $this->data = array_intersect_key($offer->data, array_flip(['party', 'about', 'discount', 'vat', 'terms'])) + $this->data;
            $this->lines['work'] = $this->copy($offer, 'work', 'about', 'unit', 'qty', 'rate');
        }
    }

    private function ofQuotation(?Project $project, ?Record $old): void
    {
        if ($old?->kind === 'quotation') {
            $this->data = array_intersect_key($old->data, array_flip(['party', 'about', 'discount', 'vat', 'terms'])) + $this->data;
            $this->lines['work'] = $this->copy($old, 'work', 'about', 'unit', 'qty', 'rate');
        }
    }

    private function ofPriceAdjustment(?Project $project, ?Record $bill): void
    {
        $this->data['party'] = $this->contract($project)->data['party'] ?? null;
        if ($bill?->kind === 'bill') {
            $this->data = ['bill' => $bill->id, 'party' => $bill->data['party'], 'base' => $bill->data['gross']] + $this->data;
        }
    }

    private function ofCollection(?Project $project, ?Record $paper): void
    {
        if ($paper !== null && in_array($paper->kind, ['bill', 'invoice', 'sale'], true)) {
            $this->data = ['party' => $paper->data['party'], 'purpose' => $paper->kind === 'sale' ? 'instalment' : 'for_bill', 'against' => $paper->id, 'amount' => $paper->kind === 'sale' ? null : $paper->data['amount']] + $this->data;
        }
    }

    private function ofPayment(?Project $project, ?Record $paper): void
    {
        if ($paper !== null && in_array($paper->kind, ['subbill', 'grn', 'order'], true)) {
            $this->data = ['party' => $paper->data['party'], 'purpose' => $paper->kind === 'order' ? 'advance' : 'for_bill', 'against' => $paper->id, 'amount' => $paper->kind === 'order' ? null : $paper->data['amount']] + $this->data;
        }
    }

    private function ofRateAnalysis(?Project $project, ?Record $item): void
    {
        if ($item?->kind === 'boq') {
            $this->data = ['boq' => $item->id, 'about' => mb_substr($item->data['about'], 0, 200), 'unit' => $item->data['unit'], 'output' => 1] + $this->data;
        }
    }

    private function ofMeasurement(?Project $project, ?Record $item): void
    {
        if ($item?->kind === 'boq') {
            $this->data['boq'] = $item->id;
        }
    }

    private function ofChecklist(?Project $project, ?Record $form, ?string $template): void
    {
        if ($form?->kind === 'checklist_form') {
            $this->data = ['form' => $form->id, 'name' => $form->data['name']] + $this->data;
            $this->lines['points'] = $this->copy($form, 'points', 'about');
        } elseif ($template !== null) {
            $ready = Templates::checklist($template);
            $this->data['name'] = $ready['name'];
            $this->lines['points'] = array_map(fn (string $point): array => ['about' => $point], $ready['points']);
        }
    }

    private function ofChecklistForm(?Project $project, ?Record $form, ?string $template): void
    {
        if ($template !== null) {
            $ready = Templates::checklist($template);
            $this->data['name'] = $ready['name'];
            $this->lines['points'] = array_map(fn (string $point): array => ['about' => $point], $ready['points']);
        }
    }

    private function ofLabTest(): void
    {
        $this->data['unit'] = 'MPa';
        $this->lines['tests'] = [['age' => 7], ['age' => 28]];
    }

    private function ofDrawing(?Project $project, ?Record $old): void
    {
        if ($old?->kind === 'drawing') {
            $this->data = array_intersect_key($old->data, array_flip(['number', 'name', 'part', 'drawn_by'])) + $this->data;
        }
    }

    private function ofEquipmentUse(?Project $project, ?Record $equipment): void
    {
        if ($equipment?->kind === 'equipment') {
            $this->data = ['equipment' => $equipment->id, 'rent' => $equipment->data['rent']] + $this->data;
        }
    }

    private function ofContract(?Project $project): void
    {
        $this->data = ['starts' => $project?->starts_on?->toDateString(), 'ends' => $project?->ends_on?->toDateString()] + $this->data;
    }

    /** The days without work since the start, to begin with. */
    private function ofEot(?Project $project): void
    {
        if ($project === null) {
            return;
        }
        $contract = $this->contract($project);
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $from = CarbonImmutable::parse($contract->data['starts'] ?? $project->starts_on?->toDateString() ?? $today->subMonths(3)->toDateString());
        $days = $this->ledger->approved($project, $from, $today)->where('log.log_type', 'no_work')->pluck('log.date')->unique()->count();
        $this->data = ['from' => $from->toDateString(), 'to' => $today->toDateString(), 'days' => $days ?: null] + $this->data;
    }

    private function ofLetter(?Project $project, ?Record $source, ?string $template, string $language): void
    {
        $template = in_array($template, Kinds::PICKS['letter'], true) ? $template : 'blank';
        $contract = $this->contract($project);
        $party = $contract === null ? null : Record::query()->find($contract->data['party']);
        $words = new Words($language, $this->tenant->company()->profile->report_digits ?? 'en');
        $money = $this->tenant->can('money.see');
        $sum = fn (string $book): string => ! $money || $party === null || $project === null ? '____' : Sheets::money($words, Num::round(($book === 'party' ? -1 : 1) * Posting::query()->where('book', $book)->where('subject_id', $party->id)->where('project_id', $project->id)->sum('amount')));
        $day = fn (?string $date): string => $date === null ? '____' : $words->date($date);
        $values = [
            'project' => $project === null ? '____' : ($language === 'en' ? $project->name_en ?? $project->name_bn : $project->name_bn), 'date' => $words->date(now('Asia/Dhaka')->toDateString()), 'due' => $sum('party'), 'retention' => $sum('retention_due'),
            'order' => $contract->data['number'] ?? '____', 'starts' => $day($contract->data['starts'] ?? null), 'ends' => $day($contract->data['ends'] ?? null), 'liability' => $day(Compute::liabilityEnds($contract)),
        ];
        [$subject, $body] = array_map(fn (string $text): string => $text === '' ? '' : strtr($text, array_combine(array_map(fn (string $name): string => ":$name", array_keys($values)), $values)), trans("letters.$template", [], $language));
        $to = $party === null ? $project?->client : trim($party->data['name']."\n".($party->data['address'] ?? ''));
        $this->data = ['template' => $template, 'language' => $language, 'party' => $party?->id, 'to' => $to, 'subject' => $subject, 'body' => $body, 'signer' => $this->tenant->user()?->name] + $this->data;
    }
}
