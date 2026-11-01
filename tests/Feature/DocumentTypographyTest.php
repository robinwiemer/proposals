<?php

namespace Tests\Feature;

use App\Models\{Customer, Proposal, Template, User};
use App\Services\{DocumentContent, DocumentRenderer, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentTypographyTest extends TestCase
{
    use RefreshDatabase;

    public function test_font_size_is_inherited_from_template_and_frozen_on_publication(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['active' => true, 'role' => 'admin']);
        $this->actingAs($user);
        $content = DocumentContent::blank();
        $template = Template::create(['name' => 'Typografie', 'category' => 'Projekt', 'content' => $content]);
        $before = $template->fresh()->getAttributes();
        $this->get(route('templates.preview', $template))->assertOk()->assertSee('--document-font-scale:1', false);
        $this->get(route('templates.edit', $template))->assertOk()->assertSee('Schriftgröße');
        $this->assertSame($before, $template->fresh()->getAttributes(), 'Opening legacy templates must not rewrite them');

        $content['font_scale'] = '125';
        $this->putJson(route('templates.update', $template), [
            'revision' => 1, 'name' => $template->name, 'category' => $template->category, 'content' => $content,
        ])->assertOk();
        $this->assertSame(125, $template->fresh()->content['font_scale']);
        $this->get(route('templates.preview', $template))->assertOk()->assertSee('--document-font-scale:1.25', false);
        $customer = Customer::create(['company' => 'Testkunde', 'address' => 'Musterstraße 1']);
        $this->post(route('proposals.store'), [
            'title' => 'Testangebot', 'customer_id' => $customer->id, 'template_id' => $template->id, 'currency' => 'EUR',
        ])->assertRedirect();
        $proposal = Proposal::firstOrFail();
        $this->assertSame(125, $proposal->content['font_scale']);
        $this->get(route('proposals.preview', $proposal))->assertOk()->assertSee('--document-font-scale:1.25', false);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $before = $version->fresh()->getAttributes();
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true]);
        $draft = $proposal->content;
        $draft['font_scale'] = 80;
        $proposal->update(['content' => $draft]);
        $template->update(['content' => DocumentContent::blank()]);
        $this->get(route('proposals.preview', $proposal))->assertOk()->assertSee('--document-font-scale:0.8', false);
        $this->get($recipient->link())->assertOk()->assertSee('--document-font-scale:1.25', false);
        $pdf = view('pdf.document', app(DocumentRenderer::class)->data($proposal->fresh(), $recipient, pdf: true))->render();
        $this->assertStringContainsString('font-size:12.5px', $pdf);
        $this->assertStringContainsString('.cover h1{color:white;margin-top:130px;font-size:38px}', $pdf);
        $this->assertStringContainsString('.cover h3{font-size:16px}', $pdf);
        $this->assertSame($before, $version->fresh()->getAttributes());
    }

    public function test_font_size_is_optional_and_bounded(): void
    {
        $documents = app(DocumentContent::class);
        $content = DocumentContent::blank();
        $this->assertArrayNotHasKey('font_scale', $documents->clean($content));
        $this->assertSame(1.0, DocumentContent::fontScale($content));
        foreach ([80, 100, 125, 140] as $scale) {
            $this->assertSame($scale, $documents->clean([...$content, 'font_scale' => $scale])['font_scale']);
        }
        foreach ([null, 0, 79, 141, 100.5, 'large', '100; color:red', []] as $invalid) {
            try {
                $documents->clean([...$content, 'font_scale' => $invalid]);
                $this->fail('Invalid font size accepted');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('font_scale', $exception->errors());
            }
        }
    }

    public function test_studio_pdf_scales_section_text_and_prices_but_keeps_cover_sizes(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['active' => true, 'role' => 'admin']);
        $this->artisan('proposals:install-studio-template')->assertSuccessful();
        $content = Template::firstOrFail()->content;
        $content['font_scale'] = 140;
        $proposal = Proposal::create([
            'title' => 'Produktionsplan', 'number' => 'TYPO-TEST', 'currency' => 'EUR', 'content' => $content,
            'customer_id' => Customer::create(['company' => 'Neuer Künstler', 'address' => 'Musterstraße 1'])->id,
            'user_id' => $user->id,
        ]);
        $renderer = app(DocumentRenderer::class);
        $html = view('pdf.document', $renderer->data($proposal, pdf: true))->render();
        foreach (['font-size:15.4px', 'font-size:32.2px', 'font-size:12.6px'] as $size) {
            $this->assertStringContainsString($size, $html);
        }
        $this->assertStringContainsString('.design-studio .cover h1{margin:0;font-size:45px;', $html);
        $this->assertStringContainsString('.design-studio .cover .subtitle{font-family:StudioHeading;font-size:21px;', $html);
        $pdf = $renderer->pdf($proposal)->getOriginalContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $directory = storage_path('app/test-fixtures/typography');
        if (!is_dir($directory)) mkdir($directory, 0777, true);
        file_put_contents($directory.'/studio-140.pdf', $pdf);
        $content['font_scale'] = 100;
        $proposal->update(['content' => $content]);
        file_put_contents($directory.'/studio-100.pdf', $renderer->pdf($proposal->fresh())->getOriginalContent());
    }
}
