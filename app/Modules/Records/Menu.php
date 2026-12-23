<?php

namespace App\Modules\Records;

use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;

/** The subjects of the menu, in their one order, with what this person may open in them. */
final class Menu
{
    public function __construct(private Tenant $tenant, private Plans $plans) {}

    /** Every subject with its books. @return list<array{area: string, label: string, kinds: list<array<string, mixed>>}> */
    public function areas(): array
    {
        $company = $this->tenant->company();
        $kinds = array_fill_keys(Kinds::AREAS, []);
        foreach (Kinds::all() as $kind => $it) {
            if ($this->tenant->can($it['see']) || $this->tenant->can($it['write'])) {
                $kinds[$it['area']][] = ['kind' => $kind, 'many' => (string) __("records.many.$kind"), 'plan' => $this->plans->needed($kind), 'open' => $this->plans->has($company, $kind), 'scope' => $it['scope'], 'write' => $this->tenant->can($it['write'])];
            }
        }
        $kinds = array_filter($kinds);

        return array_map(fn (string $area, array $books): array => ['area' => $area, 'label' => (string) __("records.areas.$area"), 'kinds' => $books], array_keys($kinds), array_values($kinds));
    }

    /** The subjects alone, for the menu of every page. "open" is false when the package has none of its books. @return list<array{area: string, label: string, short: string, open: bool}> */
    public function subjects(): array
    {
        return array_map(fn (array $area): array => ['area' => $area['area'], 'label' => $area['label'], 'short' => (string) __("records.areas_short.{$area['area']}"), 'open' => in_array(true, array_column($area['kinds'], 'open'), true)], $this->areas());
    }
}
