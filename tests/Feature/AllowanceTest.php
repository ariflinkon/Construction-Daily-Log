<?php

use App\Models\AiRun;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Drivers\Fake;
use App\Modules\Ai\Engine;
use App\Modules\Ai\Material;
use App\Modules\System\Settings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->owner = owner(licence(['plan' => 'starter']));
    $this->project = project($this->owner, ['glossary_terms' => ['মেসার্স করিম']]);
    $this->process = fn ($log) => api($this->owner, 'post', "logs/{$log->id}/process");
    $this->access = fn () => api($this->owner, 'get', 'me')->assertOk()->json('data.access');
});

/** Production, with a key that is not paid for. */
function freeKey(): void
{
    config(['sitelog.ai.gemini_key' => 'free-key', 'sitelog.ai.gemini_paid' => false]);
    // Only tests are let through without its token.
    test()->withoutMiddleware(PreventRequestForgery::class);
    app()->detectEnvironment(fn () => 'production');
}

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('starts with voice and photos off for every package', function (): void {
    $before = $_ENV['SITELOG_AI_PLANS'];
    putenv('SITELOG_AI_PLANS');
    unset($_ENV['SITELOG_AI_PLANS'], $_SERVER['SITELOG_AI_PLANS']);
    $settings = (require config_path('sitelog.php'))['settings'];
    putenv("SITELOG_AI_PLANS=$before");
    $_ENV['SITELOG_AI_PLANS'] = $_SERVER['SITELOG_AI_PLANS'] = $before;
    expect($settings)->toMatchArray(['ai_plans' => [], 'ai_text' => true]);
});

it('gives voice and photos only to the packages the administrator chose', function (): void {
    admin('settings/save', ['settings' => ['ai_plans' => ['pro']]])->assertOk()->assertJsonPath('settings.ai_plans', ['pro'])->assertJsonPath('ai_state', 'on');
    expect(($this->access)()['ai'])->toBe('text');
    $this->owner->update(['access' => licence(['plan' => 'pro'])]);
    expect(($this->access)()['ai'])->toBe('full');
    // The free trial shows a package too, and is chosen by itself.
    $this->owner->update(['access' => licence(['plan' => 'pro', 'trial' => true])]);
    expect(($this->access)()['ai'])->toBe('text');
    admin('settings/save', ['settings' => ['ai_plans' => ['trial']]])->assertOk();
    expect(($this->access)()['ai'])->toBe('full');
    admin('settings/save', ['settings' => ['ai_plans' => ['gold']]])->assertStatus(422);
    admin('settings/save', ['settings' => ['ai_plans' => [], 'ai_text' => false]])->assertOk()->assertJsonPath('ai_state', 'off');
    expect(($this->access)()['ai'])->toBe('none');
});

it('reads only the typed note for the other packages', function (): void {
    app(Settings::class)->set('ai_plans', []);
    $log = newLog($this->owner, $this->project, ['capture_notes' => 'আজ ৫টি কলামের শাটারিং হয়েছে।']);
    upload($this->owner, $log, 'voice', mp3(26))->assertOk();
    upload($this->owner, $log, 'photo', jpeg())->assertOk();
    ($this->process)($log)->assertStatus(202);
    expect(array_column(Fake::$calls, 'step'))->toBe(['extract'])->and($log->fresh())->status->toBe('review')->problem->toBeNull();
    $usage = ($this->access)()['usage'];
    expect($usage['ai_logs']['used'])->toBe(1)->and($usage['voice_minutes']['used'])->toBe(0);
    // Without a note there is nothing for it to read, and nothing is counted.
    $log = newLog($this->owner, $this->project, ['shift' => 'night']);
    upload($this->owner, $log, 'photo', jpeg())->assertOk();
    ($this->process)($log)->assertStatus(422)->assertJsonPath('error.code', 'NOTHING_TO_PROCESS');
    expect(($this->access)()['usage']['ai_logs']['used'])->toBe(1);
});

