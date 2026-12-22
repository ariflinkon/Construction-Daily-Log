<?php

namespace Tests\Feature;

use App\Filament\Resources\Software\Pages\Releases;
use App\Models\AppRelease;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Copied into the Business Hub on GitHub: the real APK as a draft, published on a test Hub, and downloaded again. */
class ReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_is_a_draft_then_downloads_unchanged(): void
    {
        Http::fake();
        Storage::fake('local');
        // Files over 12 MB: the Business Hub allows them to administrators on the way in, which this test does not take.
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:524288']]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $apk = getenv('APK');
        $page = ['record' => Product::where('license_product_code', 'geckox-sitelog')->sole()->id];
        Livewire::test(Releases::class, $page)->callAction('add', [
            'platform' => 'android', 'version' => '1.0.0', 'build' => 1, 'min_build' => 0, 'notes_bn' => 'x', 'notes_en' => 'x', 'reason' => 'First build',
            'file' => UploadedFile::fake()->createWithContent('app.apk', file_get_contents($apk)),
        ])->assertHasNoActionErrors();
        $release = AppRelease::sole();
        $this->assertSame(['draft', hash_file('sha256', $apk), filesize($apk)], [$release->status, $release->sha256, $release->size]);
        $address = route('app.download', ['geckox-sitelog', 'android']);
        $this->get($address)->assertNotFound();
        Livewire::test(Releases::class, $page)->callTableAction('publish', $release, ['reason' => 'Test Hub'])->assertNotified('Published');
        $got = $this->get($address)->assertOk();
        $this->assertSame($release->sha256, hash('sha256', $got->streamedContent()));
        fwrite(STDERR, "draft 404, then downloaded {$release->size} bytes, SHA-256 {$release->sha256}, header {$got->headers->get('X-Checksum-Sha256')}\n");
    }
}
