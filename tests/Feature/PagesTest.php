<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

function page(User $user, string $path): TestResponse
{
    return test()->actingAs($user->fresh())->get($path);
}

it('opens every page of the app', function (string $path, string $component): void {
    $owner = owner();
    drafted($owner, project($owner));
    page($owner, $path)->assertOk()->assertInertia(fn (Page $page) => $page->component($component)->where('company.role', 'owner')->where('company.access.state', 'active')->has('company.rights')->etc());
})->with([
    ['/today', 'today'], ['/logs/new', 'logs/new'], ['/history', 'history'], ['/history?month=2026-01&status=approved', 'history'], ['/materials', 'materials'], ['/summaries', 'summaries'], ['/projects', 'projects'], ['/team', 'team'],
    ['/branding', 'settings/branding'], ['/plan', 'settings/plan'], ['/devices', 'settings/devices'], ['/settings', 'settings/index'], ['/notifications', 'notifications'], ['/sample', 'sample'],
]);

it('opens a log and its report page, for the right people', function (): void {
    $owner = owner();
    $log = drafted($owner, $project = project($owner));
    page($owner, "/logs/{$log->id}")->assertOk()->assertInertia(fn (Page $page) => $page->component('logs/show')->where('log.status', 'review')->has('log.items.manpower', 2)->has('lists.weather')->etc());
    page($owner, "/logs/{$log->id}/report")->assertOk()->assertInertia(fn (Page $page) => $page->component('logs/report')->etc());
    page(member($owner, 'engineer'), "/logs/{$log->id}")->assertNotFound();
    page(member($owner, 'engineer', [$project]), "/logs/{$log->id}")->assertOk();
    page(owner(), "/logs/{$log->id}")->assertNotFound();
    auth()->logout();
    $this->get("/logs/{$log->id}")->assertRedirect();
});

it('keeps the letterhead page for the owner', function (): void {
    page(member(owner(), 'manager'), '/branding')->assertForbidden();
});

it('has no log of its own in the example', function (): void {
    $owner = owner();
    page($owner, '/sample')->assertOk()->assertInertia(fn (Page $page) => $page->where('log.author.name', 'উদাহরণ')->where('log.project.code', 'DEMO')->etc());
    $this->assertDatabaseEmpty('daily_logs');
});

it('gives the history as a file that Excel reads', function (): void {
    $owner = owner();
    approved($owner, project($owner, ['code' => 'GHB']));
    approved($other = owner(), project($other, ['code' => 'SECRET']));
    $csv = page($owner, '/history.csv')->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('GHB')->not->toContain('SECRET')->and(substr_count(trim($csv), "\n"))->toBe(1);
});

it('sends strict headers and one nonce on every page', function (): void {
    $answer = page(owner(), '/today')->assertHeader('X-Content-Type-Options', 'nosniff');
    $policy = (string) $answer->headers->get('Content-Security-Policy');
    expect($policy)->toContain("default-src 'self'")->toContain("frame-ancestors 'none'")->toContain("object-src 'none'")->not->toContain("script-src 'self' 'unsafe-inline'")->toMatch("/'nonce-[A-Za-z0-9]+'/");
    preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $nonce);
    preg_match_all('/<script\b(?![^>]*type="application\/json")[^>]*>/', $answer->getContent(), $scripts);
    foreach ($scripts[0] as $script) {
        expect($script)->toContain($nonce[1]);
    }
    expect($answer->headers->get('Permissions-Policy'))->toContain('microphone=(self)');
});

it('switches the language of a page and remembers it', function (): void {
    $owner = owner();
    page($owner, '/today')->assertInertia(fn (Page $page) => $page->where('locale', 'bn')->etc());
    $this->post('/language', ['locale' => 'en'])->assertRedirect();
    page($owner, '/today')->assertInertia(fn (Page $page) => $page->where('locale', 'en')->etc())->assertSee('<html lang="en"', false);
    $this->post('/language', ['locale' => 'fr'])->assertSessionHasErrors();
});

it('lets a person with two companies change between them, and no others', function (): void {
    $one = owner();
    $two = owner();
    companyOf($two)->users()->attach($one, ['role' => 'viewer']);
    page($one, '/today')->assertInertia(fn (Page $page) => $page->has('company.all', 2)->etc());
    $this->post("/companies/{$two->current_company_id}/open")->assertRedirect('/today');
    page($one, '/today')->assertInertia(fn (Page $page) => $page->where('company.id', $two->current_company_id)->where('company.role', 'viewer')->etc());
    $this->post('/companies/'.owner()->current_company_id.'/open')->assertNotFound();
});

it('limits how often one address may ask', function (): void {
    foreach (range(1, 200) as $_) {
        $answer = $this->get('/verify/'.str_repeat('x', 43));
        if ($answer->status() === 429) {
            break;
        }
    }
    $answer->assertStatus(429);
});

it('gives no session with files a browser asks for without cookies', function (): void {
    foreach (['up', 'manifest', 'worker'] as $name) {
        $answer = $this->get(route($name))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($answer->headers->getCookies())->toBe([]);
    }
});
