<?php

namespace App\Modules\System;

use App\Modules\Companies\Tenant;
use Illuminate\Support\Facades\DB;

/** Who did what. Never holds words from a log, a token or a phone number. */
final class AuditLogger
{
    public function __construct(private Tenant $tenant) {}

    /** @param array<string, mixed> $details */
    public function record(string $action, array $details = [], ?string $userId = null, ?string $companyId = null): void
    {
        DB::table('audit_logs')->insert([
            'company_id' => $companyId ?? $this->tenant->id(), 'user_id' => $userId ?? $this->tenant->user()?->id, 'action' => $action,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(), 'created_at' => now(),
        ]);
    }
}
