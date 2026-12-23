<?php

namespace App\Modules\Companies;

use App\Models\ApiKey;
use App\Modules\Billing\Plans;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Keys with which another program of the company reads records and reports. A key acts as the owner who made it. */
final class ApiKeys
{
    public const PREFIX = 'sl_key_';

    /** Everything else stays closed for a key: people, settings, keys and uploads. */
    private const READS = ['api.kinds', 'api.records', 'api.records.show', 'api.records.history', 'api.records.pdf', 'api.records.file', 'api.record-files.show', 'api.choices', 'api.figures', 'api.figures.show', 'api.figures.file', 'api.books.tally', 'api.projects', 'api.projects.show', 'api.logs', 'api.logs.show'];

    private const WRITES = ['api.records.create', 'api.records.update', 'api.records.move', 'api.records.delete', 'api.records.files.add'];

    public function __construct(private Tenant $tenant, private Plans $plans) {}

    /** @return array{ApiKey, string} the key and its words, which are shown only once */
    public function create(string $name, bool $canWrite): array
    {
        $this->tenant->authorize('company.manage');
        $this->plans->require($this->tenant->company(), 'api');
        if (ApiKey::query()->whereNull('revoked_at')->count() >= 10) {
            throw new ApiException('CONFLICT', ['reason' => 'most']);
        }
        $token = self::PREFIX.Str::random(48);

        return [ApiKey::query()->create(['user_id' => $this->tenant->user()?->id, 'name' => $name, 'token_hash' => hash('sha256', $token), 'hint' => substr($token, -4), 'can_write' => $canWrite])->refresh(), $token];
    }

    public function find(string $token): ApiKey
    {
        $key = ApiKey::query()->withoutGlobalScope('company')->with('user')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first() ?? throw new ApiException('UNAUTHENTICATED');
        if ($key->used_at === null || $key->used_at->lt(now()->subMinutes(5))) {
            $key->update(['used_at' => now()]);
        }

        return $key;
    }

    /** Asked before anything else, so a key opens nothing that is not on the lists, also outside the company. */
    public function check(ApiKey $key, Request $request): void
    {
        $name = (string) $request->route()?->getName();
        if (! in_array($name, self::READS, true) && ! ($key->can_write && in_array($name, self::WRITES, true))) {
            throw new ApiException('FORBIDDEN');
        }
    }
}
