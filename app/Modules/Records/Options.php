<?php

namespace App\Modules\Records;

use App\Models\CompanyOption;
use App\Modules\Companies\Tenant;

/** What a company chose for its money, e-mails and reminders. Nothing here is guessed: a tax rate is empty until somebody writes it. */
final class Options
{
    public const DEFAULTS = [
        // More than this and the owner approves too. Null: no limit.
        'approval_limit' => null,
        'tds' => null, 'vds' => null, 'vat' => null, 'retention' => null,
        'mail_daily' => [], 'mail_weekly' => [], 'mail_monthly' => [], 'mail_alerts' => true,
        'missing_log_at' => '19:00', 'fuel_over' => 25,
    ];

    public const RULES = [
        'approval_limit' => 'sometimes|nullable|numeric|min:0|max:99999999999', 'tds' => 'sometimes|nullable|numeric|between:0,100', 'vds' => 'sometimes|nullable|numeric|between:0,100', 'vat' => 'sometimes|nullable|numeric|between:0,100', 'retention' => 'sometimes|nullable|numeric|between:0,100',
        'mail_daily' => 'sometimes|array|max:10', 'mail_daily.*' => 'email|max:160', 'mail_weekly' => 'sometimes|array|max:10', 'mail_weekly.*' => 'email|max:160', 'mail_monthly' => 'sometimes|array|max:10', 'mail_monthly.*' => 'email|max:160', 'mail_alerts' => 'sometimes|boolean',
        'missing_log_at' => 'sometimes|nullable|date_format:H:i', 'fuel_over' => 'sometimes|nullable|numeric|between:1,500',
    ];

    public function __construct(private Tenant $tenant) {}

    public function get(string $name): mixed
    {
        return $this->all()[$name];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(CompanyOption::query()->where('company_id', $this->tenant->idOrFail())->first()->data ?? [], self::DEFAULTS));
    }

    /** @param array<string, mixed> $values */
    public function set(array $values): void
    {
        CompanyOption::query()->updateOrCreate(['company_id' => $this->tenant->idOrFail()], ['data' => array_intersect_key($values, self::DEFAULTS) + $this->all()]);
    }
}
