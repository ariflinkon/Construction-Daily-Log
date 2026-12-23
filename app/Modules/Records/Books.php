<?php

namespace App\Modules\Records;

use App\Models\Posting;
use App\Models\Record;
use App\Models\RecordLine;
use Illuminate\Support\Facades\DB;

/**
 * What a record does to the books. Every sum in the app is added up from here, so two reports can never disagree.
 *
 * cash: money in an account, in is plus. party: what we owe someone is plus, what they owe us is minus. cost and income: of a project.
 * stock: goods in a store. work, measured, billed: amounts of a BOQ line. retention_due: kept by a client from us.
 * retention_held: kept by us from a subcontractor. tax: cut from us or by us. capital: what a partner has in the business.
 */
final class Books
{
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    private Record $record;

    private ?string $day = null;

    /** Writes the record into the books again, or takes it out when it does not count now. */
    public function write(Record $record): void
    {
        Posting::query()->where('record_id', $record->id)->delete();
        [$this->rows, $this->day] = [[], null];
        $this->record = $record->loadMissing('lines');
        $method = 'of'.str_replace('_', '', ucwords($record->kind, '_'));
        if (! $record->trashed() && in_array($record->status, Kinds::get($record->kind)['steps']['effective'], true) && method_exists($this, $method)) {
            $this->$method($record->data);
        }
        foreach (array_chunk($this->rows, 100) as $rows) {
            DB::table('postings')->insert($rows);
        }
    }