it('refuses, and lets the log be written by hand, when the AI is off', function (): void {
    app(Settings::class)->set('ai_plans', []);
    app(Settings::class)->set('ai_text', false);
    $log = newLog($this->owner, $this->project, ['capture_notes' => 'রাতে কিউরিং চলেছে।']);
    ($this->process)($log)->assertStatus(503)->assertJsonPath('error.code', 'AI_OFF');
    api($this->owner, 'post', "logs/{$log->id}/write")->assertOk()->assertJsonPath('data.status', 'review')->assertJsonPath('data.summary_bn', 'রাতে কিউরিং চলেছে।');
    expect(AiRun::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('uses a free key for the typed note and for nothing else', function (): void {
    freeKey();
    $engine = app(Engine::class);
    expect($engine->obstacle())->toBe('key')->and($engine->textObstacle())->toBeNull()->and($engine->free())->toBeTrue();
    foreach (['speech' => 'transcribe', 'photos' => 'photos', 'translator' => 'translate'] as $driver => $step) {
        expect(fn () => $engine->$driver($engine->step($step)))->toThrow(RuntimeException::class);
    }
    expect(($this->access)())->toMatchArray(['ai' => 'text', 'ai_free' => true]);
    // The same while the package is chosen: a free key never hears a voice.
    expect(admin('settings')->assertOk()->json())->toMatchArray(['ai_state' => 'text', 'free' => true])->and(admin('settings')->json('providers.gemini.key'))->toBe('free');
    config(['sitelog.ai.gemini_paid' => true]);
    expect(app(Engine::class)->free())->toBeFalse()->and(app(Engine::class)->obstacle())->toBeNull();
});

it('sends Google nothing but the note over a free key', function (): void {
    $log = newLog($this->owner, $this->project, ['capture_notes' => 'আজ শাটারিং হয়েছে।']);
    upload($this->owner, $log, 'voice', mp3(26))->assertOk();
    within($this->owner, fn () => $log->voiceNotes()->first()->update(['transcript' => 'গোপন কথা']));
    $sent = null;
    Http::fake(['generativelanguage.googleapis.com/*' => function ($request) use (&$sent) {
        $sent = $request->body();

        return Http::response('', 400);
    }]);
    freeKey();
    api($this->owner, 'patch', 'me', ['ai_consent' => true])->assertOk();
    ($this->process)($log)->assertStatus(202);
    $words = json_decode((string) $sent, true)['contents'][0]['parts'];
    expect($words)->toHaveCount(1)->and($words[0]['text'])->toContain('শাটারিং')->not->toContain('গোপন')->not->toContain('করিম');
    expect(within($this->owner, fn () => Material::of($log, true)->voices))->toBe([]);
});

it('asks again before the note goes to a free service', function (): void {
    $log = newLog($this->owner, $this->project, ['capture_notes' => 'x']);
    freeKey();
    // The permission that was given is for the paid service.
    expect($this->owner->ai_consent_at)->not->toBeNull()->and(api($this->owner, 'get', 'me')->json('data.user.ai_consent'))->toBeFalse();
    ($this->process)($log)->assertForbidden()->assertJsonPath('error.code', 'CONSENT_REQUIRED');
    api($this->owner, 'patch', 'me', ['ai_consent' => true])->assertOk()->assertJsonPath('data.ai_consent', true);
    api($this->owner, 'patch', 'me', ['ai_consent' => false])->assertOk()->assertJsonPath('data.ai_consent', false);
    expect($this->owner->fresh())->ai_consent_at->toBeNull()->ai_consent_free_at->toBeNull();
});

it('keeps a permission that arrives late for the service the person read about', function (): void {
    freeKey();
    api($this->owner, 'patch', 'me', ['ai_consent' => false])->assertOk();
    // Agreed to on a phone without a network, while the AI was a paid service.
    api($this->owner, 'patch', 'me', ['ai_consent' => true, 'ai_consent_free' => false])->assertOk()->assertJsonPath('data.ai_consent', false);
    expect($this->owner->fresh())->ai_consent_at->not->toBeNull()->ai_consent_free_at->toBeNull();
    api($this->owner, 'patch', 'me', ['ai_consent' => true, 'ai_consent_free' => true])->assertOk()->assertJsonPath('data.ai_consent', true);
    expect($this->owner->fresh()->ai_consent_free_at)->not->toBeNull();
});

it('tells the administrator what works', function (): void {
    app(Settings::class)->set('ai_plans', []);
    app()->detectEnvironment(fn () => 'production');
    config(['sitelog.ai.gemini_key' => null]);
    expect(app(Allowance::class)->state())->toBe('key')->and(admin('overview')->assertOk()->json('missing'))->not->toContain('GEMINI_API_KEY');
    app(Settings::class)->set('ai_text', false);
    expect(app(Allowance::class)->state())->toBe('off');
    app(Settings::class)->set('ai_plans', ['pro']);
    expect(app(Allowance::class)->state())->toBe('key')->and(admin('overview')->json('missing'))->toContain('GEMINI_API_KEY');
});
