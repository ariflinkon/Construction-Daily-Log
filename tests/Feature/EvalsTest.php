<?php

use App\Modules\Ai\Evals;

it('has enough examples of each way of talking', function (): void {
    $kinds = array_count_values(array_map(fn (string $name): string => explode('-', $name)[0], array_keys(Evals::cases())));
    expect($kinds['bn'])->toBeGreaterThanOrEqual(20)->and($kinds['en'])->toBeGreaterThanOrEqual(10)->and($kinds['mix'])->toBeGreaterThanOrEqual(10);
});

it('turns a recorded answer into the log a careful person would write', function (string $name): void {
    expect(app(Evals::class)->check(Evals::cases()[$name])[0])->toBe([]);
    $this->assertDatabaseEmpty('daily_logs');
})->with(fn (): array => array_keys(require dirname(__DIR__, 2).'/resources/evals/cases.php'));

it('runs from the command line and says what it tests', function (): void {
    $this->artisan('sitelog:evals')->expectsOutputToContain('not the quality of a provider')->assertExitCode(0);
    $this->artisan('sitelog:evals', ['--only' => 'nothing-like-this'])->assertExitCode(1);
});
