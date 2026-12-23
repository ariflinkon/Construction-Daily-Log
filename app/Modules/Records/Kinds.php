<?php

namespace App\Modules\Records;

use App\Support\ApiException;
use Illuminate\Support\Facades\Lang;

/** Every kind of record: its fields, who may see and write it, the steps it goes through and the package it is in. */
final class Kinds
{
    public const PICKS = [
        'party' => ['client', 'supplier', 'subcontractor', 'labour_leader', 'partner', 'buyer', 'landowner', 'consultant', 'other_party'],
        'account' => ['cash', 'petty', 'bank', 'bkash', 'nagad', 'rocket', 'other_account'],
        'cost' => ['material', 'labour', 'subcontract', 'equipment', 'fuel', 'transport', 'salary', 'food', 'rent', 'utility', 'repair', 'fee', 'tax', 'office', 'other'],
        'pay' => ['paid', 'credit'],
        'collection' => ['for_bill', 'advance', 'instalment', 'retention', 'loan', 'other_income'],
        'payment' => ['for_bill', 'advance', 'retention', 'wage', 'loan'],
        'cheque' => ['issued', 'received'],
        'tax_paper' => ['mushak63', 'mushak66', 'tds_certificate', 'tds_deposit', 'vds_deposit', 'vat_return', 'other_paper'],
        'partner' => ['invest', 'withdraw', 'profit'],
        'day' => ['full', 'half', 'absent'],
        'advance' => ['khoraki', 'advance', 'wage'],
        'leave' => ['casual', 'sick', 'yearly', 'unpaid'],
        'stock' => ['issue', 'return', 'transfer', 'opening', 'waste', 'count_more', 'count_less'],
        'own' => ['own', 'rented'],
        'rent' => ['hour', 'day', 'month', 'trip'],
        'security' => ['tender_security', 'performance_security', 'advance_guarantee', 'retention_guarantee', 'insurance', 'credit_line', 'other_security'],
        'rate_part' => ['material', 'labour', 'equipment', 'other'],
        'phase' => ['floor', 'block', 'chainage', 'part'],
        'urgency' => ['normal', 'high', 'low'],
        'answer' => ['yes', 'no', 'na'],
        'lab' => ['cylinder', 'cube', 'rebar_test', 'brick_test', 'sand_test', 'stone_test', 'soil_test', 'cement_test', 'other_test'],
        'result' => ['reached', 'below', 'waiting'],
        'snag' => ['snag', 'ncr'],
        'in_time' => ['inside', 'outside', 'unknown'],
        'safety' => ['toolbox', 'ppe', 'accident', 'near_miss', 'inspection'],
        'drawing' => ['architecture', 'structure', 'electrical', 'plumbing', 'road', 'as_built', 'other_drawing'],
        'rfi' => ['rfi', 'submittal', 'instruction'],
        'letter' => ['blank', 'bill_submission', 'payment_reminder', 'time_extension', 'material_approval', 'work_start', 'work_complete', 'site_problem', 'variation_claim', 'retention_release'],
        'language' => ['bn', 'en'],
        'document' => ['trade_licence', 'tin_certificate', 'bin_certificate', 'enlistment', 'tax_return', 'experience', 'agreement', 'insurance', 'bank_paper', 'other_document'],
        'holder' => ['company_share', 'landowner_share'],
    ];

