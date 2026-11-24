<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, Template, User};
use App\Services\{DocumentContent, DocumentRenderer, ProposalWorkflow};
use Aws\{MockHandler, Result};
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Storage};
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

class AssetStorageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['cache.stores.asset_images' => ['driver' => 'array', 'serialize' => false]]);
        Storage::fake('local');
        Storage::fake('s3');
        $this->user = User::factory()->create(['active' => true, 'role' => 'admin']);
    }

    private function upload(string $disk): Asset
    {
        config(['filesystems.default' => $disk]);
        $response = $this->actingAs($this->user)->postJson(route('assets.store'), [
            'file' => UploadedFile::fake()->image('logo.png', 120, 80),
        ])->assertOk();
        return Asset::findOrFail($response->json('id'));
    }

    private function proposal(Asset $asset): Proposal
    {
        $content = DocumentContent::blank();
        $content['cover']['asset_id'] = $asset->id;
        $content['cover']['logo_asset_id'] = $asset->id;
        return Proposal::create([
            'title' => 'S3-Angebot', 'number' => 'S3-TEST', 'currency' => 'EUR', 'content' => $content,
            'customer_id' => Customer::create(['company' => 'Testkunde', 'address' => 'Musterstraße 1'])->id,
            'user_id' => $this->user->id,
        ]);
    }

    private function mockS3Reads(array $contents, string $bucket = 'proposals-test'): MockHandler
    {
        $handler = new MockHandler(array_map(fn ($bytes) => new Result([
            'Body' => Utils::streamFor($bytes), 'ContentLength' => strlen($bytes),
        ]), $contents));
        $config = array_replace(config('filesystems.disks.s3'), [
            'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'token' => null,
            'region' => 'us-east-1', 'bucket' => $bucket, 'endpoint' => 'https://s3.example.test',
            'handler' => $handler, 'retries' => 0,
        ]);
        config(['filesystems.disks.s3' => $config]);
        Storage::set('s3', Storage::build($config));
        return $handler;
    }

    public function test_remote_image_cache_avoids_metadata_requests_and_repeated_downloads(): void
    {
        $asset = $this->upload('s3');
        $bytes = $asset->storage()->get($asset->path);
        $handler = $this->mockS3Reads([$bytes]);

        for ($request = 0; $request < 2; $request++) {
            $response = $this->get(route('assets.show', $asset))->assertOk()
                ->assertHeader('Content-Type', 'image/png')
                ->assertHeader('Content-Length', (string) strlen($bytes))
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->assertSame($bytes, $response->streamedContent());
        }
        $this->assertCount(0, $handler);
        $this->assertSame('GetObject', $handler->getLastCommand()->getName());

        // A warm server cache must never make a private image accessible to a guest.
        auth()->logout();
        $this->get(route('assets.show', $asset))->assertRedirect(route('login'));
    }

    public function test_remote_image_cache_expires_and_is_scoped_to_the_bucket(): void
    {
        $asset = $this->upload('s3');
        $bytes = $asset->storage()->get($asset->path);
        $handler = $this->mockS3Reads([$bytes, $bytes]);
        $this->assertSame($bytes, $this->get(route('assets.show', $asset))->assertOk()->streamedContent());
        $this->assertCount(1, $handler);

        $this->travel(25)->hours();
        $this->assertSame($bytes, $this->get(route('assets.show', $asset))->assertOk()->streamedContent());
        $this->assertCount(0, $handler);

        $replacement = str_repeat('x', strlen($bytes));
        $changedBucket = $this->mockS3Reads([$replacement], 'proposals-other');
        $this->assertSame($replacement, $this->get(route('assets.show', $asset))->assertOk()->streamedContent());
        $this->assertCount(0, $changedBucket);
    }

    public function test_incomplete_remote_images_are_not_cached(): void
    {
        $asset = $this->upload('s3');
        $bytes = $asset->storage()->get($asset->path);
        $handler = $this->mockS3Reads([substr($bytes, 0, -1), substr($bytes, 0, -1), $bytes]);

        $this->get(route('assets.show', $asset))->assertStatus(500);
        $this->assertSame($bytes, $this->get(route('assets.show', $asset))->assertOk()->streamedContent());
        $this->assertCount(0, $handler);
    }

    public function test_a_transient_incomplete_download_recovers_without_a_broken_image(): void
    {
        $asset = $this->upload('s3');
        $bytes = $asset->storage()->get($asset->path);
        $handler = $this->mockS3Reads([substr($bytes, 0, -1), $bytes]);
        $url = route('assets.show', $asset);
        $this->assertSame($bytes, $this->get($url)->assertOk()->streamedContent());
        $this->assertSame($bytes, $this->get($url)->assertOk()->streamedContent());
        $this->assertCount(0, $handler);
    }

    public function test_cache_read_or_write_failures_do_not_hide_readable_remote_images(): void
    {
        $asset = $this->upload('s3');
        $bytes = $asset->storage()->get($asset->path);
        $handler = $this->mockS3Reads([$bytes]);
        $cache = \Mockery::mock(\Illuminate\Contracts\Cache\Repository::class);
        $cache->shouldReceive('get')->once()->andThrow(new \RuntimeException('Cache read failed'));
        $cache->shouldReceive('put')->once()->andThrow(new \RuntimeException('Cache write failed'));
        Cache::shouldReceive('store')->with('asset_images')->twice()->andReturn($cache);

        $response = $this->get(route('assets.show', $asset))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($bytes, $response->streamedContent());
        $this->assertCount(0, $handler);
    }

    public function test_uploads_use_the_configured_disk_while_existing_files_stay_readable(): void
    {
        $local = $this->upload('local');
        $remote = $this->upload('s3');
        $this->assertSame('local', $local->disk);
        $this->assertSame('s3', $remote->disk);
        Storage::disk('local')->assertExists($local->path);
        Storage::disk('s3')->assertExists($remote->path);
        Storage::disk('local')->assertMissing($remote->path);
        Storage::disk('s3')->assertMissing($local->path);

        // A subsequent configuration switch must not redirect reads to the wrong disk.
        config(['filesystems.default' => 'local']);
        foreach ([$local, $remote] as $asset) {
            $response = $this->get(route('assets.show', $asset))->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertSame($asset->storage()->get($asset->path), $response->streamedContent());
        }
        auth()->logout();
        $this->get(route('assets.show', $remote))->assertRedirect(route('login'));
    }

    public function test_private_remote_assets_are_authorized_against_the_published_snapshot_and_render_in_pdf(): void
    {
        $asset = $this->upload('s3');
        $proposal = $this->proposal($asset);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        $before = $version->fresh()->getAttributes();
        auth()->logout();
        $response = $this->get(route('public.asset', [$recipient->token, $asset]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($asset->storage()->get($asset->path), $response->streamedContent());
        $other = Asset::create(['disk' => 's3', 'path' => 'assets/other.png', 'name' => 'other.png', 'mime' => 'image/png', 'size' => 1, 'user_id' => $this->user->id]);
        $this->get(route('public.asset', [$recipient->token, $other]))->assertNotFound();

        $renderer = app(DocumentRenderer::class);
        $data = $renderer->data($proposal->fresh(), $recipient, pdf: true);
        $this->assertStringStartsWith('file://'.storage_path('app/private/pdf-tmp/'), $data['images'][$asset->id]);
        $temporaryPath = substr($data['images'][$asset->id], 7);
        $this->assertSame($asset->storage()->get($asset->path), file_get_contents($temporaryPath));
        $this->assertMatchesRegularExpression('/width:794\.000px;height:529\.333px/', $data['pdfCoverStyle']);
        $data['pdfImages']->cleanup();
        $this->assertFileDoesNotExist($temporaryPath);
        $this->get(route('public.pdf', $recipient->token))->assertForbidden();
        $this->postJson(route('public.accept', $recipient->token), [
            'version' => $version->id, 'selection' => [], 'name' => 'Alex', 'method' => 'typed', 'consent' => true,
        ])->assertOk();
        $pdf = $this->get(route('public.pdf', $recipient->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('/Subtype /Image', $pdf->getContent());
        $this->assertSame($before, $version->fresh()->getAttributes());
        $recipient->update(['revoked_at' => now()]);
        $this->get(route('public.asset', [$recipient->token, $asset]))->assertGone();
    }

    public function test_studio_import_uses_s3_and_pdf_can_embed_all_private_images(): void
    {
        config(['filesystems.default' => 's3']);
        $this->artisan('proposals:install-studio-template')->assertSuccessful();
        $this->assertDatabaseCount('assets', 11);
        foreach (Asset::all() as $asset) {
            $this->assertSame('s3', $asset->disk);
            Storage::disk('s3')->assertExists($asset->path);
            Storage::disk('local')->assertMissing($asset->path);
        }
        $proposal = $this->proposal(Asset::firstOrFail());
        $proposal->update(['content' => Template::firstOrFail()->content]);
        $temporaryBefore = glob(storage_path('app/private/pdf-tmp/image-*'));
        $pdf = app(DocumentRenderer::class)->pdf($proposal)->getOriginalContent();
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertSame($temporaryBefore, glob(storage_path('app/private/pdf-tmp/image-*')));
        $directory = storage_path('app/test-fixtures/s3');
        if (!is_dir($directory)) mkdir($directory, 0777, true);
        file_put_contents($directory.'/studio.pdf', $pdf);
    }

    public function test_failed_uploads_do_not_create_asset_records(): void
    {
        config(['filesystems.default' => 's3']);
        Storage::shouldReceive('disk')->with('s3')->andReturn($disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class));
        $disk->shouldReceive('putFileAs')->andThrow(UnableToWriteFile::atLocation('assets/test.png'));
        $this->actingAs($this->user)->postJson(route('assets.store'), ['file' => UploadedFile::fake()->image('test.png')])->assertStatus(500);
        $this->assertDatabaseCount('assets', 0);
    }

    public function test_failed_pdf_reads_clean_up_temporary_files(): void
    {
        $asset = $this->upload('s3');
        $proposal = $this->proposal($asset);
        $asset->storage()->delete($asset->path);
        $before = glob(storage_path('app/private/pdf-tmp/image-*'));
        try {
            app(DocumentRenderer::class)->pdf($proposal);
            $this->fail('Missing private images must not silently produce an incomplete PDF');
        } catch (\League\Flysystem\UnableToReadFile $exception) {
            $this->assertSame($before, glob(storage_path('app/private/pdf-tmp/image-*')));
        }
    }

    public function test_real_s3_adapter_is_installed_and_uses_private_object_requests(): void
    {
        foreach (['private', 'bucket-owner-full-control'] as $acl) {
            $handler = new MockHandler([new Result(['ETag' => 'test'])]);
            $disk = Storage::build(array_replace(config('filesystems.disks.s3'), [
                'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'token' => null,
                'region' => 'us-east-1', 'bucket' => 'proposals-test', 'endpoint' => 'https://s3.example.test',
                'handler' => $handler, 'options' => ['ACL' => $acl],
            ]));
            $this->assertTrue($disk->put('assets/test.png', 'image bytes', ['mimetype' => 'image/png']));
            $this->assertSame('PutObject', $handler->getLastCommand()->getName());
            $this->assertSame($acl, $handler->getLastRequest()->getHeaderLine('x-amz-acl'));
            $this->assertSame('image/png', $handler->getLastRequest()->getHeaderLine('Content-Type'));
        }
    }

    public function test_copy_command_is_explicit_verified_and_preserves_source_and_document_hashes(): void
    {
        $asset = $this->upload('local');
        $proposal = $this->proposal($asset);
        $version = app(ProposalWorkflow::class)->publish($proposal, 1);
        $before = $version->fresh()->getAttributes();
        $this->artisan('proposals:copy-assets')->assertSuccessful();
        $this->assertSame('local', $asset->fresh()->disk);
        Storage::disk('s3')->assertMissing($asset->path);
        $this->artisan('proposals:copy-assets', ['--apply' => true])->assertSuccessful();
        $this->assertSame('s3', $asset->fresh()->disk);
        Storage::disk('local')->assertExists($asset->path);
        $this->assertSame(Storage::disk('local')->get($asset->path), Storage::disk('s3')->get($asset->path));
        $this->assertSame($before, $version->fresh()->getAttributes());
        $this->artisan('proposals:copy-assets', ['--apply' => true])->assertSuccessful();
        $this->artisan('proposals:copy-assets', ['--from' => 's3', '--to' => 'local', '--apply' => true])->assertSuccessful();
        $this->assertSame('local', $asset->fresh()->disk);
        Storage::disk('s3')->assertExists($asset->path);
    }

    public function test_copy_command_refuses_to_overwrite_different_existing_objects(): void
    {
        $asset = $this->upload('local');
        Storage::disk('s3')->put($asset->path, 'different bytes');
        $this->artisan('proposals:copy-assets', ['--apply' => true])->assertFailed();
        $this->assertSame('local', $asset->fresh()->disk);
        $this->assertSame('different bytes', Storage::disk('s3')->get($asset->path));
    }
}
