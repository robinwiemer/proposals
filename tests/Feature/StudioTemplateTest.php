<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, Template, User};
use App\Services\{DocumentContent, DocumentRenderer, Pricing, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudioTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_template_can_be_edited_copied_published_and_exported(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->artisan('proposals:install-studio-template')->assertSuccessful();
        $this->artisan('proposals:install-studio-template')->assertSuccessful();
        $this->assertDatabaseCount('templates', 1);
        $this->assertDatabaseCount('assets', 11);
        $template = Template::firstOrFail();
        $content = $template->content;
        $this->assertCount(8, $content['sections']);
        $this->assertSame('studio', $content['design']);
        $this->assertStringNotContainsString('Bugajski', json_encode($content));
        $this->assertStringNotContainsString('92.209.', json_encode($content));
        $this->assertSame(324300, app(Pricing::class)->calculate($content)['periods']['once']['net']);
        $this->assertSame(347001, app(Pricing::class)->calculate($content)['periods']['once']['gross']);
        foreach (Asset::all() as $asset) Storage::disk('local')->assertExists($asset->path);

        $content['sections'][0]['blocks'][1]['html'] = '<h2>Dein neuer Sound</h2>';
        $this->actingAs($user)->putJson(route('templates.update', $template), [
            'revision' => 1, 'name' => $template->name, 'category' => $template->category,
            'description' => $template->description, 'content' => $content,
        ])->assertOk();
        $this->assertSame('#ffcc3e', $template->fresh()->content['sections'][0]['blocks'][1]['color']);
        $this->assertSame('band', $template->fresh()->content['sections'][0]['blocks'][1]['layout']);
        $this->get(route('templates.edit', $template))->assertOk()->assertSee('Textfarbe');
        $this->get(route('templates.index'))->assertOk()->assertSee($template->name);
        $this->get(route('templates.preview', $template))->assertOk()
            ->assertSee('design-studio')->assertSee('studio-cover-art')->assertSee('studio-cover-logo')
            ->assertSee('Dein neuer Sound')->assertSee('Beispielkunde')
            ->assertSee(route('assets.show', $content['cover']['logo_asset_id']));
        $this->assertDatabaseCount('proposals', 0);

        $customer = Customer::create(['company' => 'Neuer Künstler', 'address' => 'Studiostraße 1']);
        $customer->contacts()->create(['name' => 'Alex Beispiel', 'email' => 'alex@example.test']);
        $this->post(route('proposals.store'), [
            'title' => 'Produktionsplan', 'customer_id' => $customer->id,
            'template_id' => $template->id, 'currency' => 'EUR',
        ])->assertRedirect();
        $proposal = Proposal::firstOrFail();
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $this->assertSame('studio', $version->snapshot['content']['design']);
        $this->assertStringContainsString('Neuer Künstler', $version->snapshot['content']['cover']['subtitle']);
        $logo = $content['cover']['logo_asset_id'];
        $this->assertContains($logo, app(DocumentContent::class)->assetIds($version->snapshot));
        $recipient = $workflow->recipient($proposal->fresh(), [
            'name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true,
        ]);
        $this->get(route('public.asset', [$recipient->token, $logo]))->assertOk();
        $this->get($recipient->link())->assertOk()->assertSee('design-studio')->assertSee('Dein neuer Sound');

        $template->update(['content' => DocumentContent::blank()]);
        $this->assertSame('studio', $proposal->fresh()->content['design']);
        $data = app(DocumentRenderer::class)->data($proposal->fresh(), null, true, true);
        $html = view('pdf.document', $data)->render();
        $this->assertStringContainsString('StudioHeading', $html);
        $this->assertStringContainsString('studio-cover-logo', $html);
        $directory = storage_path('app/test-fixtures/michael-paul');
        if (!is_dir($directory)) mkdir($directory, 0777, true);
        $pdf = app(DocumentRenderer::class)->pdf($proposal->fresh())->getOriginalContent();
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertStringContainsString('/BaseFont /RobotoCondensed-Regular', $pdf);
        file_put_contents($directory.'/preview.pdf', $pdf);
        file_put_contents($directory.'/public.html', view('public.document', $data)->render());
        file_put_contents($directory.'/editor.html', $this->get(route('proposals.edit', $proposal))->getContent());
        $this->get(route('public.pdf', $recipient->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_design_fields_cannot_inject_css_or_reference_missing_assets(): void
    {
        $documents = app(DocumentContent::class);
        foreach ([
            ['design' => 'arbitrary'],
            ['cover' => ['logo_asset_id' => '00000000-0000-0000-0000-000000000000']],
            ['sections' => [['blocks' => [['text_color' => 'red;background:url(https://example.test)']]]]],
            ['sections' => [['blocks' => [['layout' => 'untrusted']]]]],
        ] as $change) {
            try {
                $documents->clean(array_replace_recursive(DocumentContent::blank(), $change));
                $this->fail('Invalid design data was accepted.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
    }
}