    /**
     * start: the first step. to: where one may go from each step. decide: steps that need the right to approve. effective: steps in
     * which the record counts in the books. locked: steps in which nothing may be changed.
     */
    public const FLOWS = [
        'simple' => ['start' => 'open', 'to' => [], 'decide' => [], 'effective' => ['open'], 'locked' => []],
        'once' => ['start' => 'open', 'to' => [], 'decide' => [], 'effective' => ['open'], 'locked' => []],
        // Money that already left the hand: it counts at once, and someone who may see money looks at it afterwards.
        'check' => ['start' => 'submitted', 'to' => ['submitted' => ['approved', 'rejected'], 'approved' => ['submitted'], 'rejected' => ['submitted']], 'decide' => ['approved', 'rejected'], 'effective' => ['submitted', 'approved'], 'locked' => ['approved']],
        'count' => ['start' => 'submitted', 'to' => ['submitted' => ['approved'], 'approved' => ['submitted']], 'decide' => ['approved'], 'effective' => ['submitted', 'approved'], 'locked' => ['approved']],
        'approval' => ['start' => 'draft', 'to' => ['draft' => ['submitted', 'approved'], 'submitted' => ['approved', 'draft'], 'approved' => ['draft']], 'decide' => ['approved'], 'effective' => ['approved'], 'locked' => ['approved']],
        'ask' => ['start' => 'submitted', 'to' => ['submitted' => ['approved', 'rejected'], 'approved' => ['submitted'], 'rejected' => ['submitted']], 'decide' => ['approved', 'rejected'], 'effective' => ['approved'], 'locked' => ['approved']],
        'pay' => ['start' => 'submitted', 'to' => ['submitted' => ['approved', 'rejected'], 'approved' => ['paid', 'submitted'], 'rejected' => ['submitted'], 'paid' => ['approved']], 'decide' => ['approved', 'rejected'], 'effective' => ['paid'], 'locked' => ['approved', 'paid']],
        'cheque' => ['start' => 'waiting', 'to' => ['waiting' => ['cleared', 'bounced', 'cancelled'], 'cleared' => ['waiting'], 'bounced' => ['waiting'], 'cancelled' => ['waiting']], 'decide' => [], 'effective' => ['cleared'], 'locked' => ['cleared', 'cancelled']],
        'issue' => ['start' => 'draft', 'to' => ['draft' => ['issued'], 'issued' => ['draft', 'cancelled'], 'cancelled' => ['draft']], 'decide' => [], 'effective' => ['issued'], 'locked' => ['issued', 'cancelled']],
        'quote' => ['start' => 'open', 'to' => ['open' => ['chosen', 'refused'], 'chosen' => ['open'], 'refused' => ['open']], 'decide' => ['chosen'], 'effective' => [], 'locked' => ['chosen']],
        'order' => ['start' => 'draft', 'to' => ['draft' => ['submitted', 'approved'], 'submitted' => ['approved', 'draft'], 'approved' => ['closed', 'draft'], 'closed' => ['approved']], 'decide' => ['approved'], 'effective' => ['approved', 'closed'], 'locked' => ['approved', 'closed']],
        'bill' => ['start' => 'draft', 'to' => ['draft' => ['submitted'], 'submitted' => ['certified', 'draft'], 'certified' => ['paid', 'submitted'], 'paid' => ['certified']], 'decide' => ['certified'], 'effective' => ['certified', 'paid'], 'locked' => ['certified', 'paid']],
        'claim' => ['start' => 'draft', 'to' => ['draft' => ['submitted'], 'submitted' => ['granted', 'refused', 'draft'], 'granted' => ['submitted'], 'refused' => ['submitted']], 'decide' => [], 'effective' => ['granted'], 'locked' => []],
        'hold' => ['start' => 'active', 'to' => ['active' => ['released', 'cashed'], 'released' => ['active'], 'cashed' => ['active']], 'decide' => [], 'effective' => ['active'], 'locked' => ['released', 'cashed']],
        'apply' => ['start' => 'draft', 'to' => ['draft' => ['applied'], 'applied' => ['draft']], 'decide' => [], 'effective' => ['applied'], 'locked' => ['applied']],
        'offer' => ['start' => 'draft', 'to' => ['draft' => ['sent'], 'sent' => ['won', 'lost', 'draft'], 'won' => ['sent'], 'lost' => ['sent']], 'decide' => [], 'effective' => ['won'], 'locked' => ['sent', 'won', 'lost']],
        'reach' => ['start' => 'planned', 'to' => ['planned' => ['reached'], 'reached' => ['planned']], 'decide' => [], 'effective' => ['reached'], 'locked' => []],
        'todo' => ['start' => 'open', 'to' => ['open' => ['doing', 'closed'], 'doing' => ['closed', 'open'], 'closed' => ['open']], 'decide' => [], 'effective' => ['closed'], 'locked' => []],
        'fix' => ['start' => 'open', 'to' => ['open' => ['doing', 'fixed'], 'doing' => ['fixed', 'open'], 'fixed' => ['closed', 'open'], 'closed' => ['open']], 'decide' => ['closed'], 'effective' => ['closed'], 'locked' => ['closed']],
        'drawing' => ['start' => 'current', 'to' => ['current' => ['old'], 'old' => ['current']], 'decide' => [], 'effective' => ['current'], 'locked' => []],
        'answer' => ['start' => 'open', 'to' => ['open' => ['answered', 'closed'], 'answered' => ['closed', 'open'], 'closed' => ['open']], 'decide' => [], 'effective' => ['answered', 'closed'], 'locked' => ['closed']],
        'send' => ['start' => 'draft', 'to' => ['draft' => ['sent'], 'sent' => ['draft']], 'decide' => [], 'effective' => ['sent'], 'locked' => ['sent']],
        // Accepted and refused come from the client's own page, never from inside the company.
        'client' => ['start' => 'draft', 'to' => ['draft' => ['sent'], 'sent' => ['draft']], 'decide' => [], 'effective' => ['accepted'], 'locked' => ['sent', 'accepted', 'refused']],
        'flat' => ['start' => 'free', 'to' => ['free' => ['kept'], 'kept' => ['free']], 'decide' => [], 'effective' => ['sold'], 'locked' => []],
        'sale' => ['start' => 'active', 'to' => ['active' => ['handed_over', 'cancelled'], 'handed_over' => ['active'], 'cancelled' => ['active']], 'decide' => [], 'effective' => ['active', 'handed_over'], 'locked' => ['handed_over', 'cancelled']],
    ];

