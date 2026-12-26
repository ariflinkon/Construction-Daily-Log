<?php

namespace App\Modules\Figures;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Records;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use XMLWriter;

/**
 * The books as an XML file for "Import data" in TallyPrime: first the ledgers, then the vouchers. In Tally a debit is a negative
 * amount with ISDEEMEDPOSITIVE "Yes" (help.tallysolutions.com, Integration using XML).
 */
final class Tally
{
    private const GROUPS = ['cash' => 'Cash-in-Hand', 'bank' => 'Bank Accounts', 'client' => 'Sundry Debtors', 'buyer' => 'Sundry Debtors', 'party' => 'Sundry Creditors', 'partner' => 'Capital Account', 'cost' => 'Direct Expenses', 'office' => 'Indirect Expenses', 'income' => 'Direct Incomes', 'tax' => 'Duties & Taxes', 'asset' => 'Current Assets', 'debt' => 'Current Liabilities'];

    /** @var array<string, array{group: string, opening: int|float}> */
    private array $ledgers = [];

    public function __construct(private Tenant $tenant) {}

    public function xml(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $this->tenant->authorize('money.see');
        $this->ledgers = [];
        $posts = Posting::query()->with('record')->whereIn('book', ['cash', 'party', 'cost', 'income', 'tax', 'capital', 'retention_due', 'retention_held'])->whereDate('on_date', '<=', $to)
            ->when(! $this->tenant->seesEverything(), fn ($q) => $q->whereIn('project_id', Project::query()->visible()->select('projects.id')))->orderBy('on_date')->orderBy('id')->get();
        $names = Record::query()->withTrashed()->findMany($posts->pluck('subject_id')->filter()->unique())->keyBy('id');
        $vouchers = [];
        foreach ($posts->groupBy('record_id') as $some) {
            $record = $some[0]->record;
            $opening = $some[0]->on_date->lt($from) || $some[0]->category === 'opening';
            $sums = [];
            foreach ($some as $post) {
                $debit = in_array($post->book, ['cash', 'cost', 'retention_due'], true) || ($post->book === 'tax' && in_array($post->category, ['tds_client', 'vds_client'], true)) ? 1 : -1;
                $ledger = $this->ledger($post, $names);
                $sums[$ledger] = Num::sum([$sums[$ledger] ?? 0, $debit * $post->amount]);
            }
            if ($opening) {
                // What was before the first day goes in as the opening balance. Costs and income of older time stay in the older books.
                foreach ($sums as $ledger => $sum) {
                    $this->ledgers[$ledger]['opening'] = Num::sum([$this->ledgers[$ledger]['opening'], $sum]);
                }

                continue;
            }
            $sums = array_filter($sums, fn (int|float $sum): bool => $sum != 0);
            // A certificate alone moves no money. It is a paper, not a voucher.
            if ($record === null || $sums === [] || ($record->kind === 'tax_paper' && ($record->data['account'] ?? null) === null)) {
                continue;
            }
            $rest = Num::sum($sums);
            if ($rest != 0) {
                $sums[$this->keep('Suspense (Construction Management)', 'asset')] = -$rest;
            }
            $vouchers[] = [$record, $some[0]->on_date->format('Ymd'), $sums];
        }

        return $this->write($vouchers);
    }

