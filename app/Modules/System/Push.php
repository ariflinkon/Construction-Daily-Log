<?php

namespace App\Modules\System;

use App\Models\Notification;
use App\Models\PushDevice;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use App\Support\Brand;
use App\Support\Resources;
use Illuminate\Support\Facades\Crypt;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/** News on the phone, also while the app is closed. The browser of the phone keeps the address, and we keep it encrypted. */
class Push
{
    /** The push services of the browsers people use. Any other address is refused, so nobody can make us call one. */
    private const HOSTS = '/(^|\.)(googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/';

    public function __construct(private Settings $settings, private Tenant $tenant) {}

    /** The keys of this installation, made once. @return array{publicKey: string, privateKey: string} */
    private function keys(): array
    {
        $kept = $this->settings->get('push_keys');
        if ($kept === null) {
            $keys = VAPID::createVapidKeys();
            $this->settings->set('push_keys', $kept = ['publicKey' => $keys['publicKey'], 'privateKey' => Crypt::encryptString($keys['privateKey'])]);
        }

        return ['publicKey' => $kept['publicKey'], 'privateKey' => Crypt::decryptString($kept['privateKey'])];
    }

    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    public function add(string $endpoint, string $p256dh, string $auth): void
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || ! preg_match(self::HOSTS, $parts['host'] ?? '')) {
            throw new ApiException('VALIDATION_FAILED', ['fields' => ['endpoint' => [__('records.refusals.address')]]]);
        }
        PushDevice::query()->updateOrCreate(['user_id' => $this->tenant->user()->id, 'endpoint_hash' => hash('sha256', $endpoint)], ['subscription' => ['endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]]]);
    }

    public function remove(string $endpoint): void
    {
        PushDevice::query()->where(['user_id' => $this->tenant->user()->id, 'endpoint_hash' => hash('sha256', $endpoint)])->delete();
    }

    /** @param list<string> $ids notifications */
    public function send(array $ids): void
    {
        $news = Notification::query()->with('user')->whereIn('id', $ids)->get();
        $devices = PushDevice::query()->whereIn('user_id', $news->pluck('user_id'))->get()->groupBy('user_id');
        if ($devices->isEmpty()) {
            return;
        }
        $push = $this->client();
        $byEndpoint = [];
        foreach ($news as $one) {
            foreach ($devices[$one->user_id] ?? [] as $device) {
                $text = Resources::notification($one)[$one->user->locale === 'en' ? 'text_en' : 'text_bn'];
                $push->queueNotification(Subscription::create($device->subscription + ['contentEncoding' => 'aes128gcm']), json_encode(['title' => Brand::name(), 'body' => $text, 'url' => Resources::linkOf($one)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ['TTL' => 86400]);
                $byEndpoint[$device->subscription['endpoint']] = $device;
            }
        }
        foreach ($push->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                ($byEndpoint[$report->getEndpoint()] ?? null)?->delete();
            }
        }
    }

    protected function client(): WebPush
    {
        return new WebPush(['VAPID' => ['subject' => config('app.url')] + $this->keys()], [], 10);
    }
}
