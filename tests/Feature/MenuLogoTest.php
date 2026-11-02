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

    private function upload(string $name): Asset
    {
        $response = $this->postJson(route('assets.store'), ['file' => UploadedFile::fake()->image($name, 160, 55)])->assertOk();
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
        $cover = $this->upload('cover.png');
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
                ->assertSee('class="document-menu-logo" src="'.route('assets.show', $menu).'"', false)
                ->assertSee('class="web-cover-logo" src="'.route('assets.show', $cover).'"', false);
        }
        auth()->logout();
        $this->get($recipient->link())->assertOk()
            ->assertSee('class="document-menu-logo" src="'.route('public.asset', [$recipient->token, $menu]).'"', false)
            ->assertSee('class="web-cover-logo" src="'.route('public.asset', [$recipient->token, $cover]).'"', false);
        $image = $this->get(route('public.asset', [$recipient->token, $menu]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($menu->storage()->get($menu->path), $image->streamedContent());

        $pdf = app(DocumentRenderer::class)->data($proposal->fresh(), pdf: true);
        try {
            $this->assertNull($pdf['menuLogo']);
            $this->assertArrayNotHasKey($menu->id, $pdf['images']);
            $this->assertArrayHasKey($cover->id, $pdf['images']);
            $this->assertArrayHasKey($company->id, $pdf['images']);
        } finally { $pdf['pdfImages']->cleanup(); }
        $this->assertSame($before, $version->fresh()->getAttributes());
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