    /** @param Collection<string, Record> $names */
    private function ledger(Posting $post, Collection $names): string
    {
        $one = $names[$post->subject_id] ?? null;
        $code = $one === null ? '' : ' ('.Kinds::code($one->kind, $one->number).')';
        $type = $one->data['type'] ?? '';

        return match ($post->book) {
            'cash' => $this->keep(($one->title ?? 'Cash').$code, in_array($type, ['cash', 'petty'], true) ? 'cash' : 'bank'),
            'party' => $this->keep(($one->title ?? 'Unknown').$code, in_array($type, ['client', 'buyer'], true) ? $type : 'party'),
            'capital' => $this->keep(($one->title ?? 'Partner').$code.' Capital', 'partner'),
            'cost' => $this->keep('Cost: '.__("records.options.{$post->category}", [], 'en'), $post->project_id === null ? 'office' : 'cost'),
            'income' => $this->keep('Income: '.__("records.options.{$post->category}", [], 'en'), 'income'),
            'retention_due' => $this->keep('Retention receivable', 'asset'), 'retention_held' => $this->keep('Retention payable', 'debt'),
            default => $this->keep(['tds_client' => 'TDS receivable', 'vds_client' => 'VDS receivable', 'tds_payable' => 'TDS payable', 'vds_payable' => 'VDS payable', 'vat_out' => 'Output VAT'][$post->category] ?? 'Tax', in_array($post->category, ['tds_client', 'vds_client'], true) ? 'asset' : 'tax'),
        };
    }

    private function keep(string $name, string $group): string
    {
        // Costs of the office and of sites share a name, so the first group stays.
        $this->ledgers[$name] ??= ['group' => self::GROUPS[$group], 'opening' => 0];

        return $name;
    }

    /** @param list<array{Record, string, array<string, int|float>}> $vouchers */
    private function write(array $vouchers): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('ENVELOPE');
        $xml->startElement('HEADER');
        $xml->writeElement('TALLYREQUEST', 'Import Data');
        $xml->endElement();
        $xml->startElement('BODY');
        $xml->startElement('IMPORTDATA');
        $xml->startElement('REQUESTDESC');
        $xml->writeElement('REPORTNAME', 'All Masters');
        $xml->endElement();
        $xml->startElement('REQUESTDATA');
        $money = fn (int|float $sum): string => number_format($sum, 2, '.', '');
        foreach ($this->ledgers as $name => $ledger) {
            $xml->startElement('TALLYMESSAGE');
            $xml->startElement('LEDGER');
            $xml->writeAttribute('NAME', $name);
            $xml->writeAttribute('ACTION', 'Create');
            $xml->writeElement('NAME', $name);
            $xml->writeElement('PARENT', $ledger['group']);
            $balance = in_array($ledger['group'], ['Direct Expenses', 'Indirect Expenses', 'Direct Incomes'], true) ? 0 : $ledger['opening'];
            if ($balance != 0) {
                $xml->writeElement('OPENINGBALANCE', $money(-$balance));
            }
            $xml->endElement();
            $xml->endElement();
        }
        foreach ($vouchers as [$record, $day, $sums]) {
            $type = match ($record->kind) {
                'collection' => 'Receipt', 'payment', 'advance', 'tax_paper' => 'Payment', 'transfer' => 'Contra', 'cheque' => $record->data['way'] === 'issued' ? 'Payment' : 'Receipt', 'partner_entry' => $record->data['type'] === 'invest' ? 'Receipt' : 'Payment',
                'expense', 'fuel', 'service' => ($record->data['pay'] ?? 'paid') === 'paid' ? 'Payment' : 'Journal', default => 'Journal',
            };
            $xml->startElement('TALLYMESSAGE');
            $xml->startElement('VOUCHER');
            $xml->writeAttribute('VCHTYPE', $type);
            $xml->writeAttribute('ACTION', 'Create');
            $xml->writeElement('DATE', $day);
            $xml->writeElement('NARRATION', Kinds::code($record->kind, $record->number).' '.Records::shown($record->title));
            $xml->writeElement('VOUCHERTYPENAME', $type);
            $xml->writeElement('VOUCHERNUMBER', Kinds::code($record->kind, $record->number));
            foreach ($sums as $name => $sum) {
                $xml->startElement('ALLLEDGERENTRIES.LIST');
                $xml->writeElement('LEDGERNAME', $name);
                $xml->writeElement('ISDEEMEDPOSITIVE', $sum > 0 ? 'Yes' : 'No');
                $xml->writeElement('AMOUNT', $money(-$sum));
                $xml->endElement();
            }
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
