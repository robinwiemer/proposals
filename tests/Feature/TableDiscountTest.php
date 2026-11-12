<?php

namespace Tests\Feature;

use App\Models\{Customer, Proposal, Template, User};
use App\Services\{DocumentContent, DocumentRenderer, Pricing, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function item(string $id, array $changes = []): array
    {
        return array_replace(['id' => $id, 'name' => $id, 'description' => '', 'unit_price' => '100',
            'quantity' => '1', 'tax_rate' => '19', 'billing' => 'once', 'kind' => 'fixed', 'selected' => false,
            'editable_quantity' => false, 'discount_type' => 'percent', 'discount_value' => '0'], $changes);
    }

    private function discount(array $changes = []): array
    {
        return $this->item('discount', array_replace(['name' => 'Projektrabatt', 'kind' => 'discount',
            'unit_price' => '0', 'tax_rate' => '0', 'discount_value' => '10'], $changes));
    }

    private function content(array $items): array
    {
        $content = DocumentContent::blank();
        $content['sections'][1]['blocks'][0]['items'] = $items;
        return $content;
    }

    public function test_table_discounts_reduce_net_and_recalculate_each_tax_rate(): void
    {
        $items = [$this->item('standard'), $this->item('reduced', ['unit_price' => '50', 'tax_rate' => '7'])];
        foreach ([['percent', '10', 13500, 2025], ['fixed', '30', 12000, 1800]] as [$type, $value, $net, $tax]) {
            $content = $this->content([...$items, $this->discount(['discount_type' => $type, 'discount_value' => $value])]);
            $totals = app(Pricing::class)->calculate($content, ['selected' => []]);
            $this->assertSame(['net' => $net, 'tax' => $tax, 'gross' => $net + $tax], $totals['periods']['once']);
            $this->assertSame($net - 15000, $totals['lines']['discount']['net']);
            $this->assertTrue($totals['lines']['discount']['included']);
            $this->assertSame($totals['periods']['once'], Pricing::tableTotals($content['sections'][1]['blocks'][0], $totals)['once']);
        }
    }

    public function test_discount_uses_selected_quantities_after_item_discounts_and_only_its_own_table(): void
    {
        $content = $this->content([
            $this->discount(), // Position in the table must not change its basis.
            $this->item('base', ['discount_value' => '10']),
            $this->item('optional', ['unit_price' => '40', 'kind' => 'optional', 'editable_quantity' => true]),
            $this->item('choice', ['unit_price' => '50', 'kind' => 'choice']),
        ]);
        $content['sections'][1]['blocks'][] = ['id' => 'other', 'type' => 'pricing', 'items' => [$this->item('other-item')]];
        $pricing = app(Pricing::class);
        $this->assertSame(-900, $pricing->calculate($content)['lines']['discount']['net']);
        $totals = $pricing->calculate($content, ['selected' => ['optional', 'choice'], 'quantities' => ['optional' => '2.5']]);
        $this->assertSame(-2400, $totals['lines']['discount']['net']);
        $this->assertSame(31600, $totals['periods']['once']['net']);
        $this->assertSame(10000, Pricing::tableTotals($content['sections'][1]['blocks'][1], $totals)['once']['net']);
    }

    public function test_fixed_discount_is_shared_across_billing_periods(): void
    {
        $content = $this->content([
            $this->item('once'), $this->item('month', ['unit_price' => '50', 'tax_rate' => '7', 'billing' => 'month']),
            $this->item('year', ['unit_price' => '25', 'tax_rate' => '0', 'billing' => 'year']),
            $this->discount(['discount_type' => 'fixed', 'discount_value' => '35']),
        ]);
        $totals = app(Pricing::class)->calculate($content);
        $this->assertSame(['net' => 8000, 'tax' => 1520, 'gross' => 9520], $totals['periods']['once']);
        $this->assertSame(['net' => 4000, 'tax' => 280, 'gross' => 4280], $totals['periods']['month']);
        $this->assertSame(['net' => 2000, 'tax' => 0, 'gross' => 2000], $totals['periods']['year']);
        $this->assertSame($totals['periods'], Pricing::tableTotals($content['sections'][1]['blocks'][0], $totals));
    }

    public function test_rounding_caps_and_multiple_discounts_match_editor_calculations(): void
    {
        $cases = [
            'cents' => [$this->item('a', ['unit_price' => '.01', 'tax_rate' => '100']), $this->item('b', ['unit_price' => '.01', 'tax_rate' => '100']), $this->item('c', ['unit_price' => '.01', 'tax_rate' => '100']), $this->discount(['discount_type' => 'fixed', 'discount_value' => '.01'])],
            'empty' => [$this->discount()],
            'unselected' => [$this->item('a', ['kind' => 'optional']), $this->discount()],
            'zero' => [$this->item('a', ['unit_price' => '0']), $this->discount()],
            'cap' => [$this->item('a'), $this->discount(['discount_type' => 'fixed', 'discount_value' => '200'])],
            'full' => [$this->item('a'), $this->discount(['discount_value' => '100'])],
            'multiple' => [$this->item('a'), $this->discount(), $this->discount(['id' => 'discount-2'])],
            'multiple-cap' => [$this->item('a'), $this->discount(['discount_value' => '90']), $this->discount(['id' => 'discount-2', 'discount_value' => '90'])],
            'monthly' => [$this->item('a', ['billing' => 'month']), $this->discount()],
            'fractional' => [$this->item('a', ['unit_price' => '19.99', 'quantity' => '.333', 'discount_value' => '12.5']), $this->item('b', ['tax_rate' => '7', 'billing' => 'year']), $this->discount(['discount_value' => '12.34'])],
        ];
        $fixtures = [];
        foreach ($cases as $name => $items) {
            $content = $this->content($items);
            $totals = app(Pricing::class)->calculate($content);
            $block = $content['sections'][1]['blocks'][0];
            $fixtures[$name] = ['block' => $block, 'totals' => $totals, 'tableTotals' => Pricing::tableTotals($block, $totals)];
            foreach ($totals['periods'] as $period) {
                $this->assertGreaterThanOrEqual(0, $period['net']);
                $this->assertGreaterThanOrEqual(0, $period['tax']);
            }
        }
        $this->assertSame(['net' => 2, 'tax' => 2, 'gross' => 4], $fixtures['cents']['totals']['periods']['once']);
        foreach (['empty', 'unselected', 'zero', 'cap', 'full', 'multiple-cap'] as $name) {
            $this->assertSame(['net' => 0, 'tax' => 0, 'gross' => 0], $fixtures[$name]['totals']['periods']['once']);
        }
        $this->assertSame(['net' => 8000, 'tax' => 1520, 'gross' => 9520], $fixtures['multiple']['totals']['periods']['once']);
        $this->assertSame(['month'], array_keys($fixtures['monthly']['tableTotals']));
        $directory = storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory, 0775, true);
        file_put_contents($directory.'/table-discounts.json', json_encode($fixtures, JSON_THROW_ON_ERROR));
    }

    public function test_template_saves_validates_and_previews_discount_rows(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['active' => true]));
        $template = Template::create(['name' => 'Rabatte', 'content' => $this->content([$this->item('base')])]);
        $content = $this->content([$this->item('base'), $this->discount(['editable_quantity' => true, 'selected' => true])]);
        $body = ['revision' => 1, 'name' => 'Rabatte', 'category' => 'Projekt', 'content' => $content];
        $this->putJson(route('templates.update', $template), $body)->assertOk();
        $saved = $template->fresh()->content['sections'][1]['blocks'][0]['items'][1];
        $this->assertSame('discount', $saved['kind']);
        $this->assertFalse($saved['editable_quantity']);
        $this->get(route('templates.edit', $template))->assertOk()->assertSee('+ Rabatt');
        $this->get(route('templates.preview', $template))->assertOk()->assertSee('10,00 % Rabatt auf die Nettosumme dieser Tabelle')
            ->assertSee('-10,00 €')->assertDontSee('aria-label="Projektrabatt"', false)->assertDontSee('Menge für Projektrabatt');
        $this->postJson(route('templates.preview-price', $template), ['selection' => ['selected' => []]])
            ->assertOk()->assertJsonPath('periods.once.gross', 10710);
        $this->postJson(route('templates.preview-price', $template), ['selection' => ['quantities' => ['discount' => '2']]])->assertUnprocessable();
        $body['revision'] = 2;
        foreach (['100.01', '-1', '1.234'] as $invalid) {
            $body['content']['sections'][1]['blocks'][0]['items'][1]['discount_value'] = $invalid;
            $this->putJson(route('templates.update', $template), $body)->assertUnprocessable();
        }
    }

    public function test_recipient_selection_acceptance_and_pdf_keep_the_discount(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $customer = Customer::create(['company' => 'Testkunde']);
        $content = $this->content([$this->item('base'), $this->item('optional', ['unit_price' => '40', 'kind' => 'optional']), $this->discount(['discount_type' => 'fixed', 'discount_value' => '20'])]);
        $proposal = Proposal::create(['customer_id' => $customer->id, 'user_id' => $admin->id, 'title' => 'Rabattangebot', 'number' => 'RABATT-TEST', 'currency' => 'EUR', 'content' => $content]);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $proposal->refresh();
        $recipient = $workflow->recipient($proposal, ['name' => 'Testkunde', 'email' => 'kunde@example.test', 'is_signer' => true]);
        $this->get($recipient->link())->assertOk()->assertSee('20,00 EUR Rabatt netto')->assertSee('-20,00 €');
        $this->postJson(route('public.accept', $recipient->token), ['version' => $version->id, 'selection' => ['selected' => ['optional']], 'name' => 'Testkunde', 'method' => 'typed', 'consent' => true])->assertOk();
        $data = app(DocumentRenderer::class)->data($proposal->fresh(), $recipient, true);
        $this->assertSame(['net' => 12000, 'tax' => 2280, 'gross' => 14280], $data['totals']['periods']['once']);
        $html = view('pdf.document', $data)->render();
        $this->assertStringContainsString('20,00 EUR Rabatt netto', $html);
        $this->assertStringContainsString('-20,00 €', $html);
        $this->assertStringContainsString('142,80 €', $html);
        $pdf = app(DocumentRenderer::class)->pdf($proposal->fresh())->getOriginalContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
    }
}
