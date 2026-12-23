<?php

namespace App\Modules\Ai;

use App\Models\PaperRead;
use App\Models\Record;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Num;
use App\Modules\Records\Show;
use App\Modules\Reports\Ledger;
use App\Support\ApiException;
use App\Support\Files;
use Carbon\CarbonImmutable;
use Throwable;

/** Reads the photo of a receipt or a delivery note into a new form. Nothing is saved: a person looks at it first. */
final class Papers
{
    private const WIDTH = 1800;

    public function __construct(private Tenant $tenant, private Plans $plans, private Engine $engine, private Allowance $allowance, private Budget $budget) {}

    /** @return array<string, mixed> */
    public function read(string $kind, string $photo): array
    {
        $company = $this->tenant->company();
        $this->tenant->authorize($kind === 'grn' ? 'store.write' : 'site.write');
        $this->plans->require($company, 'papers_ai');
        if ($this->allowance->level($company) !== Allowance::FULL || $this->budget->over($company->id) !== null) {
            throw new ApiException('AI_OFF');
        }
        if (($user = $this->tenant->user()) === null || ! $this->allowance->agreed($user)) {
            throw new ApiException('CONSENT_REQUIRED');
        }
        $image = Files::image($photo, ['image/jpeg', 'image/png', 'image/webp'], (int) config('sitelog.upload.photo_pixels'));
        if (imagesx($image) > self::WIDTH) {
            $image = imagescale($image, self::WIDTH);
        }
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();
        $step = $this->engine->step('paper');
        $keep = fn (string $status, ?Answer $answer): PaperRead => PaperRead::query()->create(['user_id' => $user->id, 'kind' => $kind, 'model' => $step->model, 'status' => $status, 'cost_usd' => $answer === null ? 0 : $this->engine->cost($step->model, $answer)]);
        try {
            $answer = $this->engine->papers($step)->paper($step, $jpeg);
            if (($problem = Schemas::problem(Schemas::paper(), $answer->data)) !== null) {
                throw new AiFailure('BAD_ANSWER', $answer, $problem);
            }
        } catch (AiFailure $failure) {
            $keep('failed', $failure->used);
            throw new ApiException('AI_OFF', ['reason' => 'unread']);
        }
        $keep('done', $answer);

        return $this->form($kind, $answer->data);
    }

    /** @param array<string, mixed> $seen @return array<string, mixed> */
    private function form(string $kind, array $seen): array
    {
        $supplier = $this->known('party', $seen['supplier']);
        $total = $this->sum($seen['total']);
        $date = $this->day($seen['date']);
        $items = array_slice(array_values(array_filter($seen['items'], fn (array $row): bool => trim($row['name']) !== '')), 0, 60);
        $added = Num::sum(array_map(fn (array $row): int|float => $this->sum($row['amount']) ?? 0, $items));
        // Said plainly, so the person knows where to look.
        $check = array_keys(array_filter(['supplier' => $seen['supplier'] !== null && $supplier === null, 'date' => $date === null, 'total' => $total === null || ($items !== [] && $added > 0 && abs($added - $total) > max(1, $total * 0.01)), 'items' => (float) $seen['confidence'] < 0.7]));
        if ($kind === 'expense') {
            $names = implode(', ', array_unique(array_map(fn (array $row): string => trim($row['name']), $items)));
            $data = ['date' => $date, 'amount' => $total, 'about' => mb_substr($names ?: (string) $seen['supplier'], 0, 200) ?: null, 'party' => $supplier, 'voucher' => $this->short($seen['number'], 60)];
            $lines = [];
        } else {
            $data = ['date' => $date, 'party' => $supplier, 'challan' => $this->short($seen['number'], 80), 'truck' => $this->short($seen['truck'], 60)];
            $lines = ['items' => []];
            foreach ($items as $row) {
                $item = $this->known('item', $row['name']);
                if ($item === null) {
                    $check[] = 'items';

                    continue;
                }
                $lines['items'][] = ['item' => $item, 'sent' => $this->sum($row['qty'], 3), 'qty' => $this->sum($row['qty'], 3), 'rate' => $this->tenant->can('money.see') ? $this->sum($row['rate']) : null];
            }
        }
        $ids = array_values(array_filter([$supplier, ...array_column($lines['items'] ?? [], 'item')]));

        return ['data' => (object) array_filter($data, fn (mixed $value): bool => $value !== null), 'lines' => (object) $lines, 'refs' => (object) Show::titles($ids), 'check' => array_values(array_unique($check)),
            'seen' => ['supplier' => $this->short($seen['supplier'], 160), 'number' => $this->short($seen['number'], 80), 'items' => array_map(fn (array $row): array => ['name' => mb_substr(trim($row['name']), 0, 160), 'qty' => $this->sum($row['qty'], 3), 'unit' => $row['unit'] === null ? null : Vocabulary::unit($this->short($row['unit'], 24)), 'known' => $this->known('item', $row['name']) !== null], $items)]];
    }

    /** The party or material of the company with this name. */
    private function known(string $kind, ?string $name): ?string
    {
        $plain = Ledger::plain((string) $name);
        if ($plain === '') {
            return null;
        }
        $all = Record::query()->where('kind', $kind)->get(['id', 'title'])->mapWithKeys(fn (Record $one): array => [$one->id => Ledger::plain($one->title)]);
        $same = $all->search($plain);
        if ($same !== false) {
            return $same;
        }
        // "Scan Cement" on the paper is "Cement" in the list only when nothing else fits as well.
        $near = $all->filter(fn (string $title): bool => mb_strlen($title) > 2 && (str_contains(" $plain ", " $title ") || str_contains(" $title ", " $plain ")));

        return $near->count() === 1 ? $near->keys()->first() : null;
    }

    private function sum(mixed $value, int $places = 2): int|float|null
    {
        return $value === null || $value < 0 || $value > 99_999_999_999 ? null : Num::round($value, $places);
    }

    private function short(?string $text, int $most): ?string
    {
        return trim((string) $text) === '' ? null : mb_substr(trim((string) $text), 0, $most);
    }

    private function day(?string $date): ?string
    {
        try {
            $day = $date === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? null : CarbonImmutable::createFromFormat('!Y-m-d', $date);

            return $day === null || $day->isFuture() || $day->year < 2000 ? null : $day->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
