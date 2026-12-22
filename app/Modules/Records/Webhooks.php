<?php

namespace App\Modules\Records;

use App\Models\Record;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use App\Support\Soon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Tells a program of the company that something happened. The message is signed, and it says what changed but not what it is worth. */
final class Webhooks
{
    public const EVENTS = ['record.created', 'record.changed', 'record.moved', 'record.deleted', 'log.approved'];

    /** Minutes before the next try. */
    private const PAUSES = [1, 10, 60];

    /** After so many failures in a row an address is switched off. */
    private const MOST_FAILURES = 20;

    public function __construct(private Tenant $tenant, private Plans $plans) {}

    /** @param array<string, mixed> $data */
    public function tell(string $event, ?Record $record, array $data = []): void
    {
        if (! $this->plans->has($this->tenant->company(), 'api')) {
            return;
        }
        if ($record !== null) {
            $data = ['id' => $record->id, 'kind' => $record->kind, 'number' => Kinds::code($record->kind, $record->number), 'status' => $record->status, 'project_id' => $record->project_id];
        }
        foreach (Webhook::query()->where('active', true)->get()->filter(fn (Webhook $hook): bool => in_array($event, $hook->events, true)) as $hook) {
            $delivery = WebhookDelivery::query()->create(['webhook_id' => $hook->id, 'event' => $event, 'payload' => ['event' => $event, 'at' => now()->toIso8601ZuluString(), 'data' => $data]]);
            Soon::push(new SendWebhook($delivery->company_id, $delivery->id));
        }
    }

    /** @param list<string> $events @return array{Webhook, string} the webhook and its secret, which is shown only once */
    public function add(string $url, array $events): array
    {
        $this->plans->require($this->tenant->company(), 'api');
        $this->tenant->authorize('company.manage');
        if (Webhook::query()->count() >= 10) {
            throw new ApiException('CONFLICT', ['reason' => 'most']);
        }
        if (self::address($url) === null) {
            throw ValidationException::withMessages(['url' => __('records.refusals.address')]);
        }
        $secret = 'whsec_'.Str::random(40);

        return [Webhook::query()->create(['url' => $url, 'events' => array_values($events), 'secret' => $secret]), $secret];
    }

    public function send(WebhookDelivery $delivery): void
    {
        $hook = $delivery->webhook;
        if ($delivery->status !== 'waiting' || ! $hook->active) {
            return;
        }
        $body = json_encode($delivery->payload + ['id' => $delivery->id], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $time = (string) now()->timestamp;
        $status = null;
        // Looked up right before the call and pinned, so a name cannot turn into an address inside the host in between.
        $address = self::address($hook->url);
        if ($address !== null) {
            try {
                $status = Http::withBody($body, 'application/json')->withHeaders(['User-Agent' => 'GeckoX-Site-Log-Webhook/1', 'X-SiteLog-Event' => $delivery->event, 'X-SiteLog-Timestamp' => $time, 'X-SiteLog-Signature' => 'sha256='.hash_hmac('sha256', "$time.$body", $hook->secret)])
                    ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [parse_url($hook->url, PHP_URL_HOST).':443:'.$address]]])->connectTimeout(5)->timeout(10)->post($hook->url)->status();
            } catch (Throwable) {
                // No answer is the same as a bad one.
            }
        }
        $good = $status !== null && $status >= 200 && $status < 300;
        $tries = $delivery->attempts + 1;
        $again = ! $good && $tries <= count(self::PAUSES);
        $delivery->update(['attempts' => $tries, 'answer' => $status, 'status' => $good ? 'done' : ($again ? 'waiting' : 'failed')]);
        $failures = $good ? 0 : $hook->failures + 1;
        $hook->update(['last_status' => $status, 'last_at' => now(), 'failures' => $failures, 'active' => $failures < self::MOST_FAILURES]);
        if ($again) {
            Soon::push(new SendWebhook($delivery->company_id, $delivery->id), self::PAUSES[$tries - 1]);
        }
    }

    /** The public address behind an https name, or null when it is not one we may call. */
    public static function address(string $url): ?string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || ($parts['port'] ?? 443) !== 443) {
            return null;
        }
        $address = filter_var($parts['host'], FILTER_VALIDATE_IP) ?: (app()->bound('site-log.resolver') ? app('site-log.resolver')($parts['host']) : gethostbyname($parts['host']));

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ?: null;
    }
}
