<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, Template, User};
use App\Services\{DocumentContent, DocumentHash, DocumentRenderer, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebCoverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Template $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->artisan('proposals:install-studio-template')->assertSuccessful();
        $this->template = Template::firstOrFail();
    }

    private function proposal(array $content): Proposal
    {
        return Proposal::create([
            'title' => 'Studio-Angebot', 'number' => 'COVER-TEST', 'currency' => 'EUR',
            'customer_id' => Customer::create(['company' => 'Beispielkunde', 'address' => 'Studio 1'])->id,
            'user_id' => $this->user->id, 'content' => $content,
        ]);
    }

    public function test_cover_is_preloaded_and_content_images_wait_until_needed(): void
    {
        $cover = app(DocumentContent::class)->coverAssetId($this->template->content);
        $url = route('assets.show', ['asset' => $cover, 'variant' => 'cover'], false);
        $response = $this->actingAs($this->user)->get(route('templates.preview', $this->template))->assertOk()
            ->assertSee('<link rel="preload" as="image" href="'.$url.'" fetchpriority="high">', false)
            ->assertSee('url('.$url.')', false);
        preg_match_all('/<img\b[^>]*class="block-image"[^>]*>/', $response->getContent(), $images);
        $this->assertNotEmpty($images[0]);
        foreach ($images[0] as $image) {
            $this->assertStringContainsString('loading="lazy"', $image);
        }
        $content = $this->template->content;
        $content['cover']['asset_id'] = null;
        $this->template->update(['content' => $content]);
        $this->get(route('templates.preview', $this->template))->assertOk()->assertDontSee('rel="preload" as="image"', false);
    }

    public function test_one_cover_image_is_used_by_browser_and_pdf_and_frozen_with_publication(): void
    {
        $content = $this->template->content;
        $this->assertSame('console.jpeg', Asset::findOrFail($content['cover']['asset_id'])->name);
        $this->assertArrayNotHasKey('web_asset_id', $content['cover']);
        $proposal = $this->proposal($content);
        $renderer = app(DocumentRenderer::class);
        $pdfBefore = view('pdf.document', $renderer->data($proposal, pdf: true))->render();

        $source = resource_path('templates/studio/images/piano.jpeg');
        $asset = Asset::create(['user_id' => $this->user->id, 'name' => 'shared.jpeg', 'path' => 'assets/shared.jpeg', 'mime' => 'image/jpeg', 'size' => filesize($source)]);
        Storage::disk('local')->put($asset->path, file_get_contents($source));
        $content['cover']['asset_id'] = $asset->id;
        $this->actingAs($this->user)->putJson(route('proposals.update', $proposal), [
            'revision' => 1, 'content' => $content, 'title' => $proposal->title,
            'currency' => 'EUR', 'user_id' => $this->user->id,
        ])->assertOk();
        $proposal->refresh();
        $pdfData = $renderer->data($proposal, pdf: true);
        $pdf = view('pdf.document', $pdfData)->render();
        $this->assertNotSame($pdfBefore, $pdf);
        $this->assertSame($asset->id, $pdfData['coverAssetId']);
        $this->assertStringContainsString('<div class="studio-cover-photo"><img src="'.$pdfData['images'][$asset->id].'"', $pdf);
        $this->assertStringContainsString('<div class="studio-cover-slope">', $pdf);
        $this->get(route('proposals.preview', $proposal))->assertOk()
            ->assertSee(route('assets.show', $asset, false))->assertSee('Angebot öffnen');
        $this->assertSame($asset->id, $renderer->data($proposal)['coverAssetId']);

        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, $proposal->revision);
        $this->assertSame($asset->id, $version->snapshot['content']['cover']['asset_id']);
        $this->assertArrayNotHasKey('web_asset_id', $version->snapshot['content']['cover']);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        $this->app['auth']->forgetGuards();
        $this->get(route('assets.show', $asset))->assertRedirect(route('login'));
        $this->get(route('public.asset', [$recipient->token, $asset]))->assertOk();
        $this->get($recipient->link())->assertOk()->assertSee(route('public.asset', [$recipient->token, $asset], false));

        $content['cover']['asset_id'] = null;
        $proposal->update(['content' => $content]);
        foreach ([false, true] as $pdf) {
            $this->assertSame($asset->id, $renderer->data($proposal->fresh(), $recipient, pdf: $pdf)['coverAssetId']);
        }
        $unrelated = Asset::create(['user_id' => $this->user->id, 'name' => 'private.png', 'path' => 'assets/private.png', 'mime' => 'image/png', 'size' => 1]);
        $this->get(route('public.asset', [$recipient->token, $unrelated]))->assertNotFound();
    }

    public function test_legacy_studio_snapshots_resolve_the_same_photo_without_rewriting_them(): void
    {
        $documents = app(DocumentContent::class);
        $content = $this->template->content;
        $console = $content['cover']['asset_id'];
        $legacy = Asset::where('name', 'cover.jpeg')->firstOrFail()->id;
        $content['cover']['asset_id'] = $legacy;
        $this->assertSame($console, $documents->coverAssetId($content));
        $proposal = $this->proposal($content);
        $snapshot = app(ProposalWorkflow::class)->snapshot($proposal);
        $snapshot['content'] = $content;
        $version = $proposal->versions()->create([
            'number' => 1, 'snapshot' => $snapshot, 'hash' => DocumentHash::make($snapshot), 'created_at' => now(),
        ]);
        $proposal->update(['published_version_id' => $version->id]);
        $before = $version->fresh()->getAttributes();
        foreach ([false, true] as $pdf) {
            $this->assertSame($console, app(DocumentRenderer::class)->data($proposal->fresh(), published: true, pdf: $pdf)['coverAssetId']);
        }
        $this->assertSame($before, $version->fresh()->getAttributes());
        $this->assertSame($legacy, $proposal->fresh()->content['cover']['asset_id']);

        foreach ($content['sections'] as &$section) {
            $section['blocks'] = array_values(array_filter($section['blocks'], fn ($block) => ($block['asset_id'] ?? null) !== $console));
        }
        unset($section);
        $this->assertSame($legacy, $documents->coverAssetId($content), 'An unrelated studio asset must not be exposed');
    }

    public function test_separate_image_format_is_read_but_saved_as_one_shared_image(): void
    {
        $documents = app(DocumentContent::class);
        $content = $this->template->content;
        $custom = Asset::where('name', 'piano.jpeg')->firstOrFail()->id;
        $content['cover']['web_asset_id'] = $custom;
        $this->assertSame($custom, $documents->coverAssetId($content));
        $clean = $documents->clean($content);
        $this->assertSame($custom, $clean['cover']['asset_id']);
        $this->assertArrayNotHasKey('web_asset_id', $clean['cover']);
        $content['cover']['web_asset_id'] = null;
        $this->assertNull($documents->clean($content)['cover']['asset_id']);
    }

    public function test_editor_has_one_image_control_and_removal_applies_to_both_formats(): void
    {
        $before = $this->template->fresh()->getAttributes();
        $response = $this->actingAs($this->user)->get(route('templates.edit', $this->template))->assertOk()
            ->assertSee('Ein Bild für Browser und PDF')->assertDontSee('Browser-Hintergrund')->assertDontSee('PDF-Titelbild');
        $this->assertSame(1, substr_count($response->getContent(), 'aria-label="Titelbild auswählen"'));
        $this->assertSame($before, $this->template->fresh()->getAttributes());
        $content = $this->template->content;
        $content['cover']['asset_id'] = null;
        $this->putJson(route('templates.update', $this->template), [
            'revision' => 1, 'name' => $this->template->name, 'category' => $this->template->category, 'content' => $content,
        ])->assertOk();
        $saved = $this->template->fresh()->content['cover'];
        $this->assertNull($saved['asset_id']);
        $this->assertArrayNotHasKey('web_asset_id', $saved);
        $this->get(route('templates.preview', $this->template))->assertOk()->assertDontSee('web-cover--image');
        $proposal = $this->proposal($content);
        $data = app(DocumentRenderer::class)->data($proposal, pdf: true);
        $this->assertNull($data['coverAssetId']);
        $this->assertStringNotContainsString('<div class="studio-cover-photo">', view('pdf.document', $data)->render());
    }

    public function test_pdf_crops_wide_and_portrait_sources_without_distortion(): void
    {
        $content = $this->template->content;
        $proposal = $this->proposal($content);
        foreach ([[1200, 400], [400, 1200]] as [$width, $height]) {
            $upload = \Illuminate\Http\UploadedFile::fake()->image('cover.png', $width, $height);
            $path = $upload->store('assets', 'local');
            $asset = Asset::create(['user_id' => $this->user->id, 'name' => 'cover.png', 'path' => $path, 'mime' => 'image/png', 'size' => $upload->getSize()]);
            $content['cover']['asset_id'] = $asset->id;
            $proposal->update(['content' => $content]);
            $data = app(DocumentRenderer::class)->data($proposal->fresh(), pdf: true);
            preg_match('/width:([\d.]+)px;height:([\d.]+)px/', $data['pdfCoverStyle'], $dimensions);
            $this->assertEqualsWithDelta($width / $height, $dimensions[1] / $dimensions[2], .001);
            $this->assertGreaterThanOrEqual(794, (float) $dimensions[1]);
            $this->assertGreaterThanOrEqual(529, (float) $dimensions[2]);
        }
    }
}
