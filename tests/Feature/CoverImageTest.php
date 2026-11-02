<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, User};
use App\Services\{CoverImage, DocumentContent, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_cover_is_smaller_cached_and_keeps_the_original_and_snapshot(): void
    {
        $this->withoutVite();
        Storage::fake('s3');
        config(['filesystems.default' => 's3', 'cache.stores.asset_images' => ['driver' => 'array']]);
        $user = User::factory()->create(['active' => true]);
        $upload = $this->actingAs($user)->postJson(route('assets.store'), [
            'file' => UploadedFile::fake()->image('cover.jpg', 2560, 1600),
        ])->assertOk();
        $asset = Asset::findOrFail($upload->json('id'));
        $original = $asset->storage()->get($asset->path);
        $this->partialMock(CoverImage::class, fn ($mock) => $mock->shouldReceive('render')->once()->passthru());

        $url = route('assets.show', ['asset' => $asset, 'variant' => 'cover']);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
        $preview = $response->streamedContent();
        $this->assertLessThan(strlen($original), strlen($preview));
        $this->assertSame([1920, 1200], array_slice(getimagesizefromstring($preview), 0, 2));
        $response->assertHeader('Content-Length', (string) strlen($preview));
        $this->assertSame($preview, $this->get($url)->assertOk()->streamedContent());
        $this->assertSame($original, $this->get(route('assets.show', $asset))->assertOk()->streamedContent());

        $content = DocumentContent::blank();
        $content['cover']['asset_id'] = $asset->id;
        $proposal = Proposal::create([
            'title' => 'Schnelles Titelbild', 'number' => 'COVER-FAST', 'currency' => 'EUR', 'content' => $content,
            'user_id' => $user->id, 'customer_id' => Customer::create(['company' => 'Beispielkunde'])->id,
        ]);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $before = $version->fresh()->getAttributes();
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
        $public = route('public.asset', ['token' => $recipient->token, 'asset' => $asset, 'variant' => 'cover']);
        $this->assertSame($preview, $this->get($public)->assertOk()->streamedContent());
        $this->assertSame($original, $asset->storage()->get($asset->path));
        $this->assertSame($before, $version->fresh()->getAttributes());
        $recipient->update(['revoked_at' => now()]);
        $this->get($public)->assertGone();
    }

    public function test_png_covers_and_small_photos_are_not_upscaled(): void
    {
        $renderer = new CoverImage;
        $png = UploadedFile::fake()->image('small.png', 40, 30)->get();
        $this->assertSame($png, $renderer->render($png));
        $jpeg = UploadedFile::fake()->image('small.jpg', 120, 80)->get();
        $this->assertSame([120, 80], array_slice(getimagesizefromstring($renderer->render($jpeg)), 0, 2));
    }
}
