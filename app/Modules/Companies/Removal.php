<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\User;
use App\Models\VoiceNote;
use App\Modules\Billing\Quota;
use App\Modules\System\AuditLogger;
use App\Modules\System\Settings;
use App\Support\Files;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** What is thrown away when its time is over: sound after the keeping time, and a company or an account 30 days after somebody asked. */
final class Removal
{
    private const DELETION_DAYS = 30;

    public function __construct(private Tenant $tenant, private Files $files, private Settings $settings, private Quota $quota, private AuditLogger $audit) {}

    /** The account of one person. An owner's company goes with it, and stays when they change their mind. */
    public function request(User $user, bool $delete): void
    {
        $changed = ($user->delete_requested_at !== null) !== $delete;
        if (! $changed) {
            return;
        }
        DB::transaction(function () use ($user, $delete): void {
            $user->update(['delete_requested_at' => $delete ? now() : null]);
            Company::query()->where('owner_id', $user->id)->update(['delete_requested_at' => $delete ? now() : null]);
        });
        $this->audit->record($delete ? 'account.delete_requested' : 'account.delete_cancelled');
        // The account at geckox.net has orders and invoices too, so a person removes that one.
        $text = $delete ? "Asked to delete their account. Construction Management removes its part after 30 days. Please delete the geckox.net account then:\n{$user->email}" : "Keeps their account after all. Please do not delete it:\n{$user->email}";
        rescue(fn () => Mail::raw($text, fn (Message $message) => $message->to(config('sitelog.support_email'))->subject('Construction Management: '.($delete ? 'delete an account' : 'keep an account'))));
    }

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

    /** After the companies: what somebody wrote for the company of another stays there, without their account. */
    public function accounts(): int
    {
        $gone = 0;
        foreach (User::query()->where('delete_requested_at', '<', now()->subDays(self::DELETION_DAYS))->whereNotIn('id', Company::query()->select('owner_id'))->get() as $user) {
            DB::transaction(function () use ($user): void {
                DB::table('idempotency_keys')->where('user_id', $user->id)->delete();
                DB::table('audit_logs')->where('user_id', $user->id)->update(['ip' => null]);
                $user->delete();
            });
            $gone++;
        }

        return $gone;
    }
}
