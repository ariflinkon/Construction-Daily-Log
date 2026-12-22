<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\VoiceNote;
use App\Modules\Billing\Quota;
use App\Modules\System\Settings;
use App\Support\Files;
use Illuminate\Support\Facades\DB;

/** What is thrown away when its time is over: sound after the keeping time, and a company 30 days after its owner asked. */
final class Removal
{
    private const DELETION_DAYS = 30;

    public function __construct(private Tenant $tenant, private Files $files, private Settings $settings, private Quota $quota) {}

    public function audio(): int
    {
        $days = (int) $this->settings->get('audio_days');
        $gone = 0;
        // Sound whose words were never written down is kept: it is the only copy of what was said.
        foreach (VoiceNote::query()->withoutGlobalScope('company')->whereNotNull('path')->whereNotNull('transcript')->where('created_at', '<', now()->subDays($days))->limit(1000)->get() as $note) {
            $company = Company::query()->find($note->company_id);
            $this->tenant->run($company, function () use ($company, $note): void {
                $this->files->delete($note->path);
                $this->quota->giveBack($company, Quota::STORAGE, $note->bytes, 'all', 'audio_expired', $note->id);
                $note->update(['path' => null]);
            });
            $gone++;
        }

        return $gone;
    }

    public function companies(): int
    {
        $gone = 0;
        foreach (Company::query()->where('delete_requested_at', '<', now()->subDays(self::DELETION_DAYS))->get() as $company) {
            $this->files->disk()->deleteDirectory("companies/{$company->id}");
            DB::table('idempotency_keys')->where('company_id', $company->id)->delete();
            DB::table('audit_logs')->where('company_id', $company->id)->update(['details' => null, 'ip' => null]);
            // Every other table of the company goes with it.
            $company->delete();
            $gone++;
        }

        return $gone;
    }
}