    private function post(string $book, ?string $subject, int|float|null $amount, ?string $category = null, int|float|null $qty = null, ?string $phase = null, string|false|null $project = false): void
    {
        if ((float) $amount === 0.0 && (float) $qty === 0.0) {
            return;
        }
        $this->rows[] = [
            'company_id' => $this->record->company_id, 'record_id' => $this->record->id, 'project_id' => $project === false ? $this->record->project_id : $project, 'book' => $book,
            'on_date' => $this->day ?? $this->record->on_date?->toDateString() ?? $this->record->created_at->timezone('Asia/Dhaka')->toDateString(), 'subject_id' => $subject, 'category' => $category, 'phase_id' => $phase, 'qty' => $qty, 'amount' => $amount ?? 0,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function lines(string $part): array
    {
        return $this->record->lines->where('part', $part)->map(fn (RecordLine $line): array => $line->data)->values()->all();
    }

    /** @param array<string, mixed> $d */
    private function ofParty(array $d): void
    {
        $this->post('party', $this->record->id, $d['opening'] ?? 0, 'opening');
    }

    /** @param array<string, mixed> $d */
    private function ofWorker(array $d): void
    {
        $this->post('party', $this->record->id, $d['opening'] ?? 0, 'opening');
    }

    /** @param array<string, mixed> $d */
    private function ofStaff(array $d): void
    {
        $this->post('party', $this->record->id, $d['opening'] ?? 0, 'opening');
    }

    /** @param array<string, mixed> $d */
    private function ofAccount(array $d): void
    {
        $this->post('cash', $this->record->id, $d['opening'] ?? 0, 'opening');
    }

    /** @param array<string, mixed> $d */
    private function ofExpense(array $d): void
    {
        $this->spent($d, $d['category'], $d['phase'] ?? null);
    }

    /** @param array<string, mixed> $d */
    private function ofFuel(array $d): void
    {
        $this->spent($d, 'fuel');
    }

    /** @param array<string, mixed> $d */
    private function ofService(array $d): void
    {
        $this->spent($d, 'repair');
    }

    /** @param array<string, mixed> $d */
    private function spent(array $d, string $category, ?string $phase = null): void
    {
        ($d['pay'] ?? null) === 'credit' ? $this->post('party', $d['party'], $d['amount'] ?? 0, $category) : $this->post('cash', $d['account'] ?? null, -($d['amount'] ?? 0), $category);
        $this->post('cost', null, $d['amount'] ?? 0, $category, phase: $phase);
    }

    /** @param array<string, mixed> $d */
    private function ofTransfer(array $d): void
    {
        $this->post('cash', $d['account'], -$d['amount'], 'transfer');
        $this->post('cash', $d['to_account'], $d['amount'], 'transfer');
    }

    /** @param array<string, mixed> $d */
    private function ofCollection(array $d): void
    {
        $whole = Num::sum([$d['amount'], $d['tds'] ?? 0, $d['vds'] ?? 0]);
        $this->post('cash', $d['account'], $d['amount'], $d['purpose']);
        $this->post('tax', null, $d['tds'] ?? 0, 'tds_client');
        $this->post('tax', null, $d['vds'] ?? 0, 'vds_client');
        match ($d['purpose']) {
            'retention' => $this->post('retention_due', $d['party'], -$whole),
            'other_income' => $this->post('income', null, $whole, 'other_income'),
            default => $this->post('party', $d['party'], $whole, $d['purpose']),
        };
    }

    /** @param array<string, mixed> $d */
    private function ofPayment(array $d): void
    {
        $this->post('cash', $d['account'], -$d['amount'], $d['purpose']);
        $d['purpose'] === 'retention' ? $this->post('retention_held', $d['party'], -$d['amount']) : $this->post('party', $d['party'], -$d['amount'], $d['purpose']);
    }

    /** @param array<string, mixed> $d */
    private function ofAdvance(array $d): void
    {
        $this->post('cash', $d['account'], -$d['amount'], $d['type']);
        $this->post('party', $d['party'], -$d['amount'], $d['type']);
    }

    /** @param array<string, mixed> $d */
    private function ofCheque(array $d): void
    {
        // The bank moves the money on the day it clears, not on the day of writing.
        $this->day = $d['cleared_on'] ?? $d['cash_on'];
        $amount = $d['way'] === 'issued' ? -$d['amount'] : $d['amount'];
        $this->post('cash', $d['account'], $amount, 'cheque');
        $this->post('party', $d['party'], $amount, 'cheque');
    }

    /** @param array<string, mixed> $d */
    private function ofInvoice(array $d): void
    {
        $this->post('party', $d['party'], -$d['amount'], 'invoice');
        $this->post('income', null, Num::sum([$d['subtotal'], -($d['discount'] ?? 0)]), 'invoice');
        $this->post('tax', null, $d['vat_amount'] ?? 0, 'vat_out');
    }

    /** @param array<string, mixed> $d */
    private function ofTaxPaper(array $d): void
    {
        match ($d['type']) {
            'tds_certificate' => $this->post('tax', null, -$d['amount'], 'tds_client'),
            'mushak66' => $this->post('tax', null, -$d['amount'], 'vds_client'),
            'tds_deposit' => $this->post('tax', null, -$d['amount'], 'tds_payable'),
            'vds_deposit' => $this->post('tax', null, -$d['amount'], 'vds_payable'),
            default => null,
        };
        if (($d['account'] ?? null) !== null) {
            $this->post('cash', $d['account'], -$d['amount'], 'tax');
        }
    }

    /** @param array<string, mixed> $d */
    private function ofPartnerEntry(array $d): void
    {
        $amount = $d['type'] === 'invest' ? $d['amount'] : -$d['amount'];
        $this->post('cash', $d['account'], $amount, $d['type']);
        $this->post('capital', $d['party'], $amount, $d['type']);
    }

    /** @param array<string, mixed> $d */
    private function ofAttendance(array $d): void
    {
        foreach ($this->lines('workers') as $line) {
            $this->post('party', $line['worker'], $line['amount'], 'wage');
        }
        $this->post('cost', null, $d['amount'], 'labour', phase: $d['phase'] ?? null);
    }

    /** @param array<string, mixed> $d */
    private function ofPayroll(array $d): void
    {
        foreach ($this->lines('people') as $line) {
            $this->post('party', $line['staff'], $line['amount'], 'salary', project: $line['project'] ?? null);
            $this->post('cost', null, $line['amount'], 'salary', project: $line['project'] ?? null);
        }
    }

    /** @param array<string, mixed> $d */
    private function ofGrn(array $d): void
    {
        foreach ($this->lines('items') as $line) {
            $this->post('stock', $line['item'], $line['amount'] ?? 0, 'received', $line['qty']);
        }
        $this->post('party', $d['party'], $d['amount'], 'goods');
        $this->post('cost', null, $d['amount'], 'material');
    }

    /** @param array<string, mixed> $d */
    private function ofStockMove(array $d): void
    {
        $sign = in_array($d['type'], ['opening', 'return', 'count_more'], true) ? 1 : -1;
        foreach ($this->lines('items') as $line) {
            $this->post('stock', $line['item'], $sign * ($line['amount'] ?? 0), $d['type'], $sign * $line['qty'], $d['phase'] ?? null);
            if ($d['type'] === 'transfer') {
                $this->post('stock', $line['item'], $line['amount'] ?? 0, 'transfer', $line['qty'], project: $d['to_project']);
            }
        }
        // Goods that go to another site take their cost along.
        if ($d['type'] === 'transfer') {
            $this->post('cost', null, -$d['amount'], 'material');
            $this->post('cost', null, $d['amount'], 'material', project: $d['to_project']);
        }
    }

    /** @param array<string, mixed> $d */
    private function ofSubbill(array $d): void
    {
        $this->post('party', $d['party'], $this->owed($d), 'subcontract');
        $this->post('retention_held', $d['party'], $d['retention_amount']);
        $this->post('tax', null, $d['tds_amount'], 'tds_payable');
        $this->post('tax', null, $d['vds_amount'], 'vds_payable');
        $this->post('cost', null, Num::sum([$d['gross'], -($d['other_cut'] ?? 0)]), 'subcontract');
    }

    /** @param array<string, mixed> $d */
    private function ofBill(array $d): void
    {
        $this->post('party', $d['party'], -$this->owed($d), 'bill');
        $this->post('retention_due', $d['party'], $d['retention_amount']);
        $this->post('tax', null, $d['tds_amount'], 'tds_client');
        $this->post('tax', null, $d['vds_amount'], 'vds_client');
        $this->post('income', null, Num::sum([$d['gross'], -($d['other_cut'] ?? 0)]), 'bill');
        foreach ($this->lines('work') as $line) {
            if (($line['boq'] ?? null) !== null) {
                $this->post('billed', $line['boq'], $line['amount'], qty: $line['qty']);
            }
        }
    }

    /**
     * What a bill makes one side owe the other. The advance that is worked off is not taken away here: it stands in the ledger since
     * the day it was paid, and taking it away twice would lose it.
     *
     * @param  array<string, mixed>  $d
     */
    private function owed(array $d): int|float
    {
        return Num::sum([$d['gross'], -$d['retention_amount'], -$d['tds_amount'], -$d['vds_amount'], -($d['other_cut'] ?? 0)]);
    }

    /** @param array<string, mixed> $d */
    private function ofPriceAdjustment(array $d): void
    {
        $this->post('party', $d['party'], -$d['amount'], 'price_adjustment');
        $this->post('income', null, $d['amount'], 'price_adjustment');
    }

    /** @param array<string, mixed> $d */
    private function ofEquipmentUse(array $d): void
    {
        $owner = Record::query()->find($d['equipment'])?->data['party'] ?? null;
        if (($d['amount'] ?? null) !== null && $owner !== null) {
            $this->post('party', $owner, $d['amount'], 'rent');
        }
        $this->post('cost', null, $d['amount'] ?? 0, 'equipment');
    }

    /** @param array<string, mixed> $d */
    private function ofProgress(array $d): void
    {
        if (($d['boq'] ?? null) !== null) {
            $this->post('work', $d['boq'], 0, qty: $d['qty'], phase: $d['phase'] ?? null);
        }
    }

    /** @param array<string, mixed> $d */
    private function ofMeasurement(array $d): void
    {
        $this->post('measured', $d['boq'], 0, qty: $d['total']);
    }

    /** @param array<string, mixed> $d */
    private function ofSale(array $d): void
    {
        $this->post('party', $d['party'], -$d['amount'], 'sale');
        $this->post('income', null, $d['amount'], 'sale');
    }
}
