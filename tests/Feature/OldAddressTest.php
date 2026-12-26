<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

it('sends links, printed codes and icons from the old address on for good, with what they ask for', function (string $old, string $new) {
    $this->get($old)->assertStatus(301)->assertHeader('Location', $new);
})->with([
    ['/sitelog', '/'], ['/sitelog/verify/abc', '/verify/abc'], ['/sitelog/login?as=5&to=%2Ftoday', '/login?as=5&to=%2Ftoday'], ['/sitelog/build/assets/app.js', '/build/assets/app.js'],
]);

it('leaves addresses that only look like the old one alone', fn () => $this->get('/sitelogs')->assertNotFound());

it('does nothing while the app still stands at the old address', function () {
    config(['sitelog.base_path' => 'sitelog']);
    $this->get('/sitelog/up')->assertNotFound();
});

it('makes a page that was open load the new address as a whole', function () {
    $this->get('/sitelog/today?a=1', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', '/today?a=1');
});

it('answers installed apps in place, with links they know', function () {
    $user = owner();
    $project = project($user);
    $this->getJson('/sitelog/api/v1/app/config')->assertOk();
    $this->getJson('/sitelog/api/v1/me')->assertUnauthorized();
    $call = fn (string $method, string $path, array $data = []) => $this->actingAs($user->fresh())->json($method, $path, $data, ['Idempotency-Key' => (string) Str::uuid()]);
    $call('PATCH', "/sitelog/api/v1/projects/{$project->id}", ['name_bn' => 'সেতু', 'lock_version' => $project->lock_version])->assertOk();
    expect($project->fresh()->name_bn)->toBe('সেতু');
    $links = fn (string $at): array => array_values(array_filter(Arr::flatten(array_map(fn (array $card): array => [$card['href'] ?? null], $call('GET', "$at/api/v1/figures/overview")->assertOk()->json('data.cards')))));
    expect($links('/sitelog'))->not->toBeEmpty()->toBe(array_map(fn (string $href): string => "/sitelog$href", $links('')));
});

it('hears signed calls of geckox.net at the old address', function () {
    $body = '{}';
    $time = (string) time();
    $call = fn (string $signature) => $this->call('POST', '/sitelog/site/face', server: ['HTTP_X-GX-Timestamp' => $time, 'HTTP_X-GX-Signature' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $body);
    $call('wrong')->assertUnauthorized();
    $call(hash_hmac('sha256', implode("\n", ['site-to-tool', '/site/face', $time, hash('sha256', $body)]), 'test-secret'))->assertOk()->assertJson(['name_en' => 'Construction Management']);
});

it('gives phones that kept the app a worker that leads to the new address', function () {
    $this->get('/sitelog/worker.js')->assertOk()->assertHeader('Content-Type', 'text/javascript')->assertDontSee('__NEW__');
});
