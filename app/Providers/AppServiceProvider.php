<?php

namespace App\Providers;

use App\Models\ApiKey;
use App\Models\AppDevice;
use App\Models\DailyLog;
use App\Models\Export;
use App\Models\Invitation;
use App\Models\LogItem;
use App\Models\Notification;
use App\Models\Photo;
use App\Models\Portal;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordFile;
use App\Models\Report;
use App\Models\ShareLink;
use App\Models\Upload;
use App\Models\VoiceNote;
use App\Models\Webhook;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Records;
use App\Modules\System\Settings;
use App\Modules\Weather\MetNorway;
use App\Modules\Weather\Source;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
        $this->app->scoped(Settings::class);
        $this->app->bind(Source::class, MetNorway::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
        $this->bindRecords();
        $this->limitRates();
    }

    /**
     * Every record of an address is looked up inside the company and the projects of the person.
     * What they may not see does not exist for them: 404, never 403.
     */
    private function bindRecords(): void
    {
        $find = function (string $name, callable $query): void {
            Route::bind($name, function (string $id) use ($query): Model {
                return (Str::isUuid($id) ? $query()->find($id) : null) ?? throw new ApiException('NOT_FOUND');
            });
        };
        $inLog = fn (string $model): callable => fn () => $model::query()->whereIn('daily_log_id', DailyLog::query()->visible()->select('daily_logs.id'));
        // Its own notifications and exports; everything else by project.
        $me = fn (): string => app(Tenant::class)->user()->id ?? '';

        $find('project', fn () => Project::query()->visible());
        $find('log', fn () => DailyLog::query()->visible());
        foreach (['item' => LogItem::class, 'voice' => VoiceNote::class, 'photo' => Photo::class, 'upload' => Upload::class] as $name => $model) {
            $find($name, $inLog($model));
        }
        $reports = fn () => Report::query()->visible();
        $find('report', $reports);
        $find('share', fn () => ShareLink::query()->whereIn('report_id', $reports()->select('reports.id')));
        $find('invitation', fn () => Invitation::query());
        $find('device', fn () => AppDevice::query());
        $find('notification', fn () => Notification::query()->where('user_id', $me()));
        $find('export', fn () => Export::query());
        $find('portal', fn () => Portal::query());
        $find('key', fn () => ApiKey::query());
        $find('webhook', fn () => Webhook::query());
        // Each kind has its own rule about who may see it.
        $record = function (string $id): Record {
            $found = Str::isUuid($id) ? Record::query()->find($id) : null;

            return $found !== null && app(Records::class)->mayRead($found) ? $found : throw new ApiException('NOT_FOUND');
        };
        Route::bind('record', $record);
        Route::bind('file', function (string $id) use ($record): RecordFile {
            $file = Str::isUuid($id) ? RecordFile::query()->find($id) : null;

            return $file !== null && $record($file->record_id)->exists ? $file : throw new ApiException('NOT_FOUND');
        });
    }

    /** Counted per person and installation, so one busy phone does not stop the rest of the team. */
    private function limitRates(): void
    {
        $who = fn (Request $request): string => ($request->user()?->id ?? $request->ip()).'|'.($request->attributes->get('app_session')?->app_device_id ?? 'web');
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by('api|'.$who($request)));
        RateLimiter::for('process', fn (Request $request) => Limit::perMinute(10)->by('process|'.$who($request)));
        RateLimiter::for('reports', fn (Request $request) => Limit::perMinute(20)->by('reports|'.$who($request)));
        RateLimiter::for('exports', fn (Request $request) => Limit::perHour(4)->by('exports|'.$who($request)));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(30)->by('invitations|'.$who($request)));
        RateLimiter::for('sign-in', fn (Request $request) => Limit::perMinute(30)->by('sign-in|'.$request->ip()));
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by('public|'.$request->ip()));
        RateLimiter::for('portal', fn (Request $request) => Limit::perMinute(300)->by('portal|'.$request->ip()));
        RateLimiter::for('pin', fn (Request $request) => Limit::perMinute(10)->by('pin|'.$request->ip()));
        RateLimiter::for('papers', fn (Request $request) => Limit::perMinute(6)->by('papers|'.$who($request)));
        RateLimiter::for('receipt', fn (Request $request) => Limit::perHour(10)->by('receipt|'.$request->ip()));
        RateLimiter::for('site', fn () => Limit::perMinute(600)->by('site'));
    }
}
