<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\CompanyProfile;
use App\Models\Signatory;
use App\Models\User;
use App\Modules\Projects\Projects;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Files;
use Illuminate\Support\Facades\DB;

/** Making a company, its details and its look on paper. */
final class Companies
{
    public function __construct(private Tenant $tenant, private AuditLogger $audit, private Files $files) {}

    /**
     * Three answers are enough to start: the company, the first project and the report language.
     *
     * @param  array{name: string, project: string, report_language: string}  $data
     */
    public function start(User $user, array $data): Company
    {
        if ($user->access === null) {
            throw new ApiException('READ_ONLY');
        }

        return DB::transaction(function () use ($user, $data): Company {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            // One licence covers one company.
            if (Company::query()->where('owner_id', $user->id)->exists()) {
                throw new ApiException('CONFLICT');
            }
            $company = Company::query()->create(['owner_id' => $user->id, 'name' => $data['name']]);
            $company->users()->attach($user, ['role' => 'owner']);
            $bangla = $data['report_language'] === 'bn';
            CompanyProfile::query()->create(['company_id' => $company->id, $bangla ? 'name_bn' : 'name_en' => $data['name'], 'report_language' => $data['report_language'], 'report_digits' => $data['report_language']]);
            $user->update(['current_company_id' => $company->id]);
            $this->tenant->set($company, $user);
            app(Projects::class)->create(['name_bn' => $data['project']]);
            $this->audit->record('company.created');

            return $company;
        });
    }

    public function profile(): CompanyProfile
    {
        return CompanyProfile::query()->firstOrCreate(['company_id' => $this->tenant->idOrFail()]);
    }

    /** @param array<string, mixed> $data */
    public function update(array $data): CompanyProfile
    {
        $this->tenant->authorize('company.manage');

        return DB::transaction(function () use ($data): CompanyProfile {
            $profile = CompanyProfile::query()->lockForUpdate()->findOrFail($this->tenant->idOrFail());
            if (($data['lock_version'] ?? $profile->lock_version) !== $profile->lock_version) {
                throw new ApiException('CONFLICT', ['current' => $profile->lock_version]);
            }
            if (isset($data['name'])) {
                $this->tenant->company()->update(['name' => $data['name']]);
            }
            foreach ($data['signatories'] ?? [] as $signatory) {
                Signatory::query()->updateOrCreate(['slot' => $signatory['slot']], ['name' => $signatory['name'] ?? null, 'title' => $signatory['title'] ?? null]);
            }
            $profile->fill(array_diff_key($data, array_flip(['name', 'signatories', 'lock_version'])));
            $profile->lock_version++;
            $profile->save();

            return $profile;
        });
    }

    /** The logo, the seal or a signature. An image is drawn again, so nothing hidden in the file is kept. */
    public function setImage(string $which, string $bytes): void
    {
        $this->tenant->authorize('company.manage');
        $path = $this->files->storePng($bytes, 'branding', $which === 'logo' ? 600 : 500);
        $this->replaceImage($which, $path);
    }

    public function removeImage(string $which): void
    {
        $this->tenant->authorize('company.manage');
        $this->replaceImage($which, null);
    }

    public function imagePath(string $which): ?string
    {
        return in_array($which, ['logo', 'seal'], true) ? $this->profile()->{$which.'_path'} : Signatory::query()->where('slot', $this->slot($which))->value('signature_path');
    }

    private function replaceImage(string $which, ?string $path): void
    {
        $old = $this->imagePath($which);
        in_array($which, ['logo', 'seal'], true)
            ? $this->profile()->update([$which.'_path' => $path])
            : Signatory::query()->updateOrCreate(['slot' => $this->slot($which)], ['signature_path' => $path]);
        // Earlier PDFs are files of their own, so the old image can go.
        $this->files->delete($old);
        $this->audit->record('company.image', ['image' => $which, 'removed' => $path === null]);
    }

    private function slot(string $which): string
    {
        return substr($which, strlen('signature-'));
    }

    /** Support staff may look only while this is on. */
    public function allowSupport(int $hours): void
    {
        $this->tenant->authorize('company.manage');
        $this->tenant->company()->update(['support_until' => $hours === 0 ? null : now()->addHours($hours)]);
        $this->audit->record('company.support', ['hours' => $hours]);
    }

    /** Everything is removed 30 days later, unless the owner changes their mind. */
    public function requestDeletion(bool $delete): void
    {
        $this->tenant->authorize('company.manage');
        $this->tenant->company()->update(['delete_requested_at' => $delete ? now() : null]);
        $this->audit->record($delete ? 'company.delete_requested' : 'company.delete_cancelled');
    }
}
