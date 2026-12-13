<?php
namespace Tests\Feature;

use App\Models\{User, Customer, Proposal, Template, Setting, Asset, Invitation, Product, Signature};
use App\Services\{DocumentContent, DocumentHash, Pricing, ProposalWorkflow, DocumentRenderer};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Mail, Storage, Queue};
use Illuminate\Support\Str;
use Tests\TestCase;

class ProposalWorkflowTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private Proposal $proposal;
    private ProposalWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin=User::factory()->create(['role'=>'admin','active'=>true]);
        $customer=Customer::create(['company'=>'Test & Partner','address'=>'Teststraße 1']);
        $customer->contacts()->create(['name'=>'Anna Kunde','email'=>'anna@example.test']);
        $this->proposal=Proposal::create(['customer_id'=>$customer->id,'user_id'=>$this->admin->id,'title'=>'Ein gutes Projekt','number'=>'ANG-TEST','currency'=>'EUR','content'=>$this->content()]);
        $this->workflow=app(ProposalWorkflow::class);
    }
    private function item(string $id,array $changes=[]): array
    {
        return array_replace(['id'=>$id,'name'=>'Leistung '.$id,'description'=>'Beschreibung','unit_price'=>'100.00','quantity'=>'1','tax_rate'=>'19.00','billing'=>'once','kind'=>'fixed','selected'=>false,'editable_quantity'=>false,'discount_type'=>'percent','discount_value'=>'0'],$changes);
    }
    private function content(): array
    {
        $content=DocumentContent::blank();
        $content['sections'][1]['blocks'][0]['items']=[
            $this->item('base'),
            $this->item('optional',['kind'=>'optional','unit_price'=>'40.00','editable_quantity'=>true]),
            $this->item('monthly',['billing'=>'month','unit_price'=>'15.00']),
            $this->item('annual',['billing'=>'year','unit_price'=>'120.00']),
        ];
        return $content;
    }
    private function publish(bool $signer=true)
    {
        $version=$this->workflow->publish($this->proposal,1);
        $this->proposal->refresh();
        $recipient=$this->workflow->recipient($this->proposal,['name'=>'Anna Kunde','email'=>'anna@example.test','is_signer'=>$signer]);
        return [$version,$recipient];
    }
    private function acceptance(int $version,array $selection=[]): array
    {
        return ['version'=>$version,'selection'=>$selection,'name'=>'Anna Kunde','method'=>'typed','consent'=>true];
    }
    public function test_decimal_pricing_rounds_lines_and_keeps_billing_periods_separate(): void
    {
        $content=$this->content();
        $content['sections'][1]['blocks'][0]['items'][0]=$this->item('base',['unit_price'=>'0.10','quantity'=>'3']);
        $totals=app(Pricing::class)->calculate($content,['selected'=>['optional'],'quantities'=>['optional'=>'2.5']]);
        $this->assertSame(30,$totals['lines']['base']['net']);
        $this->assertSame(6,$totals['lines']['base']['tax']);
        $this->assertSame(11936,$totals['periods']['once']['gross']);
        $this->assertSame(1785,$totals['periods']['month']['gross']);
        $this->assertSame(14280,$totals['periods']['year']['gross']);
    }
    public function test_percent_and_fixed_discounts_are_applied_before_tax(): void
    {
        $content=$this->content();
        $content['sections'][1]['blocks'][0]['items']=[$this->item('percent',['discount_value'=>'10']),$this->item('fixed',['discount_type'=>'fixed','discount_value'=>'10'])];
        $totals=app(Pricing::class)->calculate($content);
        $this->assertSame(18000,$totals['periods']['once']['net']);
        $this->assertSame(3420,$totals['periods']['once']['tax']);
    }
    public function test_price_tables_have_independent_totals_with_selected_items_and_billing_periods(): void
    {
        $content = $this->content();
        $extra = ['id' => 'second-table', 'type' => 'pricing', 'title' => 'Zusatzleistungen', 'items' => [
            $this->item('small', ['unit_price' => '0.10', 'quantity' => '3', 'tax_rate' => '7']),
            $this->item('fraction', ['unit_price' => '10.05', 'quantity' => '0.5', 'kind' => 'optional']),
            $this->item('percent', ['unit_price' => '19.99', 'discount_value' => '12.5', 'billing' => 'month']),
            $this->item('fixed', ['unit_price' => '0.05', 'quantity' => '0.5', 'discount_type' => 'fixed', 'discount_value' => '0.01', 'billing' => 'year']),
        ]];
        $empty = ['id' => 'empty-table', 'type' => 'pricing', 'items' => []];
        $content['sections'][1]['blocks'][] = $extra;
        $content['sections'][1]['blocks'][] = $empty;
        $pricing = app(Pricing::class);
        $totals = $pricing->calculate($content);
        $this->assertSame(['net' => 10000, 'tax' => 1900, 'gross' => 11900], Pricing::tableTotals($content['sections'][1]['blocks'][0], $totals)['once']);
        $this->assertSame(['net' => 30, 'tax' => 2, 'gross' => 32], Pricing::tableTotals($extra, $totals)['once']);
        $this->assertSame(['once', 'month', 'year'], array_keys(Pricing::tableTotals($extra, $totals)));
        $this->assertSame(['once' => ['net' => 0, 'tax' => 0, 'gross' => 0]], Pricing::tableTotals($empty, $totals));
        $selected = $pricing->calculate($content, ['selected' => ['fraction']]);
        $this->assertSame(['net' => 533, 'tax' => 98, 'gross' => 631], Pricing::tableTotals($extra, $selected)['once']);

        $this->proposal->update(['content' => $content]);
        [$version, $recipient] = $this->publish();
        $this->get($recipient->link())->assertOk()->assertSee('data-pricing-totals="second-table"', false)
            ->assertSee('Nettosumme')->assertSee('Steuer')->assertSee('Bruttosumme');
        $this->postJson(route('public.accept', $recipient->token), $this->acceptance($version->id, ['selected' => ['fraction']]))->assertOk();
        $data = app(DocumentRenderer::class)->data($this->proposal->fresh(), $recipient, true);
        $this->assertSame(631, Pricing::tableTotals($extra, $data['totals'])['once']['gross']);
        $html = view('pdf.document', $data)->render();
        $this->assertSame(2, substr_count($html, 'aria-label="Summen dieser Preistabelle"'));
        $this->assertStringContainsString('Einmalig · brutto', $html);
        $this->assertStringContainsString('6,31 €', $html);

        $directory = storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory, 0775, true);
        file_put_contents($directory.'/table-totals.pdf', app(DocumentRenderer::class)->pdf($this->proposal->fresh())->getOriginalContent());
        file_put_contents($directory.'/table-totals.json', json_encode([
            'blocks' => $content['sections'][1]['blocks'], 'totals' => $totals,
            'tableTotals' => array_map(fn ($block) => Pricing::tableTotals($block, $totals), $content['sections'][1]['blocks']),
        ], JSON_THROW_ON_ERROR));
    }
    public function test_required_packages_are_checked_at_acceptance(): void
    {
        $content=$this->content();
        $content['sections'][1]['blocks'][0]['required_choice']=true;
        $content['sections'][1]['blocks'][0]['items']=[$this->item('gold',['kind'=>'choice']),$this->item('silver',['kind'=>'choice'])];
        $this->proposal->update(['content'=>$content]);
        [$version,$recipient]=$this->publish();
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id))->assertUnprocessable();
        $this->postJson(route('public.select',$recipient->token),['version'=>$version->id,'selection'=>['selected'=>['gold','silver']]])->assertUnprocessable();
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id,['selected'=>['gold']]))->assertOk();
    }
    public function test_end_to_end_public_acceptance_freezes_prices_and_is_idempotent(): void
    {
        [$version,$recipient]=$this->publish();
        $this->get($recipient->link())->assertOk()->assertSee('Test &amp; Partner',false);
        $selection=['selected'=>['optional'],'quantities'=>['optional'=>'2']];
        $this->postJson(route('public.select',$recipient->token),['version'=>$version->id,'selection'=>$selection])->assertOk()->assertJsonPath('periods.once.gross',21420);
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id,$selection))->assertOk();
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id,$selection))->assertOk();
        $this->assertDatabaseCount('signatures',1);
        $this->assertSame('accepted',$this->proposal->fresh()->status);
        $signature=$this->proposal->fresh()->signature;
        $this->assertSame(21420,$signature->totals['once']['gross']);
        $this->proposal->customer->update(['company'=>'Changed customer']);
        Setting::create(['data'=>['company'=>'Changed brand','continuous_scroll'=>true,'menu_font'=>'Georgia','menu_background'=>'#112233']]);
        $data=app(DocumentRenderer::class)->data($this->proposal->fresh(),$recipient);
        $this->assertTrue($data['continuousScroll']);
        $this->assertSame('Georgia,serif',$data['menuStyles']['--menu-font']);
        $this->assertSame('#112233',$data['menuStyles']['--menu-background']);
        $this->assertSame($version->snapshot,$data['snapshot']);
        $snapshot=$data['snapshot'];
        $this->assertSame('Test & Partner',$snapshot['customer']['company']);
        $this->assertNotSame('Changed brand',$snapshot['brand']['company']);
        $this->assertSame($version->hash,$signature->document_hash);
        $this->get(route('public.pdf',$recipient->token))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->actingAs($this->admin)->putJson(route('proposals.update',$this->proposal),['revision'=>1,'content'=>$this->content(),'title'=>'Changed','currency'=>'EUR','user_id'=>$this->admin->id])->assertConflict();
    }
    public function test_stale_editor_cannot_overwrite_a_newer_draft(): void
    {
        $payload=['revision'=>1,'content'=>$this->content(),'title'=>'New title','currency'=>'EUR','user_id'=>$this->admin->id];
        $this->actingAs($this->admin)->putJson(route('proposals.update',$this->proposal),$payload)->assertOk()->assertJsonPath('revision',2);
        $payload['title']='Stale title';
        $this->putJson(route('proposals.update',$this->proposal),$payload)->assertConflict();
        $this->assertSame('New title',$this->proposal->fresh()->title);
    }
    public function test_draft_changes_are_not_visible_until_published_and_old_version_cannot_be_signed(): void
    {
        [$old,$recipient]=$this->publish();
        $content=$this->content();$content['cover']['title']='Changed headline';
        $this->workflow->save($this->proposal,1,$content);
        $this->get($recipient->link())->assertDontSee('Changed headline');
        $new=$this->workflow->publish($this->proposal->fresh(),2);
        $this->get($recipient->link())->assertSee('Changed headline');
        $this->assertNotSame($new->id,$old->id);
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($old->id))->assertConflict();
        $this->assertDatabaseCount('signatures',0);
    }

    public function test_signed_legacy_pdf_hides_zero_totals_without_changing_the_signed_record(): void
    {
        $this->proposal->update(['title' => 'Rahmenvertrag', 'content' => DocumentContent::blank()]);
        $snapshot = $this->workflow->snapshot($this->proposal);
        unset($snapshot['document_type']);
        $version = $this->proposal->versions()->create([
            'number' => 1, 'snapshot' => $snapshot, 'hash' => DocumentHash::make($snapshot), 'created_at' => now(),
        ]);
        $this->proposal->update(['published_version_id' => $version->id, 'published_revision' => 1, 'status' => 'open']);
        $recipient = $this->workflow->recipient($this->proposal, ['name' => 'Anna Kunde', 'email' => 'anna@example.test', 'is_signer' => true]);
        $this->postJson(route('public.accept', $recipient->token), $this->acceptance($version->id))->assertOk();
        $this->proposal->refresh();
        $version->refresh();
        $signature = $this->proposal->signature;
        $this->assertSame(0, $signature->totals['once']['gross']);

        $html = view('pdf.document', app(DocumentRenderer::class)->data($this->proposal, $recipient))->render();
        $this->assertStringNotContainsString('0,00 €', $html);
        $this->assertStringNotContainsString('class="totals', $html);
        $this->assertStringContainsString($signature->document_hash, $html);
        $this->assertStringContainsString($signature->evidence_hash, $html);
        $this->get(route('public.pdf', $recipient->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame($version->getRawOriginal(), $version->fresh()->getRawOriginal());
        $this->assertSame($signature->getRawOriginal(), $signature->fresh()->getRawOriginal());
        $this->assertDatabaseCount('signatures', 1);
    }

    public function test_contract_hides_pricing_in_preview_and_signed_document(): void
    {
        [$old, $recipient] = $this->publish();
        $content = $this->content();
        $content['sections'][2]['blocks'][0]['title'] = 'Lass uns deine Musik zum Leben erwecken.';
        $this->actingAs($this->admin)->putJson(route('proposals.update', $this->proposal), [
            'revision' => 1, 'content' => $content, 'document_type' => 'contract',
            'title' => 'Musikproduktion', 'currency' => 'EUR', 'user_id' => $this->admin->id,
        ])->assertOk()->assertJsonPath('revision', 2);

        $this->get(route('proposals.preview', $this->proposal))->assertOk()
            ->assertSee('Lass uns deine Musik zum Leben erwecken.')
            ->assertSee('Vertrag öffnen')->assertDontSee('Ihre gewählten Leistungen insgesamt')->assertDontSee('Einmalig');
        $this->get($recipient->link())->assertOk()->assertSee('Ihre gewählten Leistungen insgesamt');
        $this->assertSame($old->hash, $old->fresh()->hash);

        $contract = $this->workflow->publish($this->proposal->fresh(), 2);
        $this->assertSame('contract', $contract->snapshot['document_type']);
        $this->assertCount(2, $contract->snapshot['content']['sections']);
        $this->assertCount(3, $this->proposal->fresh()->content['sections']);
        $this->get(route('proposals.show', $this->proposal))->assertOk()->assertDontSee('Angebotswert');

        auth()->logout();
        $this->get($recipient->link())->assertOk()->assertSee(ProposalWorkflow::CONTRACT_CONSENT)->assertDontSee('Einmalig');
        $this->postJson(route('public.select', $recipient->token), ['version' => $contract->id, 'selection' => []])->assertConflict();
        $this->postJson(route('public.accept', $recipient->token), $this->acceptance($contract->id))->assertOk();
        $signature = $this->proposal->fresh()->signature;
        $this->assertSame(ProposalWorkflow::CONTRACT_CONSENT, $signature->consent);
        $this->assertSame([], $signature->totals);
        $html = view('pdf.document', app(DocumentRenderer::class)->data($this->proposal->fresh(), $recipient))->render();
        $this->assertStringContainsString('Elektronisch unterzeichnet', $html);
        $this->assertStringNotContainsString('Einmalig', $html);
    }
    public function test_contract_value_stays_internal_and_contributes_to_dashboard_totals(): void
    {
        $contract = Proposal::create([
            'customer_id' => $this->proposal->customer_id, 'user_id' => $this->admin->id,
            'title' => 'Vertrag zur Musikproduktion', 'number' => 'VER-TEST', 'currency' => 'USD',
            'document_type' => Proposal::TYPE_CONTRACT, 'content' => DocumentContent::blank(contract: true),
        ]);
        $valueRoute = route('proposals.contract-value', $contract);
        $this->patch($valueRoute, ['contract_value' => '9.876,54'])->assertRedirect(route('login'));
        $this->actingAs($this->admin)->patch(route('proposals.contract-value', $this->proposal), ['contract_value' => '25'])->assertConflict();
        $this->patchJson($valueRoute, ['contract_value' => '27,123'])->assertUnprocessable();
        $this->patch($valueRoute, ['contract_value' => '9.876,54'])->assertRedirect(route('proposals.show', $contract));

        $contract->refresh();
        $this->assertSame(987654, $contract->contract_value_eur_cents);
        $this->assertSame(1, $contract->revision);
        $this->assertArrayNotHasKey('contract_value_eur_cents', $contract->toArray());
        $this->get(route('proposals.show', $contract))->assertOk()->assertSee('Einmaliger Wert in EUR')->assertSee('9.876,54');
        $this->get(route('proposals.index'))->assertOk()->assertDontSee('9.876,54');
        $this->get(route('proposals.edit', $contract))->assertOk()->assertDontSee('9.876,54');
        $this->get(route('proposals.preview', $contract))->assertOk()->assertDontSee('9.876,54');

        $this->workflow->publish($this->proposal, 1);
        $this->get(route('dashboard'))->assertViewHas('stats', fn ($stats) => $stats['pipeline'] === 11900 && $stats['won'] === 0);
        $version = $this->workflow->publish($contract, 1);
        $this->assertArrayNotHasKey('contract_value_eur_cents', $version->snapshot);
        $recipient = $this->workflow->recipient($contract, ['name' => 'Anna Kunde', 'email' => 'anna@example.test', 'is_signer' => true]);
        $this->get(route('dashboard'))->assertViewHas('stats', fn ($stats) => $stats['pipeline'] === 999554 && $stats['won'] === 0);

        auth()->logout();
        $this->get($recipient->link())->assertOk()->assertDontSee('9.876,54');
        $this->postJson(route('public.accept', $recipient->token), $this->acceptance($version->id))->assertOk();
        $contract->refresh();
        $this->assertSame([], $contract->signature->totals);
        $html = view('pdf.document', app(DocumentRenderer::class)->data($contract, $recipient))->render();
        $this->assertStringNotContainsString('9.876,54', $html);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertViewHas('stats', fn ($stats) => $stats['pipeline'] === 11900 && $stats['won'] === 987654);
        $this->patch($valueRoute, ['contract_value' => ''])->assertRedirect(route('proposals.show', $contract));
        $this->assertNull($contract->fresh()->contract_value_eur_cents);
        $this->assertSame($version->hash, $version->fresh()->hash);
        $this->get(route('dashboard'))->assertViewHas('stats', fn ($stats) => $stats['won'] === 0);
    }

    public function test_reader_can_view_but_cannot_select_or_sign(): void
    {
        [$version,$reader]=$this->publish(false);
        $this->get($reader->link())->assertOk()->assertSee('Lesezugriff');
        $this->postJson(route('public.select',$reader->token),['version'=>$version->id,'selection'=>[]])->assertForbidden();
        $this->postJson(route('public.accept',$reader->token),$this->acceptance($version->id))->assertForbidden();
    }
    public function test_revoked_expired_and_archived_links_stop_access(): void
    {
        [$version,$recipient]=$this->publish();
        $recipient->update(['revoked_at'=>now()]);
        $this->get($recipient->link())->assertStatus(410);
        $recipient->update(['revoked_at'=>null]);
        $this->proposal->update(['published_expires_at'=>now()->subMinute()]);
        $this->get($recipient->link())->assertStatus(410);
        $this->proposal->update(['published_expires_at'=>null,'archived_at'=>now()]);
        $this->get($recipient->link())->assertStatus(410);
        $this->get('/p/'.str_repeat('a',64))->assertNotFound();
    }
    public function test_invalid_selection_and_fixed_quantity_manipulation_are_rejected(): void
    {
        [$version,$recipient]=$this->publish();
        $url=route('public.select',$recipient->token);
        $this->postJson($url,['version'=>$version->id,'selection'=>['selected'=>['invented']]])->assertUnprocessable();
        $this->postJson($url,['version'=>$version->id,'selection'=>['quantities'=>['base'=>'0.001']]])->assertUnprocessable();
        $this->postJson($url,['version'=>$version->id,'selection'=>['quantities'=>['optional'=>'-1']]])->assertUnprocessable();
    }
    public function test_signing_requires_consent_and_valid_signature_image(): void
    {
        [$version,$recipient]=$this->publish();
        $data=$this->acceptance($version->id);$data['consent']=false;
        $this->postJson(route('public.accept',$recipient->token),$data)->assertUnprocessable();
        $data['consent']=true;$data['method']='drawn';$data['drawing']='data:image/png;base64,'.base64_encode('<script>alert(1)</script>');
        $this->postJson(route('public.accept',$recipient->token),$data)->assertUnprocessable();
    }
    public function test_document_html_is_sanitized_and_unknown_properties_rejected(): void
    {
        $content=$this->content();
        $content['sections'][0]['blocks'][0]['html']='<h2>Safe title</h2><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">Link</a>';
        $clean=app(DocumentContent::class)->clean($content);
        $html=$clean['sections'][0]['blocks'][0]['html'];
        $this->assertStringContainsString('Safe title',$html);
        $this->assertStringNotContainsString('<script',$html);
        $this->assertStringNotContainsString('onerror',$html);
        $this->assertStringNotContainsString('javascript:',$html);
        $content['sections'][0]['blocks'][0]['onload']='bad';
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(DocumentContent::class)->clean($content);
    }
    public function test_tracking_is_deduplicated_and_internal_previews_do_not_track(): void
    {
        [$version,$recipient]=$this->publish();
        $payload=['id'=>(string)Str::uuid(),'type'=>'opened','version'=>$version->id];
        $this->postJson(route('public.event',$recipient->token),$payload)->assertNoContent();
        $this->postJson(route('public.event',$recipient->token),$payload)->assertNoContent();
        $this->assertSame(1,$this->proposal->events()->where('type','opened')->count());
        $payload['id']=(string)Str::uuid();
        $this->actingAs($this->admin)->postJson(route('public.event',$recipient->token),$payload)->assertNoContent();
        $this->get(route('proposals.preview',$this->proposal))->assertOk();
        $this->assertSame(1,$this->proposal->events()->where('type','opened')->count());
    }
    public function test_private_assets_require_auth_and_public_assets_must_belong_to_snapshot(): void
    {
        Storage::fake('local');
        $file=\Illuminate\Http\UploadedFile::fake()->image('brand.png',100,100);
        $this->actingAs($this->admin)->postJson(route('assets.store'),['file'=>$file])->assertOk();
        $asset=Asset::first();
        [$version,$recipient]=$this->publish();
        auth()->logout();
        $this->get(route('assets.show',$asset))->assertRedirect(route('login'));
        $this->get(route('public.asset',[$recipient->token,$asset->id]))->assertNotFound();
    }
    public function test_local_delivery_is_marked_as_test_and_transport_failure_is_recorded(): void
    {
        Queue::fake();
        [, $recipient] = $this->publish();
        $route = route('proposals.send', $this->proposal);
        $message = ['recipient_id' => $recipient->id, 'subject' => 'Angebot', 'message' => 'Hallo {{kontakt}}'];
        $this->actingAs($this->admin)->post($route, $message)->assertSessionHas('success');
        $this->assertSame('logged',$this->proposal->deliveries()->firstOrFail()->status);
        $this->assertSame(1,$this->proposal->events()->where('type','logged')->count());
        Mail::shouldReceive('send')->andThrow(new \RuntimeException('transport failed'));
        $this->post($route, $message)->assertSessionHasErrors('mail');
        $this->assertSame('failed',$this->proposal->deliveries()->latest('id')->firstOrFail()->status);
        Queue::assertNothingPushed();
    }

    public function test_sent_mail_embeds_the_current_logo_and_logs_its_send_time(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(16, 42));
        [, $recipient] = $this->publish();

        Storage::fake('s3');
        $file = \Illuminate\Http\UploadedFile::fake()->image('logo.png', 500, 500);
        $contents = file_get_contents($file->getRealPath());
        $asset = Asset::create([
            'user_id' => $this->admin->id, 'disk' => 'private', 'path' => 'assets/logo.png',
            'name' => 'logo.png', 'mime' => 'image/png', 'size' => strlen($contents),
        ]);
        Storage::disk('s3')->put($asset->path, $contents);
        $legacyMessage = 'Hier finden Sie unser Angebot für {{kunde}}.';
        Setting::create(['data' => ['company' => 'Beispielstudio', 'logo' => $asset->id, 'email_message' => $legacyMessage]]);
        config(['mail.default' => 'test_delivery', 'mail.mailers.test_delivery' => ['transport' => 'array']]);

        $this->actingAs($this->admin)->get(route('proposals.show', $this->proposal))
            ->assertOk()->assertSee('Hier finden Sie unser Angebot für {{angebot}}.');
        $this->post(route('proposals.send', $this->proposal), [
            'recipient_id' => $recipient->id, 'subject' => 'Ihr Angebot', 'message' => $legacyMessage,
        ])->assertSessionHas('success', 'Die E-Mail wurde versendet.');

        $mail = Mail::mailer('test_delivery')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('Hier finden Sie unser Angebot für Ein gutes Projekt.', $mail->getHtmlBody());
        $this->assertStringContainsString('Hier finden Sie unser Angebot für Ein gutes Projekt.', $mail->getTextBody());
        $this->assertStringContainsString($recipient->link(), $mail->getTextBody());
        $this->assertStringNotContainsString('Test &amp; Partner', $mail->getHtmlBody());
        [$logo] = $mail->getAttachments();
        $this->assertSame('inline', $logo->getDisposition());
        $this->assertSame($contents, $logo->getBody());
        $this->assertStringContainsString('cid:'.$logo->getContentId(), $mail->getHtmlBody());

        $delivery = $this->proposal->deliveries()->sole();
        $this->assertSame('sent', $delivery->status);
        $this->assertTrue($delivery->sent_at->equalTo(now()));
        $this->get(route('proposals.show', $this->proposal))->assertOk()
            ->assertSee('Versendet')->assertSee('13.12.2026 · 16:42 Uhr')->assertDontSee('An Mailtransport übergeben');
    }
    public function test_no_public_registration_and_admin_pages_are_protected(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $member=User::factory()->create(['role'=>'member']);
        $this->actingAs($member)->get(route('settings.edit'))->assertForbidden();
        $this->get(route('team.index'))->assertForbidden();
        $this->get(route('customers.index'))->assertOk();
    }
    public function test_last_admin_cannot_be_deactivated(): void
    {
        $this->actingAs($this->admin)->putJson(route('team.update',$this->admin),['role'=>'member','active'=>false])->assertUnprocessable();
        $this->assertTrue($this->admin->fresh()->active);
    }
    public function test_invitation_can_be_used_once_and_expired_links_fail(): void
    {
        $token=Str::random(64);
        Invitation::create(['name'=>'New colleague','email'=>'new@example.test','role'=>'member','token_hash'=>hash('sha256',$token),'expires_at'=>now()->addDay()]);
        $this->post(route('invitation.accept',$token),['name'=>'New colleague','password'=>'a-strong-password-12','password_confirmation'=>'a-strong-password-12'])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('users',['email'=>'new@example.test','role'=>'member']);
        auth()->logout();
        $this->get(route('invitation.show',$token))->assertStatus(410);
        $other=Str::random(64);Invitation::create(['name'=>'Expired','email'=>'expired@example.test','role'=>'member','token_hash'=>hash('sha256',$other),'expires_at'=>now()->subMinute()]);
        $this->get(route('invitation.show',$other))->assertStatus(410);
    }
    public function test_disabled_user_cannot_login_and_password_reset_works(): void
    {
        $inactive=User::factory()->create(['active'=>false,'password'=>'secret-password-123']);
        $this->post('/login',['email'=>$inactive->email,'password'=>'secret-password-123'])->assertSessionHasErrors();
        $token=\Illuminate\Support\Facades\Password::createToken($this->admin);
        $this->post('/reset-password',['token'=>$token,'email'=>$this->admin->email,'password'=>'brand-new-password-123','password_confirmation'=>'brand-new-password-123'])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('brand-new-password-123',$this->admin->fresh()->password));
    }
    public function test_all_management_pages_and_template_editor_render(): void
    {
        $this->seed(\Database\Seeders\TemplateSeeder::class);
        $this->actingAs($this->admin);
        foreach (['dashboard','proposals.index','proposals.create','customers.index','customers.create','products.index','products.create','templates.index','settings.edit','team.index','profile.edit'] as $name) $this->get(route($name))->assertOk();
        $this->get(route('proposals.show',$this->proposal))->assertOk();
        $this->get(route('proposals.edit',$this->proposal))->assertOk();
        $this->get(route('customers.edit',$this->proposal->customer))->assertOk();
        $this->get(route('templates.edit',Template::first()))->assertOk();
    }
    public function test_long_proposal_exports_as_multiple_pdf_pages(): void
    {
        $content=$this->content();
        $content['sections'][0]['blocks'][0]['html']=str_repeat('<h3>Ein weiterer Projektschritt</h3><p>Dies ist ein längerer Absatz, der beim Export vollständig dargestellt werden muss. Alle Inhalte bleiben im Dokument lesbar und gehen auch über Seitengrenzen hinweg nicht verloren.</p>',80);
        $content['sections'][1]['blocks'][0]['items']=array_map(
            fn ($index) => $this->item('position-'.$index,['name'=>'Projektschritt '.$index,'description'=>str_repeat('Diese Leistung beschreibt einen klar abgegrenzten Teil des gemeinsamen Projekts. ',3)]),
            range(1,35),
        );
        $this->proposal->update(['content'=>$content]);
        [$version,$recipient]=$this->publish();
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id))->assertOk();
        $response=$this->get(route('public.pdf',$recipient->token))->assertOk();
        $bytes=$response->getContent();
        $this->assertStringStartsWith('%PDF-',$bytes);
        $this->assertGreaterThan(3,preg_match_all('/\/Type\s*\/Page\b/',$bytes));
        $directory=storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory,0775,true);
        file_put_contents($directory.'/long.pdf',$bytes);
    }
    public function test_customer_to_template_to_sent_and_drawn_signed_pdf(): void
    {
        Queue::fake();
        $this->seed(\Database\Seeders\TemplateSeeder::class);
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'company'=>'Neuer Kunde', 'contacts'=>[['name'=>'Lisa Test','email'=>'lisa@example.test']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('customers.index'));
        $customer=Customer::where('company','Neuer Kunde')->firstOrFail();
        $this->post(route('proposals.store'), [
            'title'=>'Neues Projekt', 'customer_id'=>$customer->id,
            'template_id'=>Template::first()->id, 'currency'=>'EUR',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $proposal=Proposal::where('customer_id',$customer->id)->firstOrFail();
        $this->post(route('proposals.publish',$proposal),['revision'=>1])->assertSessionHasNoErrors();
        $this->post(route('proposals.recipient',$proposal),['name'=>'Lisa Test','email'=>'lisa@example.test','is_signer'=>true])->assertSessionHasNoErrors();
        $recipient=$proposal->recipients()->firstOrFail();
        $this->post(route('proposals.send',$proposal),['recipient_id'=>$recipient->id,'subject'=>'Ihr Angebot','message'=>'Hallo {{kontakt}}'])->assertSessionHasNoErrors();
        Queue::assertNothingPushed();
        $this->assertSame('logged',$proposal->deliveries()->first()->status);
        auth()->logout();
        $image=imagecreatetruecolor(1000,360);
        imagefill($image,0,0,imagecolorallocate($image,255,255,255));
        imageline($image,50,150,500,210,imagecolorallocate($image,0,0,0));
        ob_start();imagepng($image);$drawing='data:image/png;base64,'.base64_encode(ob_get_clean());imagedestroy($image);
        $this->postJson(route('public.accept',$recipient->token),[
            'version'=>$proposal->fresh()->published_version_id,'selection'=>[],
            'name'=>'Lisa Test','method'=>'drawn','drawing'=>$drawing,'consent'=>true,
        ])->assertOk();
        $this->assertSame('drawn',$proposal->fresh()->signature->method);
        $this->get(route('public.pdf',$recipient->token))->assertOk()->assertHeader('content-type','application/pdf');
    }
    public function test_template_updates_conflict_and_copies_are_independent(): void
    {
        $this->actingAs($this->admin)->post(route('templates.store'),['name'=>'Eigene Vorlage','category'=>'Projekt'])->assertRedirect();
        $template=Template::firstOrFail();
        $data=['name'=>'Überarbeitet','category'=>'Projekt','revision'=>1,'content'=>$this->content()];
        $this->putJson(route('templates.update',$template),$data)->assertOk()->assertJsonPath('revision',2);
        $this->putJson(route('templates.update',$template),$data)->assertStatus(409);
        $this->post(route('templates.duplicate',$template))->assertRedirect();
        $this->assertDatabaseCount('templates',2);
        $this->assertSame('Überarbeitet – Kopie',Template::latest('id')->first()->name);
    }
    public function test_render_frontend_and_pdf_review_fixtures(): void
    {
        $directory=storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory,0775,true);
        $editor=$this->actingAs($this->admin)->get(route('proposals.edit',$this->proposal))->assertOk();
        file_put_contents($directory.'/editor.html',$editor->getContent());
        [$version,$recipient]=$this->publish();
        auth()->logout();
        $public=$this->get(route('public.show',$recipient->token))->assertOk();
        file_put_contents($directory.'/public.html',$public->getContent());
        Setting::create(['data'=>array_replace(Setting::defaults(),['continuous_scroll'=>true])]);
        file_put_contents($directory.'/public-scroll.html',$this->get(route('public.show',$recipient->token))->assertOk()->getContent());
        $this->postJson(route('public.accept',$recipient->token),$this->acceptance($version->id,['selected'=>['optional']]))->assertOk();
        file_put_contents($directory.'/signed.pdf',$this->get(route('public.pdf',$recipient->token))->getContent());
        $this->assertFileExists($directory.'/signed.pdf');
    }
    public function test_draft_expiry_change_does_not_expire_published_link(): void
    {
        $this->proposal->update(['expires_at'=>now()->addWeek()]);
        [$version,$recipient]=$this->publish();
        $this->workflow->save($this->proposal,1,$this->content(),['expires_at'=>now()->subDay()]);
        $this->get($recipient->link())->assertOk();
        $this->travel(8)->days();
        $this->get($recipient->link())->assertStatus(410);
    }
}
