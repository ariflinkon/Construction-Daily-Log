<?php

namespace App\Modules\Records;

use App\Models\Company;
use App\Models\WebhookDelivery;
use App\Modules\Companies\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message to one webhook. */
class SendWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public string $companyId, public string $deliveryId) {}

    public function handle(Tenant $tenant, Webhooks $webhooks): void
    {
        $company = Company::query()->with('owner')->find($this->companyId);
        if ($company === null) {
            return;
        }
        $tenant->run($company, function () use ($webhooks): void {
            $delivery = WebhookDelivery::query()->with('webhook')->find($this->deliveryId);
            if ($delivery !== null) {
                $webhooks->send($delivery);
            }
        });
    }
}
