<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, Setting, Template, User};
use App\Services\{DocumentContent, DocumentRenderer, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuLogoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('s3');
        config(['filesystems.default' => 's3', 'cache.stores.asset_images' => ['driver' => 'array']]);
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function upload(string $name, int $width = 160): Asset
    {
        $response = $this->postJson(route('assets.store'), ['file' => UploadedFile::fake()->image($name, $width, 55)])->assertOk();
        return Asset::findOrFail($response->json('id'));
    }

    private function proposal(?Asset $coverLogo = null): Proposal
    {
        $content = DocumentContent::blank();
        $content['cover']['logo_asset_id'] = $coverLogo?->id;
        return Proposal::create([
            'user_id' => $this->admin->id, 'customer_id' => Customer::create(['company' => 'Beispielkunde'])->id,
            'title' => 'Eigenes Menülogo', 'number' => 'MENU-1', 'currency' => 'EUR', 'content' => $content,
        ]);
    }

    public function test_saving_settings_after_loading_a_logo_preview_returns_to_settings(): void
    {
        $logo = $this->upload('logo.png');
        foreach (['logo', 'menu_logo'] as $field) {
            $this->get(route('settings.edit'))->assertOk();
            // The private page sends no Referer, and the image request becomes
            // Laravel's previous session URL before the form is submitted.
            $this->get(route('assets.show', $logo), ['Sec-Fetch-Dest' => 'image'])->assertOk();
            $this->assertSame(route('assets.show', $logo), session()->previousUrl());
            $response = $this->put(route('settings.update'), array_replace(Setting::current(), [$field => $logo->id]))
                ->assertRedirect(route('settings.edit'))->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame($logo->id, Setting::current()[$field]);
            $this->get($response->headers->get('Location'))->assertOk()->assertSee('Einstellungen gespeichert.');
        }
    }

    public function test_invalid_settings_after_loading_a_logo_preview_keep_errors_and_input_on_settings(): void
    {
        $logo = $this->upload('menu.png');
        $before = Setting::current();
        $input = array_replace($before, ['menu_logo' => $logo->id, 'company' => '']);
        $this->get(route('settings.edit'))->assertOk();
        $this->get(route('assets.show', $logo), ['Sec-Fetch-Dest' => 'image'])->assertOk();
        $response = $this->put(route('settings.update'), $input)
            ->assertRedirect(route('settings.edit'))->assertSessionHasErrors('company')
            ->assertSessionHasInput('menu_logo', $logo->id);
        $this->assertSame($before, Setting::current());
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('name="menu_logo" value="'.$logo->id.'"', false);
        $this->putJson(route('settings.update'), $input)->assertUnprocessable()->assertJsonValidationErrors('company');
    }

    public function test_menu_logo_is_separate_from_cover_and_pdf_and_works_on_existing_customer_links(): void
    {
        $company = $this->upload('company.png');
        $image = imagecreatetruecolor(160, 55);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagefilledrectangle($image, 20, 10, 70, 45, imagecolorallocate($image, 215, 45, 80));
        imagefilledrectangle($image, 90, 10, 140, 45, imagecolorallocatealpha($image, 255, 255, 255, 64));
        ob_start();
        imagepng($image);
        $coverBytes = ob_get_clean();
        imagedestroy($image);
        $upload = $this->postJson(route('assets.store'), ['file' => UploadedFile::fake()->createWithContent('cover.png', $coverBytes)])->assertOk();
        $cover = Asset::findOrFail($upload->json('id'));
        $menu = $this->upload('menu.png');
        Setting::create(['id' => 1, 'data' => array_replace(Setting::defaults(), ['logo' => $company->id])]);
        $proposal = $this->proposal($cover);
        $template = Template::create(['name' => 'Menülogo', 'category' => 'Projekt', 'content' => $proposal->content]);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        $before = $version->fresh()->getAttributes();

        $this->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $menu->id]))->assertSessionHasNoErrors();
        $this->assertSame($menu->id, Setting::current()['menu_logo']);
        $this->assertSame($company->id, Setting::current()['logo']);
        $this->assertSame($cover->id, $proposal->fresh()->content['cover']['logo_asset_id']);
        $this->assertSame('s3', $menu->disk);
        Storage::disk('s3')->assertExists($menu->path);

        foreach ([route('proposals.preview', $proposal), route('templates.preview', $template)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('class="document-menu-logo" src="'.route('assets.menu-logo', [], false).'"', false)
                ->assertSee('class="web-cover-logo" src="'.route('assets.show', $cover, false).'"', false);
        }
        auth()->logout();
        $this->get($recipient->link())->assertOk()
            ->assertSee('class="document-menu-logo" src="'.route('public.menu-logo', $recipient->token, false).'"', false)
            ->assertSee('class="web-cover-logo" src="'.route('public.asset', [$recipient->token, $cover], false).'"', false);
        $image = $this->get(route('public.menu-logo', $recipient->token))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($menu->storage()->get($menu->path), $image->streamedContent());

        $pdf = app(DocumentRenderer::class)->data($proposal->fresh(), pdf: true);
        try {
            $this->assertNull($pdf['menuLogo']);
            $this->assertArrayNotHasKey($menu->id, $pdf['images']);
            $this->assertArrayHasKey($cover->id, $pdf['images']);
            $this->assertArrayNotHasKey($company->id, $pdf['images']);
            $logo = imagecreatefrompng($pdf['pdfCoverLogo']);
            $this->assertSame(0x7f000000, imagecolorat($logo, 0, 0));
            $this->assertSame(0x00000000, imagecolorat($logo, 35, 25));
            $this->assertSame(0x40000000, imagecolorat($logo, 110, 25));
            imagedestroy($logo);
            $this->assertSame($coverBytes, Storage::disk('s3')->get($cover->path));
            $this->assertStringContainsString('src="'.$pdf['pdfCoverLogo'].'"', view('pdf.document', $pdf)->render());
        } finally { $pdf['pdfImages']->cleanup(); }
        $this->assertSame($before, $version->fresh()->getAttributes());
    }

    public function test_menu_logo_from_an_open_document_still_loads_after_replacement(): void
    {
        $old = $this->upload('old.png');
        $new = $this->upload('new.png', 220);
        $this->assertNotSame($old->storage()->get($old->path), $new->storage()->get($new->path));
        $this->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $old->id]))->assertSessionHasNoErrors();
        $proposal = $this->proposal();
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $before = $version->fresh()->getAttributes();
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        auth()->logout();

        $page = $this->get($recipient->link())->assertOk()->getContent();
        preg_match('/class="document-menu-logo" src="([^"]+)"[^>]*>/', $page, $matches);
        $this->assertNotEmpty($matches);
        $logoUrl = html_entity_decode($matches[1]);
        $this->assertStringContainsString('loading="eager"', $matches[0]);
        $this->assertSame($old->storage()->get($old->path), $this->get($logoUrl)->assertOk()->streamedContent());

        $this->actingAs($this->admin)->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $new->id]))->assertSessionHasNoErrors();
        $old->storage()->delete($old->path);
        $old->delete();
        auth()->logout();
        $this->assertSame($new->storage()->get($new->path), $this->get($logoUrl)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->streamedContent());
        $this->assertSame($before, $version->fresh()->getAttributes());

        $this->get('/p/invalid/menulogo')->assertNotFound();
        $recipient->update(['revoked_at' => now()]);
        $this->get($logoUrl)->assertGone();
        $this->get(route('assets.menu-logo'))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get(route('assets.menu-logo'))->assertOk()->streamedContent();
        $this->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => null]))->assertSessionHasNoErrors();
        $this->get(route('assets.menu-logo'))->assertNotFound();
    }

    public function test_all_document_images_use_the_browser_origin_behind_an_https_proxy(): void
    {
        $cover = $this->upload('cover.png');
        $menu = $this->upload('menu.png');
        $this->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $menu->id]))->assertSessionHasNoErrors();
        $proposal = $this->proposal($cover);
        $template = Template::create(['name' => 'Proxy-Vorschau', 'content' => $proposal->content]);
        $workflow = app(ProposalWorkflow::class);
        $workflow->publish($proposal, 1);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);

        // Simulate URL generation using the internal HTTP origin of a proxy.
        \Illuminate\Support\Facades\URL::forceRootUrl('http://internal.example.test');
        \Illuminate\Support\Facades\URL::forceScheme('http');
        try {
            $urls = [route('proposals.preview', $proposal), route('templates.preview', $template), $recipient->link()];
            foreach ($urls as $url) {
                if ($url === $recipient->link()) auth()->logout();
                $page = $this->get($url)->assertOk()->getContent();
                preg_match_all('/<img\b[^>]*src="([^"]+)"/', $page, $matches);
                $this->assertCount(2, $matches[1]);
                foreach ($matches[1] as $imageUrl) {
                    $this->assertStringStartsWith('/', $imageUrl);
                    $this->assertStringNotContainsString('internal.example.test', $imageUrl);
                    $this->get(html_entity_decode($imageUrl))->assertOk()->streamedContent();
                }
            }
        } finally {
            \Illuminate\Support\Facades\URL::forceRootUrl(null);
            \Illuminate\Support\Facades\URL::forceScheme(null);
        }
    }

    public function test_only_the_current_menu_logo_is_accessible_through_a_valid_recipient_link(): void
    {
        $old = $this->upload('old.png');
        $new = $this->upload('new.png');
        $unrelated = $this->upload('private.png');
        $proposal = $this->proposal();
        $workflow = app(ProposalWorkflow::class);
        $workflow->publish($proposal, 1);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex', 'email' => 'alex@example.test', 'is_signer' => true]);
        $this->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $old->id]))->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.asset', [$recipient->token, $old]))->assertOk()->streamedContent();
        $this->get(route('public.asset', [$recipient->token, $unrelated]))->assertNotFound();

        $this->actingAs($this->admin)->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $new->id]))->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('public.asset', [$recipient->token, $old]))->assertNotFound();
        $this->get(route('public.asset', [$recipient->token, $new]))->assertOk()->streamedContent();

        $this->actingAs($this->admin)->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => null]))->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($recipient->link())->assertOk()->assertDontSee('class="document-menu-logo"', false);
        $this->get(route('public.asset', [$recipient->token, $new]))->assertNotFound();

        $this->actingAs($this->admin)->put(route('settings.update'), array_replace(Setting::current(), ['menu_logo' => $new->id]))->assertSessionHasNoErrors();
        auth()->logout();
        $recipient->update(['revoked_at' => now()]);
        $this->get(route('public.asset', [$recipient->token, $new]))->assertGone();
        $this->get(route('assets.show', $new))->assertRedirect(route('login'));
    }

    public function test_menu_logo_validation_permissions_and_older_forms_preserve_settings(): void
    {
        $logo = $this->upload('menu.png');
        $settings = array_replace(Setting::defaults(), ['menu_logo' => $logo->id]);
        Setting::create(['id' => 1, 'data' => $settings]);
        unset($settings['menu_logo']);
        $this->put(route('settings.update'), $settings)->assertSessionHasNoErrors();
        $this->assertSame($logo->id, Setting::current()['menu_logo']);

        foreach (['not-a-uuid', '00000000-0000-0000-0000-000000000000'] as $invalid) {
            $this->put(route('settings.update'), array_replace($settings, ['menu_logo' => $invalid]))->assertSessionHasErrors('menu_logo');
            $this->assertSame($logo->id, Setting::current()['menu_logo']);
        }
        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->put(route('settings.update'), array_replace($settings, ['menu_logo' => null]))->assertForbidden();
        $this->assertSame($logo->id, Setting::current()['menu_logo']);
    }
}
