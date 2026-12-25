<?php

use App\Support\Brand;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $data */
function brandCall(string $path, array $data = []): TestResponse
{
    return fromSite("site/$path", $data);
}

/** The Branding page of geckox.net: names, titles, colours, typefaces and pictures, seen by everybody at once. */
$png = function (): string {
    ob_start();
    imagepng(imagecreatetruecolor(8, 8));

    return base64_encode((string) ob_get_clean());
};
$by = ['admin' => 1, 'reason' => 'A new look', 'request' => '7b0c1c3e-5d53-4f0e-9a53-0c8a3a3b1f10'];

it('starts with its own look, without the word GeckoX', function (): void {
    foreach (['face', 'admin/branding', 'admin/branding/save', 'admin/branding/back'] as $path) {
        $this->postJson("/site/$path")->assertUnauthorized();
    }
    $page = brandCall('admin/branding')->assertOk()->assertJsonPath('title', null)->assertJsonPath('before', null)->assertJsonPath('font', 'own')->assertJsonCount(8, 'themes')->json();
    expect(json_encode([$page['name'], $page['name_en'], Brand::title('bn'), Brand::title('en')]))->not->toContain('Gecko')
        ->and(Brand::title('en'))->toBe(config('brand.title_en'))->and(Brand::css())->toBe('');
    foreach (config('brand.themes') as $theme) {
        expect(Brand::problem($theme['main'], $theme['accent']))->toBeNull($theme['name']);
    }
    expect(array_column(config('brand.themes'), 'main'))->toContain(config('brand.main'));
});

it('shows a new look everywhere at once, and the one before again', function () use ($png, $by): void {
    $names = ['name' => 'নতুন নাম', 'name_en' => 'New Name'] + $by;
    $theme = config('brand.themes')[1];
    $saved = brandCall('admin/branding/save', $names + ['title' => 'নতুন টাইটেল', 'title_en' => '', 'main' => strtolower($theme['main']), 'accent' => $theme['accent'], 'font' => 'baloo', 'font_en' => 'inter', 'pictures' => ['light' => $png(), 'app' => $png(), 'icon' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8"><rect width="8" height="8"/></svg>')]])
        ->assertOk()->assertJsonPath('main', $theme['main'])->assertJsonPath('before.name_en', config('brand.name_en'))->json();
    expect($saved['pictures']['mail'])->toBe($saved['pictures']['light'])->and($saved['pictures']['icon'])->toEndWith('.svg');
    $this->get(parse_url($saved['pictures']['app'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/png');
    $mark = $this->get(parse_url($saved['pictures']['mark'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->content();
    expect(strtolower($mark))->toContain(strtolower($saved['main']))->not->toContain(strtolower(config('brand.main')));
    brandCall('face')->assertJsonPath('title', 'নতুন টাইটেল')->assertJsonPath('title_en', 'New Name')->assertJsonPath('colours.main', $theme['main']);
    $this->get(route('manifest'))->assertJsonPath('name', 'নতুন টাইটেল')->assertJsonPath('icons.0.src', $saved['pictures']['app']);
    app()->setLocale('bn');
    $this->withSession(['problem' => 'expired'])->get(route('sign-in.problem'))->assertSee('<title>নতুন টাইটেল</title>', false)->assertSee($theme['main'], false)->assertSee('Brand Baloo Da', false)->assertSee($saved['pictures']['app'], false);

    // Another colour: the icon that was drawn in the old one goes, the rest stays.
    brandCall('admin/branding/save', $names + ['main' => config('brand.main'), 'accent' => config('brand.accent')])->assertOk()->assertJsonPath('pictures.app', null)->assertJsonPath('title', 'নতুন টাইটেল')->assertJsonPath('font', 'baloo');
    brandCall('admin/branding/back', $by)->assertOk()->assertJsonPath('main', $theme['main'])->assertJsonPath('pictures.app', $saved['pictures']['app']);
    brandCall('admin/branding/back', $by)->assertOk()->assertJsonPath('main', config('brand.main'));
});

it('refuses what cannot be read and what is no picture', function () use ($by): void {
    $names = ['name' => 'ক', 'name_en' => 'A'] + $by;
    expect(brandCall('admin/branding/save', $names + ['main' => '#FFEE88'])->assertStatus(422)->getContent())->toContain('main colour is too light');
    expect(brandCall('admin/branding/save', $names + ['accent' => '#222222'])->assertStatus(422)->getContent())->toContain('supporting colour');
    expect(brandCall('admin/branding/save', $names + ['pictures' => ['light' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')]])->assertStatus(422)->getContent())->toContain('plain SVG');
    brandCall('admin/branding/save', $names + ['font' => 'comic'])->assertStatus(422);
    brandCall('admin/branding/back', $by)->assertStatus(422);
    expect(Brand::now()['name'])->toBe(config('brand.name'));
});
