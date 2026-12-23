<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Portal;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Modules\Billing\Plans;
use App\Modules\Companies\ApiKeys;
use App\Modules\Companies\Portals;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Options;
use App\Modules\Records\Webhooks;
use App\Modules\Reports\Mails;
use App\Modules\System\Push;
use App\Support\Api;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the owner sets up: rates and limits, pages for clients, keys for other programs, and news on the phone. */
class LinkController extends Controller
{
    public function __construct(private Tenant $tenant, private Plans $plans) {}

    public function options(Options $options): JsonResponse
    {
        $this->tenant->authorize('money.see');

        return Api::ok(['options' => $options->all(), 'mail_works' => Mails::works()]);
    }

    public function setOptions(Request $request, Options $options): JsonResponse
    {
        $this->tenant->authorize('company.manage');
        $data = $request->validate(Options::RULES);
        foreach (['mail' => ['mail_daily', 'mail_weekly', 'mail_monthly'], 'limits' => ['approval_limit']] as $part => $names) {
            if (array_filter(array_intersect_key($data, array_flip($names))) !== []) {
                $this->plans->require($this->tenant->company(), $part);
            }
        }
        $options->set($data);

        return $this->options($options);
    }

    public function portals(): JsonResponse
    {
        $this->tenant->authorize('company.manage');

        return Api::ok(['portals' => Portal::query()->with('project')->whereNull('revoked_at')->orderByDesc('created_at')->get()->map(self::portal(...))->all()]);
    }

    public function addPortal(Request $request, Portals $portals): JsonResponse
    {
        $data = $request->validate(['project_id' => 'required|uuid', 'name' => 'required|string|max:120', 'pin' => 'required|digits_between:4,8', 'parts' => 'required|array|min:1', 'parts.*' => ['distinct', Rule::in(Portals::PARTS)]]);

        return Api::ok(self::portal($portals->create($data['project_id'], $data['name'], $data['pin'], $data['parts'])), 201);
    }

    public function removePortal(Portal $portal): JsonResponse
    {
        $this->tenant->authorize('company.manage');
        $portal->update(['revoked_at' => $portal->revoked_at ?? now()]);

        return Api::ok();
    }

    /** @return array<string, mixed> */
    private static function portal(Portal $portal): array
    {
        return ['id' => $portal->id, 'name' => $portal->name, 'project_id' => $portal->project_id, 'project' => $portal->project->code, 'parts' => $portal->parts, 'url' => route('portal', $portal->token), 'views' => $portal->views, 'seen_at' => Resources::time($portal->seen_at), 'created_at' => Resources::time($portal->created_at)];
    }

    public function keys(): JsonResponse
    {
        $this->tenant->authorize('company.manage');

        return Api::ok(['keys' => ApiKey::query()->whereNull('revoked_at')->orderByDesc('created_at')->get()->map(self::key(...))->all()]);
    }

    /** The key itself is shown this one time. */
    public function addKey(Request $request, ApiKeys $keys): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'can_write' => 'required|boolean']);
        [$key, $token] = $keys->create($data['name'], $data['can_write']);

        return Api::ok(self::key($key) + ['token' => $token], 201);
    }

    public function removeKey(ApiKey $key): JsonResponse
    {
        $this->tenant->authorize('company.manage');
        $key->update(['revoked_at' => $key->revoked_at ?? now()]);

        return Api::ok();
    }

    /** @return array<string, mixed> */
    private static function key(ApiKey $key): array
    {
        return ['id' => $key->id, 'name' => $key->name, 'hint' => $key->hint, 'can_write' => $key->can_write, 'used_at' => Resources::time($key->used_at), 'created_at' => Resources::time($key->created_at)];
    }

    public function webhooks(): JsonResponse
    {
        $this->tenant->authorize('company.manage');

        return Api::ok(['webhooks' => Webhook::query()->orderByDesc('created_at')->get()->map(self::webhook(...))->all(), 'events' => Webhooks::EVENTS,
            'deliveries' => WebhookDelivery::query()->orderByDesc('created_at')->limit(30)->get()->map(fn (WebhookDelivery $one): array => ['id' => $one->id, 'webhook_id' => $one->webhook_id, 'event' => $one->event, 'status' => $one->status, 'answer' => $one->answer, 'attempts' => $one->attempts, 'created_at' => Resources::time($one->created_at)])->all()]);
    }

    /** The secret for checking the signature is shown this one time. */
    public function addWebhook(Request $request, Webhooks $webhooks): JsonResponse
    {
        $data = $request->validate(['url' => 'required|string|max:500', 'events' => 'required|array|min:1', 'events.*' => ['distinct', Rule::in(Webhooks::EVENTS)]]);
        [$webhook, $secret] = $webhooks->add($data['url'], $data['events']);

        return Api::ok(self::webhook($webhook->refresh()) + ['secret' => $secret], 201);
    }

    public function changeWebhook(Request $request, Webhook $webhook): JsonResponse
    {
        $this->tenant->authorize('company.manage');
        $webhook->update(['active' => $request->validate(['active' => 'required|boolean'])['active'], 'failures' => 0]);

        return Api::ok(self::webhook($webhook));
    }

    public function removeWebhook(Webhook $webhook): JsonResponse
    {
        $this->tenant->authorize('company.manage');
        $webhook->delete();

        return Api::ok();
    }

    /** @return array<string, mixed> */
    private static function webhook(Webhook $webhook): array
    {
        return ['id' => $webhook->id, 'url' => $webhook->url, 'events' => $webhook->events, 'active' => $webhook->active, 'last_status' => $webhook->last_status, 'last_at' => Resources::time($webhook->last_at), 'created_at' => Resources::time($webhook->created_at)];
    }

    public function pushKey(Push $push): JsonResponse
    {
        return Api::ok(['public_key' => $push->publicKey()]);
    }

    public function addPush(Request $request, Push $push): JsonResponse
    {
        $data = $request->validate(['endpoint' => 'required|string|max:1000', 'p256dh' => 'required|string|max:200', 'auth' => 'required|string|max:100']);
        $push->add($data['endpoint'], $data['p256dh'], $data['auth']);

        return Api::ok(null, 201);
    }

    public function removePush(Request $request, Push $push): JsonResponse
    {
        $push->remove($request->validate(['endpoint' => 'required|string|max:1000'])['endpoint']);

        return Api::ok();
    }
}
