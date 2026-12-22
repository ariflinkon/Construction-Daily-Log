<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Portal;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Figures\MoneyDesk;
use App\Modules\Figures\Progress;
use App\Modules\Records\Kinds;
use App\Modules\Records\Records;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** A page for the client of one project, behind an address and a PIN. What the work costs the company is never on it. */
final class Portals
{
    public const PARTS = ['progress', 'reports', 'photos', 'bills', 'requests'];

    private const TRIES = 5;

    private const LOCKED_MINUTES = 15;

    public function __construct(private Tenant $tenant, private Plans $plans, private Access $access, private Progress $progress, private MoneyDesk $money, private Records $records, private AuditLogger $audit) {}

    /** @param list<string> $parts */
    public function create(string $projectId, string $name, string $pin, array $parts): Portal
    {
        $this->tenant->authorize('company.manage');
        $this->plans->require($this->tenant->company(), 'portal');
        $project = Project::query()->visible()->find($projectId) ?? throw new ApiException('NOT_FOUND');
        $token = Str::random(43);
        $portal = Portal::query()->create(['project_id' => $project->id, 'name' => $name, 'token' => $token, 'token_hash' => hash('sha256', $token), 'pin_hash' => Hash::make($pin), 'parts' => array_values($parts), 'created_by' => $this->tenant->user()?->id])->refresh();
        $this->audit->record('portal.created', ['portal' => $portal->id]);

        return $portal->load('project');
    }

    /** Opens an address from outside, and sets its company for the rest of the request. */
    public function find(string $token): ?Portal
    {
        $portal = Portal::query()->withoutGlobalScope('company')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
        if ($portal === null) {
            return null;
        }
        $company = Company::query()->with(['owner', 'profile'])->findOrFail($portal->company_id);
        if (! $this->plans->has($company, 'portal') || ! $this->access->running($company)) {
            return null;
        }
        $this->tenant->set($company);

        return $portal->load('project');
    }

    public function isOpen(Portal $portal, Session $session): bool
    {
        return $session->get("portal.{$portal->id}") === hash('sha256', $portal->pin_hash);
    }

    /** @return string|null why it stays closed: "wrong" or "locked" */
    public function unlock(Portal $portal, string $pin, Session $session): ?string
    {
        if ($portal->locked_until?->isFuture()) {
            return 'locked';
        }
        if (! Hash::check($pin, $portal->pin_hash)) {
            // Counted in the database, so two tries at once count twice.
            Portal::query()->whereKey($portal->id)->increment('tries');
            if ($portal->refresh()->tries >= self::TRIES) {
                $portal->update(['tries' => 0, 'locked_until' => now()->addMinutes(self::LOCKED_MINUTES)]);

                return 'locked';
            }

            return 'wrong';
        }
        $portal->update(['tries' => 0, 'locked_until' => null, 'views' => $portal->views + 1, 'seen_at' => now()]);
        $session->regenerate();
        $session->put("portal.{$portal->id}", hash('sha256', $portal->pin_hash));

        return null;
    }

    /** Everything the page shows. @return array<string, mixed> */
    public function content(Portal $portal): array
    {
        $project = $portal->project;
        $has = fn (string $part): bool => in_array($part, $portal->parts, true);
        $all = fn (string $kind): Builder => Record::query()->where('kind', $kind)->where('project_id', $project->id);

        return [
            'progress' => $has('progress') ? $this->progress->of($project) + [
                'dates' => $this->progress->dates($project), 'phases' => $all('phase')->get()->sortBy(fn (Record $one): int => $one->data['place'] ?? 9999)->values(), 'milestones' => $all('milestone')->orderBy('on_date')->get(),
            ] : null,
            'reports' => $has('reports') ? DailyLog::query()->where('project_id', $project->id)->where('status', 'approved')->orderByDesc('log_date')->limit(60)->get() : null,
            'photos' => $has('photos') ? $this->photos($portal)->with('log')->orderByDesc('taken_at')->orderByDesc('id')->limit(48)->get() : null,
            'bills' => $has('bills') ? $this->bills($portal)->orderByDesc('on_date')->get()->map(fn (Record $bill): array => ['id' => $bill->id, 'number' => Kinds::code($bill->kind, $bill->number), 'title' => Kinds::name($bill->kind), 'date' => $bill->data['date'], 'amount' => $bill->amount, 'left' => $this->money->unpaid($bill)])->all() : null,
            'requests' => $has('requests') ? $all('client_request')->with('files')->whereIn('status', ['sent', 'accepted', 'refused'])->orderByDesc('number')->get() : null,
        ];
    }

    /** @return Builder<Photo> what the company chose for its approved reports */
    public function photos(Portal $portal): Builder
    {
        return Photo::query()->where('include_in_report', true)->whereIn('daily_log_id', DailyLog::query()->where('project_id', $portal->project_id)->where('status', 'approved')->select('daily_logs.id'));
    }

    /** @return Builder<Record> what the client was billed */
    public function bills(Portal $portal): Builder
    {
        return Record::query()->where('project_id', $portal->project_id)->where(fn (Builder $q) => $q->where(fn (Builder $in) => $in->where('kind', 'bill')->whereIn('status', ['certified', 'paid']))->orWhere(fn (Builder $in) => $in->where('kind', 'invoice')->where('status', 'issued')));
    }

    /** The client agrees or refuses, with their name. */
    public function answer(Portal $portal, string $request, string $status, string $name, ?string $note): void
    {
        $record = $this->request($portal, $request);
        if ($record->status !== 'sent' || ! in_array($status, ['accepted', 'refused'], true)) {
            throw new ApiException('WRONG_STATE', ['status' => $record->status]);
        }
        $this->records->move($record, $status, $record->lock_version, $note, $name);
    }

    public function request(Portal $portal, string $id): Record
    {
        $found = in_array('requests', $portal->parts, true) && Str::isUuid($id) ? Record::query()->with(['files', 'project'])->where('kind', 'client_request')->where('project_id', $portal->project_id)->whereIn('status', ['sent', 'accepted', 'refused'])->find($id) : null;

        return $found ?? throw new ApiException('NOT_FOUND');
    }

    /** @return array<string, mixed> how a photo is called on the page */
    public static function caption(Photo $photo): array
    {
        return ['text' => (app()->getLocale() === 'en' ? $photo->caption_en ?? $photo->caption_bn : $photo->caption_bn ?? $photo->caption_en) ?? '', 'date' => Resources::time($photo->taken_at) ?? $photo->log->log_date->toDateString()];
    }
}
