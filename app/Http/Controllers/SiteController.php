<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Modules\Admin\AiAdmin;
use App\Modules\Admin\Customers;
use App\Modules\Admin\Overview;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Step;
use App\Modules\Billing\Access;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Companies;
use App\Modules\Site\Accounts;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Signed calls from geckox.net: news about a licence, and everything its administrators see and do here. */
class SiteController extends Controller
{
    public function __construct(private MainSite $site, private AuditLogger $audit) {}

    /** The answer kept here is old now. The next request asks again. */
    public function accessChanged(Request $request): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);
        $id = $request->validate(['user' => 'required|integer'])['user'];
        $user = User::query()->where('geckox_id', $id)->first();
        $user?->forceFill(['access_checked_at' => null])->save();
        if ($user !== null) {
            Cache::forget("access-question:{$user->id}");
        }

        return response()->json(['ok' => true]);
    }

    /** What a new owner must answer first. geckox.net shows the page, the same for every tool (docs/online-tools.md there). */
    public function setup(Request $request, Accounts $accounts, Entitlements $entitlements): JsonResponse
    {
        $user = $this->person($request, $accounts, $entitlements);
        $member = $user->companies()->exists();

        // With a plan of their own they start their own company, also when they are in somebody else's team.
        return response()->json(Company::query()->where('owner_id', $user->id)->exists() || ($member && $user->access === null) ? ['ready' => true] : ['ready' => false, 'member' => $member, 'fields' => [
            ['name' => 'project', 'type' => 'text', 'label' => __('app.setup.project'), 'hint' => __('app.setup.project_hint'), 'max' => 200],
            ['name' => 'report_language', 'type' => 'choice', 'label' => __('app.setup.language'), 'value' => 'bn', 'options' => [['value' => 'bn', 'label' => __('app.setup.bn')], ['value' => 'en', 'label' => __('app.setup.en')]]],
        ]]);
    }

    public function saveSetup(Request $request, Accounts $accounts, Entitlements $entitlements, Companies $companies): JsonResponse
    {
        $user = $this->person($request, $accounts, $entitlements);
        $answers = $request->validate(
            ['answers.company' => 'required|string|max:160', 'answers.project' => 'required|string|max:200', 'answers.report_language' => 'required|in:bn,en'],
            attributes: ['answers.company' => __('app.setup.company'), 'answers.project' => __('app.setup.project'), 'answers.report_language' => __('app.setup.language')],
        )['answers'];
        try {
            $companies->start($user, ['name' => $answers['company'], 'project' => $answers['project'], 'report_language' => $answers['report_language']]);
        } catch (ApiException $error) {
            // Sent twice: the company is there already.
            abort_if($error->errorCode !== 'CONFLICT', $error->status());
        }

        return response()->json(['ok' => true]);
    }

    /** The customer a setup call is about, as geckox.net knows them now. */
    private function person(Request $request, Accounts $accounts, Entitlements $entitlements): User
    {
        abort_unless($this->site->sent($request), 401);
        $data = $request->validate(['locale' => 'required|in:bn,en', 'user' => 'required|array', 'user.id' => 'required|integer', 'access' => 'present|nullable|array']);
        app()->setLocale($data['locale']);
        $user = $accounts->sync($request->input('user'));
        $entitlements->store($user, $request->input('access'));

        return $user;
    }

    public function overview(Request $request, Overview $overview): JsonResponse
    {
        return $this->read($request, [], fn (): array => $overview->numbers());
    }

    public function customers(Request $request, Customers $customers): JsonResponse
    {
        return $this->read($request, $this->paging() + ['state' => ['nullable', Rule::in(Access::STATES)]], fn (array $data): array => $customers->list($data));
    }

    public function customer(Request $request, Customers $customers): JsonResponse
    {
        return $this->read($request, ['company' => 'required|uuid'], fn (array $data): array => $customers->one($this->company($data)));
    }

    public function logs(Request $request, Customers $customers): JsonResponse
    {
        return $this->change($request, 'support.read', ['company' => 'required|uuid'], fn (array $data): array => ['items' => $customers->logs($this->company($data))]);
    }

    public function recheck(Request $request, Customers $customers): JsonResponse
    {
        return $this->change($request, 'access.rechecked', ['company' => 'required|uuid'], fn (array $data): array => ['fresh' => $customers->recheck($company = $this->company($data)), 'customer' => $customers->line($company)]);
    }

    public function suspend(Request $request, Customers $customers): JsonResponse
    {
        return $this->change($request, 'company.suspended', ['company' => 'required|uuid', 'suspend' => 'required|boolean'], function (array $data) use ($customers): array {
            $customers->suspend($company = $this->company($data), $data['suspend'], $data['reason']);

            return ['customer' => $customers->line($company)];
        });
    }

    public function extra(Request $request, Customers $customers): JsonResponse
    {
        return $this->change($request, 'quota.extra', ['company' => 'required|uuid', 'feature' => ['required', Rule::in([Quota::AI_LOGS, Quota::VOICE])], 'amount' => 'required|integer|min:1|max:100000'], function (array $data) use ($customers): array {
            $customers->extra($company = $this->company($data), $data['feature'], $data['amount']);

            return ['customer' => $customers->line($company)];
        });
    }

    public function releaseDevice(Request $request, Customers $customers): JsonResponse
    {
        return $this->change($request, 'device.released', ['company' => 'required|uuid', 'device' => 'required|uuid'], function (array $data) use ($customers): array {
            $customers->releaseDevice($this->company($data), $data['device']);

            return [];
        });
    }

    public function runs(Request $request, AiAdmin $ai): JsonResponse
    {
        return $this->read($request, $this->paging() + ['status' => 'nullable|in:waiting,running,budget,done,failed', 'step' => ['nullable', Rule::in(Step::NAMES)]], fn (array $data): array => $ai->runs($data));
    }

    public function retry(Request $request, AiAdmin $ai): JsonResponse
    {
        return $this->change($request, 'ai.retried', ['run' => 'required|uuid'], fn (array $data): array => ['company' => $ai->retry($data['run'])]);
    }

    public function settings(Request $request, AiAdmin $ai): JsonResponse
    {
        return $this->read($request, [], fn (): array => $ai->settings());
    }

    public function saveSettings(Request $request, AiAdmin $ai): JsonResponse
    {
        return $this->change($request, 'settings.changed', [
            'settings' => 'required|array', 'settings.ai_on' => 'sometimes|boolean', 'settings.ai_text' => 'sometimes|boolean', 'settings.ai_plans' => 'sometimes|list', 'settings.ai_plans.*' => ['distinct', Rule::in(Allowance::PLANS)], 'settings.ai_steps' => 'sometimes|array:'.implode(',', Step::NAMES), 'settings.ai_steps.*' => 'array:provider,model,thinking', 'settings.ai_steps.*.provider' => 'required|in:gemini,soniox',
            'settings.ai_steps.*.model' => 'required|string|max:60|regex:/^[a-z0-9.\-]+$/', 'settings.ai_steps.*.thinking' => 'required|in:low,medium,high', 'settings.ai_prices' => 'sometimes|array', 'settings.ai_prices.*' => 'array', 'settings.ai_prices.*.*.from' => 'required|date_format:Y-m-d',
            'settings.ai_prices.*.*.input' => 'nullable|numeric|min:0', 'settings.ai_prices.*.*.output' => 'nullable|numeric|min:0', 'settings.ai_prices.*.*.minute' => 'nullable|numeric|min:0',
            'settings.ai_budget_day_usd' => 'sometimes|numeric|min:0|max:10000', 'settings.ai_budget_company_day_usd' => 'sometimes|numeric|min:0|max:10000', 'settings.audio_days' => 'sometimes|integer|min:7|max:3650',
            'settings.announcement' => 'sometimes|nullable|array:text_bn,text_en,ends_at', 'settings.announcement.text_bn' => 'required_with:settings.announcement|string|max:500', 'settings.announcement.text_en' => 'required_with:settings.announcement|string|max:500', 'settings.announcement.ends_at' => 'nullable|date',
        ], function (array $data) use ($ai): array {
            $ai->save($data['settings']);

            return $ai->settings();
        });
    }

    public function test(Request $request, AiAdmin $ai): JsonResponse
    {
        return $this->change($request, 'ai.tested', ['step' => ['required', Rule::in(Step::NAMES)]], fn (array $data): array => $ai->test($data['step']));
    }

    /** What administrators did here, and why. */
    public function audit(Request $request): JsonResponse
    {
        return $this->read($request, $this->paging(), function (array $data): array {
            $found = DB::table('audit_logs')->leftJoin('companies', 'companies.id', '=', 'audit_logs.company_id')->where('action', 'like', 'admin.%');

            return ['items' => (clone $found)->orderByDesc('audit_logs.id')->forPage($data['page'], $data['per_page'])->get(['audit_logs.id', 'action', 'details', 'companies.name as company', 'audit_logs.created_at'])
                ->map(fn (object $row): array => ['details' => json_decode((string) $row->details, true)] + (array) $row)->all(), 'total' => $found->count()];
        });
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  Closure(array<string, mixed>): array<string, mixed>  $work
     */
    private function read(Request $request, array $rules, Closure $work): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);
        try {
            return response()->json(['ok' => true] + $work($request->validate($rules)));
        } catch (ApiException $refusal) {
            return response()->json(['ok' => false, 'error' => $refusal->body()], $refusal->status());
        }
    }

    /**
     * A change names the administrator and the reason, and works once: a copy of the same call is refused.
     *
     * @param  array<string, mixed>  $rules
     * @param  Closure(array<string, mixed>): array<string, mixed>  $work
     */
    private function change(Request $request, string $action, array $rules, Closure $work): JsonResponse
    {
        return $this->read($request, $rules + ['admin' => 'required|integer', 'reason' => 'required|string|min:3|max:300', 'request' => 'required|uuid'], function (array $data) use ($action, $work): array {
            if (! Cache::add('site-request:'.$data['request'], true, 600)) {
                throw new ApiException('CONFLICT');
            }
            $answer = $work($data);
            $this->audit->record("admin.$action", ['admin' => $data['admin'], 'reason' => $data['reason']] + array_diff_key($data, array_flip(['company', 'request'])), companyId: $data['company'] ?? $answer['company'] ?? null);

            return $answer;
        });
    }

    /** @return array<string, string> */
    private function paging(): array
    {
        return ['search' => 'nullable|string|max:100', 'page' => 'required|integer|min:1', 'per_page' => 'required|integer|min:1|max:100'];
    }

    /** @param array<string, mixed> $data */
    private function company(array $data): Company
    {
        return Company::query()->with('owner')->find($data['company']) ?? throw new ApiException('NOT_FOUND');
    }
}
