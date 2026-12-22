<?php

namespace App\Modules\Admin;

use App\Models\AiRun;
use App\Models\Announcement;
use App\Models\Company;
use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Drivers\Soniox;
use App\Modules\Ai\Engine;
use App\Modules\Ai\Pipeline;
use App\Modules\Companies\Tenant;
use App\Modules\System\Settings;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Support\Facades\DB;
use Throwable;

/** The AI log and the settings of the tool. Keys are never shown, only whether they are there. */
final class AiAdmin
{
    public function __construct(private Tenant $tenant, private Settings $settings, private Engine $engine, private Allowance $allowance) {}

    /**
     * @param  array{search?: string|null, status?: string|null, step?: string|null, page: int, per_page: int}  $filter
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function runs(array $filter): array
    {
        $found = DB::table('ai_runs')->join('companies', 'companies.id', '=', 'ai_runs.company_id')
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('ai_runs.status', $status))->when($filter['step'] ?? null, fn ($query, $step) => $query->where('step', $step))
            ->when($filter['search'] ?? null, fn ($query, $search) => $query->where('companies.name', 'like', "%$search%"));
        $rows = (clone $found)->orderByDesc('ai_runs.created_at')->orderBy('ai_runs.id')->forPage($filter['page'], $filter['per_page'])
            ->get(['ai_runs.id', 'companies.name as company', 'ai_runs.company_id', 'step', 'provider', 'model', 'ai_runs.status', 'attempts', 'input_tokens', 'output_tokens', 'audio_seconds', 'cost_usd', 'latency_ms', 'error_code', 'ai_runs.created_at']);

        return ['items' => $rows->map(fn (object $row): array => [...(array) $row, 'audio_seconds' => (float) $row->audio_seconds, 'cost_usd' => (float) $row->cost_usd, 'created_at' => Resources::time(now()->parse($row->created_at))])->all(), 'total' => $found->count()];
    }

    public function retry(string $id): string
    {
        $run = AiRun::query()->withoutGlobalScope('company')->find($id) ?? throw new ApiException('NOT_FOUND');
        $this->tenant->run(Company::query()->with('owner')->findOrFail($run->company_id), fn () => app(Pipeline::class)->again($run));

        return $run->company_id;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $notice = Announcement::query()->latest('starts_at')->first();

        return [
            'settings' => $this->settings->all(),
            'providers' => array_map(fn (string $name): array => ['key' => $this->engine->hasKey($name) ? 'set' : ($this->engine->free() && $name === 'gemini' ? 'free' : 'missing'), 'steps' => Engine::DRIVERS[$name]['steps']], array_combine($names = ['gemini', 'soniox'], $names)),
            'obstacle' => $this->engine->obstacle(), 'ai_state' => $this->allowance->state(), 'free' => $this->engine->free(),
            'announcement' => $notice === null ? null : ['text_bn' => $notice->text_bn, 'text_en' => $notice->text_en, 'ends_at' => Resources::time($notice->ends_at)],
        ];
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        foreach ($values['ai_steps'] ?? [] as $name => $step) {
            if (! in_array($name, Engine::DRIVERS[$step['provider']]['steps'], true)) {
                throw new ApiException('VALIDATION_FAILED', ['fields' => ["ai_steps.$name" => ["{$step['provider']} cannot do $name."]]]);
            }
        }
        DB::transaction(function () use ($values): void {
            foreach (array_intersect_key($values, config('sitelog.settings')) as $name => $value) {
                $this->settings->set($name, $value);
            }
            if (array_key_exists('announcement', $values)) {
                Announcement::query()->delete();
                if ($values['announcement'] !== null) {
                    Announcement::query()->create([...$values['announcement'], 'starts_at' => now()]);
                }
            }
        });
    }

    /** One small question to the provider of a step, so a wrong key or model shows at once. @return array{works: bool, reason: string|null, milliseconds: int} */
    public function test(string $name): array
    {
        $start = hrtime(true);
        $reason = null;
        try {
            $step = $this->engine->step($name);
            if ($this->engine->price($step->model) === null) {
                throw new AiFailure('PRICE');
            }
            $step->provider === 'soniox' ? app(Soniox::class)->ping() : $this->engine->translator($step)->translate($step, ['a' => 'রড বাঁধাই'], 'en', []);
        } catch (AiFailure $failure) {
            $reason = $failure->reason;
        } catch (Throwable $error) {
            report($error);
            $reason = 'SERVER';
        }

        return ['works' => $reason === null, 'reason' => $reason, 'milliseconds' => intdiv(hrtime(true) - $start, 1_000_000)];
    }
}
