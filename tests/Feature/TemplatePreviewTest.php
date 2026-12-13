<?php

namespace Tests\Feature;

use App\Models\{Customer, Proposal, Setting, Template, User};
use App\Services\DocumentContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplatePreviewTest extends TestCase
{
    use RefreshDatabase;

    private Template $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $content = DocumentContent::blank();
        $item = ['id' => 'base', 'name' => 'Grundleistung', 'description' => '', 'unit_price' => '100.00', 'quantity' => '1', 'tax_rate' => '19.00', 'billing' => 'once', 'kind' => 'fixed', 'selected' => false, 'editable_quantity' => false, 'discount_type' => 'percent', 'discount_value' => '0'];
        $content['sections'][1]['blocks'][0]['items'] = [
            $item,
            array_replace($item, ['id' => 'optional', 'name' => 'Leistung optional', 'kind' => 'optional', 'unit_price' => '40.00', 'editable_quantity' => true]),
        ];
        $this->template = Template::create(['name' => 'Projektvorlage', 'category' => 'Projekt', 'content' => $content]);
    }

    public function test_preview_and_price_selection_require_an_active_login(): void
    {
        $this->get(route('templates.preview', $this->template))->assertRedirect(route('login'));
        $this->postJson(route('templates.preview-price', $this->template), ['selection' => []])->assertUnauthorized();
        $inactive = User::factory()->create(['active' => false]);
        $this->actingAs($inactive)->get(route('templates.preview', $this->template))->assertRedirect(route('login'));
        $this->actingAs($inactive)->postJson(route('templates.preview-price', $this->template), ['selection' => []])->assertRedirect(route('login'));
    }

    public function test_preview_renders_with_example_data_without_creating_an_offer(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'member', 'active' => true]));
        Setting::create(['data' => ['company' => 'Mein Studio', 'currency' => 'CHF']]);
        $before = $this->template->fresh()->getAttributes();

        $response = $this->get(route('templates.preview', $this->template))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Vorlagenvorschau · mit Beispieldaten')
            ->assertSee('Beispielkunde')->assertSee('Alex Beispiel')->assertSee('Mein Studio')
            ->assertSee('Zurück zur Vorlage')->assertSee(route('templates.edit', $this->template))
            ->assertDontSee('{{kunde}}')->assertDontSee('{{kontakt}}')
            ->assertDontSee('class="signature-form"', false)->assertDontSee('PDF herunterladen');
        $config = $this->config($response->getContent(), 'document-config');
        $this->assertSame('CHF', $config['currency']);
        $this->assertFalse($config['track']);
        $this->assertFalse($config['canSign']);
        $this->assertNull($config['acceptUrl']);
        $this->assertNull($config['eventUrl']);
        $this->assertTrue($config['interactive']);
        $this->assertSame(route('templates.preview-price', $this->template), $config['selectionUrl']);

        $this->get(route('templates.index'))->assertOk()->assertSee(route('templates.preview', $this->template));
        $editor = $this->get(route('templates.edit', $this->template))->assertOk()->assertSee('Vorschau');
        $this->assertSame(route('templates.preview', $this->template), $this->config($editor->getContent(), 'editor-config')['previewUrl']);
        $this->assertSame($before, $this->template->fresh()->getAttributes());
        $this->assertNoOfferRecords();

        $directory = storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory, 0777, true);
        file_put_contents($directory.'/template-preview.html', $response->getContent());
        file_put_contents($directory.'/template-editor.html', $editor->getContent());
    }

    public function test_optional_prices_can_be_tried_without_changing_the_template(): void
    {
        $this->actingAs(User::factory()->create(['active' => true]));
        $before = $this->template->fresh()->getAttributes();
        $url = route('templates.preview-price', $this->template);
        $this->postJson($url, ['selection' => ['selected' => ['optional'], 'quantities' => ['optional' => '2']]])
            ->assertOk()->assertJsonPath('periods.once.gross', 21420)->assertJsonPath('lines.optional.included', true);
        $this->postJson($url, ['selection' => ['selected' => []]])
            ->assertOk()->assertJsonPath('periods.once.gross', 11900)->assertJsonPath('lines.optional.included', false);
        $this->postJson($url, ['selection' => ['selected' => ['unknown']]])->assertUnprocessable();
        $this->postJson($url, ['selection' => ['quantities' => ['optional' => '-1']]])->assertUnprocessable();
        $this->assertSame($before, $this->template->fresh()->getAttributes());
        $this->assertNoOfferRecords();
    }

    public function test_preview_uses_the_latest_saved_content(): void
    {
        $this->actingAs(User::factory()->create(['active' => true]));
        $content = $this->template->content;
        $content['cover']['title'] = 'Neuer Entwurf für {{kunde}}';
        $this->putJson(route('templates.update', $this->template), [
            'revision' => 1, 'name' => 'Neue Vorlage', 'category' => 'Projekt', 'content' => $content,
        ])->assertOk();
        $this->get(route('templates.preview', $this->template))->assertOk()->assertSee('Neuer Entwurf für Beispielkunde');
        $this->assertSame('Neuer Entwurf für {{kunde}}', $this->template->fresh()->content['cover']['title']);
    }

    public function test_contract_type_can_be_selected_when_creating_a_template(): void
    {
        $this->actingAs(User::factory()->create(['active' => true]));
        $this->get(route('templates.index'))->assertOk()->assertSee('id="template-document-type"', false);
        $this->post(route('templates.store'), [
            'name' => 'Rahmenvertrag', 'category' => 'Allgemein', 'document_type' => Proposal::TYPE_CONTRACT,
        ])->assertSessionHasNoErrors();

        $contract = Template::where('name', 'Rahmenvertrag')->firstOrFail();
        $this->assertTrue($contract->isContract());
        $this->assertCount(2, $contract->content['sections']);
        $this->get(route('templates.preview', $contract))->assertOk()->assertSee('Vertrag öffnen')->assertDontSee('Einmalig');
    }

    public function test_contract_template_type_is_used_in_previews_duplicates_and_new_documents(): void
    {
        $this->actingAs(User::factory()->create(['active' => true]));
        $payload = ['revision' => 1, 'name' => $this->template->name, 'category' => $this->template->category, 'content' => $this->template->content];
        $editRoute = route('templates.update', $this->template);
        $this->putJson($editRoute, [...$payload, 'document_type' => 'unknown'])->assertUnprocessable();
        $this->putJson($editRoute, [...$payload, 'document_type' => Proposal::TYPE_CONTRACT])->assertOk()->assertJsonPath('revision', 2);
        $this->template->refresh();

        $editor = $this->get(route('templates.edit', $this->template))->assertOk();
        $this->assertSame(Proposal::TYPE_CONTRACT, $this->config($editor->getContent(), 'editor-config')['meta']['document_type']);
        $preview = $this->get(route('templates.preview', $this->template))->assertOk()
            ->assertSee('Vertrag öffnen')->assertDontSee('Grundleistung')->assertDontSee('Einmalig');
        $previewConfig = $this->config($preview->getContent(), 'document-config');
        $this->assertFalse($previewConfig['interactive']);
        $this->assertSame([], $previewConfig['totals']['periods']);
        $this->postJson(route('templates.preview-price', $this->template), ['selection' => []])->assertConflict();

        $this->post(route('templates.duplicate', $this->template))->assertRedirect();
        $copy = Template::whereKeyNot($this->template->id)->sole();
        $this->assertTrue($copy->isContract());
        $customer = Customer::create(['company' => 'Beispielstudio']);
        $document = ['customer_id' => $customer->id, 'template_id' => $this->template->id, 'currency' => 'EUR'];
        $this->post(route('proposals.store'), [...$document, 'title' => 'Rahmenvertrag', 'document_type' => ''])->assertSessionHasNoErrors();
        $contract = Proposal::where('title', 'Rahmenvertrag')->firstOrFail();
        $this->assertTrue($contract->isContract());
        $this->assertSame($this->template->content, $contract->content);
        $this->post(route('proposals.store'), [...$document, 'title' => 'Projektangebot', 'document_type' => Proposal::TYPE_PROPOSAL])->assertSessionHasNoErrors();
        $this->assertFalse(Proposal::where('title', 'Projektangebot')->firstOrFail()->isContract());

        $this->putJson($editRoute, [...$payload, 'revision' => 2, 'document_type' => Proposal::TYPE_PROPOSAL])->assertOk();
        $this->assertTrue($contract->fresh()->isContract());
        $this->get(route('templates.preview', $this->template))->assertOk()->assertSee('Grundleistung');
    }

    private function config(string $html, string $id): array
    {
        preg_match('/<script type="application\/json" id="'.$id.'">(.*?)<\/script>/s', $html, $matches);
        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertNoOfferRecords(): void
    {
        foreach (['customers', 'contacts', 'proposals', 'proposal_versions', 'recipients', 'proposal_events', 'signatures', 'deliveries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