    /** Steps in which a paper is not final, so its PDF says so. */
    public const UNFINISHED = ['draft', 'submitted', 'rejected', 'cancelled', 'refused'];

    public const AREAS = ['money', 'people', 'store', 'sub', 'contract', 'schedule', 'quality', 'papers', 'client'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $all = null;

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (['money', 'people', 'store', 'sub', 'contract', 'schedule', 'quality', 'papers'] as $file) {
                foreach (require __DIR__."/kinds/$file.php" as $name => $kind) {
                    $read = fn (array $fields): array => array_combine(array_keys($fields), array_map(Field::read(...), array_keys($fields), $fields));
                    $flow = self::FLOWS[$kind['flow'] ?? 'simple'];
                    self::$all[$name] = [
                        ...$kind, 'name' => $name, 'scope' => $kind['scope'] ?? 'project', 'see' => $kind['see'] ?? 'money.see', 'flow' => $kind['flow'] ?? 'simple', 'steps' => $flow,
                        'approve' => $kind['approve'] ?? (in_array($kind['flow'] ?? '', ['check'], true) ? 'money.see' : 'records.approve'),
                        'fields' => $read($kind['fields']), 'lines' => array_map($read, $kind['lines'] ?? []), 'files' => $kind['files'] ?? false, 'pdf' => $kind['pdf'] ?? null,
                        'date' => $kind['date'] ?? 'date', 'due' => $kind['due'] ?? null, 'ref' => $kind['ref'] ?? null, 'order' => $kind['order'] ?? null, 'single' => $kind['single'] ?? false, 'signature' => $kind['signature'] ?? false, 'big' => $kind['big'] ?? false,
                    ];
                }
            }
        }

        return self::$all;
    }

    /** @return array<string, mixed> */
    public static function get(string $kind): array
    {
        return self::all()[$kind] ?? throw new ApiException('NOT_FOUND');
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function name(string $kind): string
    {
        return (string) __("records.kinds.$kind");
    }

    /** A name of its own belongs to the paper. Its lines have it only for what the paper itself does not have. */
    public static function label(string $kind, string $field, bool $line = false): string
    {
        $own = __($line && isset(self::get($kind)['fields'][$field]) ? "records.fields.$field" : "records.own.$kind.$field");

        return (string) ($own === "records.own.$kind.$field" ? __("records.fields.$field") : $own);
    }

    public static function option(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        // Some lists name kinds of papers: income from a "bill" or a "sale".
        return isset(self::all()[$value]) && ! Lang::has("records.options.$value") ? self::name($value) : (string) __("records.options.$value");
    }

    public static function status(string $value): string
    {
        return (string) __("records.status.$value");
    }

    public static function code(string $kind, int $number): string
    {
        return self::get($kind)['code'].'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /** What a screen or an app needs to draw lists and forms of a kind. @return array<string, mixed> */
    public static function describe(string $kind): array
    {
        $it = self::get($kind);
        $fields = fn (array $list, bool $line = false): array => array_values(array_map(fn (Field $field): array => $field->describe($kind, $line), $list));

        return [
            'name' => $kind, 'label' => self::name($kind), 'many' => (string) __("records.many.$kind"), 'note' => ($note = __("records.notes.$kind")) === "records.notes.$kind" ? null : $note,
            'area' => $it['area'], 'plan' => $it['plan'], 'scope' => $it['scope'], 'fields' => $fields($it['fields']),
            'lines' => array_map(fn (string $part): array => ['name' => $part, 'label' => (string) __("records.parts.$kind.$part"), 'fields' => $fields($it['lines'][$part], true)], array_keys($it['lines'])),
            'files' => $it['files'], 'pdf' => $it['pdf'] !== null, 'signature' => $it['signature'], 'date' => isset($it['fields'][$it['date']]) ? $it['date'] : null, 'due' => $it['due'],
            'statuses' => array_map(fn (string $status): array => ['value' => $status, 'label' => self::status($status)], self::statuses($kind)),
        ];
    }

    /** @return list<string> */
    public static function statuses(string $kind): array
    {
        $flow = self::get($kind)['steps'];

        return array_values(array_unique([$flow['start'], ...array_keys($flow['to']), ...array_merge(...array_values($flow['to'])), ...$flow['effective'], ...$flow['locked']]));
    }
}
