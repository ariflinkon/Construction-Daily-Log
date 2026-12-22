<?php

/* One of many processes that do the same thing at the same moment. ParallelTest starts them. */

use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Logs;
use App\Support\ApiException;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[, $work, $company, $project, $start] = $argv;
$company = Company::query()->with('owner')->findOrFail($company);
$app->make(Tenant::class)->set($company, User::query()->findOrFail($company->owner_id));
$project = Project::query()->findOrFail($project);
usleep(max(0, (int) (((float) $start - microtime(true)) * 1_000_000)));
try {
    $work === 'quota' ? app(Quota::class)->take($company, Quota::AI_LOGS, 1, 'test') : app(Logs::class)->create($project, ['date' => '2026-12-20']);
    echo 'done';
} catch (ApiException $refusal) {
    echo $refusal->body()['code'];
}
