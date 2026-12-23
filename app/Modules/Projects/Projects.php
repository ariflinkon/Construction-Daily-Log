<?php

namespace App\Modules\Projects;

use App\Models\Company;
use App\Models\Project;
use App\Modules\Billing\Access;
use App\Modules\Companies\Tenant;
use App\Modules\Devices\ChangeFeed;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Projects
{
    public function __construct(private Tenant $tenant, private Access $access, private AuditLogger $audit, private ChangeFeed $feed) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Project
    {
        $this->tenant->authorize('projects.write');

        return DB::transaction(function () use ($data): Project {
            $this->assertRoom();
            $data['code'] = $this->code($data['code'] ?? null);
            $project = Project::query()->create([...$data, 'glossary_terms' => $this->terms($data['glossary_terms'] ?? []), 'created_by' => $this->tenant->user()?->id]);
            $this->audit->record('project.created', ['project' => $project->id]);

            return $project->load('members');
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Project $project, array $data): Project
    {
        $this->tenant->authorize('projects.write');

        return DB::transaction(function () use ($project, $data): Project {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            if ($data['lock_version'] !== $project->lock_version) {
                throw new ApiException('CONFLICT', ['current' => Resources::project($project->load('members'))]);
            }
            unset($data['lock_version']);
            if (isset($data['code'])) {
                $data['code'] = $this->code($data['code'], $project);
            }
            if (array_key_exists('glossary_terms', $data)) {
                $data['glossary_terms'] = $this->terms($data['glossary_terms'] ?? []);
            }
            if (($data['status'] ?? $project->status) === 'active' && $project->status !== 'active') {
                $this->assertRoom();
            }
            $project->fill($data);
            $project->lock_version++;
            $project->save();

            return $project->load('members');
        });
    }

    /** @param list<string> $userIds */
    public function setMembers(Project $project, array $userIds): Project
    {
        $this->tenant->authorize('projects.write');
        $company = $this->tenant->company();
        // Only people of this company, whatever was sent.
        $allowed = $company->users()->wherePivotIn('role', ['engineer', 'storekeeper', 'viewer'])->whereKey($userIds)->pluck('users.id')->all();
        DB::transaction(function () use ($project, $allowed, $company): void {
            $changes = $project->members()->syncWithPivotValues($allowed, ['company_id' => $company->id]);
            foreach ([...$changes['attached'], ...$changes['detached']] as $userId) {
                $this->feed->reset($company->id, $userId);
            }
            $project->touch();
        });
        $this->audit->record('project.members', ['project' => $project->id, 'people' => count($allowed)]);

        return $project->load('members');
    }

    private function assertRoom(): void
    {
        $company = $this->tenant->company();
        // Projects of one company are counted one at a time.
        Company::query()->whereKey($company->id)->lockForUpdate()->first();
        $limit = $this->access->limit($company, 'max_projects');
        $used = Project::query()->where('status', 'active')->count();
        if ($limit !== null && $used >= $limit) {
            throw new ApiException('PROJECT_LIMIT_REACHED', ['used' => $used, 'limit' => $limit]);
        }
    }

    /** The code goes into report numbers and file names, so it stays short and plain. */
    private function code(?string $wanted, ?Project $self = null): string
    {
        $taken = fn (string $code): bool => Project::query()->where('code', $code)->when($self, fn ($query) => $query->whereKeyNot($self->id))->exists();
        if ($wanted !== null) {
            $code = Str::upper($wanted);
            if ($taken($code)) {
                throw ValidationException::withMessages(['code' => __('app.code_taken')]);
            }

            return $code;
        }
        for ($n = Project::query()->count() + 1; $taken($code = sprintf('P%02d', $n)); $n++);

        return $code;
    }

    /**
     * @param  array<int, mixed>  $terms
     * @return list<string>
     */
    private function terms(array $terms): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map(fn ($term): string => trim((string) preg_replace('/\s+/u', ' ', (string) $term)), $terms)))), 0, 30);
    }
}
