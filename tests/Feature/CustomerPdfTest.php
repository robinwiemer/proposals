<?php

namespace Tests\Feature;

use App\Models\{Customer, Proposal, Setting, User};
use App\Services\{DocumentContent, DocumentRenderer, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Proposal $proposal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->proposal = Proposal::create([
            'title' => 'PDF-Freigabe', 'number' => 'PDF-TEST', 'currency' => 'EUR', 'content' => DocumentContent::blank(),
            'user_id' => $this->user->id,
            'customer_id' => Customer::create(['company' => 'Testkunde', 'address' => 'Teststraße 1'])->id,
        ]);
    }

    private function publish(): array
    {
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($this->proposal, 1);
        $signer = $workflow->recipient($this->proposal->fresh(), ['name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true]);
        $reader = $workflow->recipient($this->proposal->fresh(), ['name' => 'Kim Beispiel', 'email' => 'kim@example.test', 'is_signer' => false]);
        return [$version, $signer, $reader];
    }

    private function sign($version, $signer): void
    {
        $this->postJson(route('public.accept', $signer->token), [
            'version' => $version->id, 'name' => 'Alex Beispiel', 'method' => 'typed', 'selection' => [], 'consent' => true,
        ])->assertOk();
    }

    public function test_downloads_are_unlocked_for_recipients_only_after_successful_signature(): void
    {
        [$version, $signer, $reader] = $this->publish();
        foreach ([$signer, $reader] as $recipient) {
            $this->get($recipient->link())->assertOk()->assertDontSee('PDF herunterladen');
            $this->get(route('public.pdf', $recipient->token))->assertForbidden();
        }
        $this->assertSame(0, $this->proposal->events()->where('type', 'downloaded')->count());
        $this->postJson(route('public.accept', $signer->token), [
            'version' => $version->id, 'name' => 'Alex Beispiel', 'method' => 'typed', 'selection' => [], 'consent' => false,
        ])->assertUnprocessable();
        $this->get(route('public.pdf', $signer->token))->assertForbidden();

        $this->sign($version, $signer);
        foreach ([$signer, $reader] as $recipient) {
            $this->get($recipient->link())->assertOk()->assertSee('PDF herunterladen')->assertSee(route('public.pdf', $recipient->token));
            $this->get(route('public.pdf', $recipient->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->assertSame(2, $this->proposal->events()->where('type', 'downloaded')->count());
        $signer->update(['revoked_at' => now()]);
        $this->get(route('public.pdf', $signer->token))->assertGone();
        $this->proposal->update(['archived_at' => now()]);
        $this->get(route('public.pdf', $reader->token))->assertGone();
    }

    public function test_unsigned_and_declined_downloads_are_blocked_before_pdf_images_are_loaded(): void
    {
        [, $signer] = $this->publish();
        $renderer = \Mockery::mock(DocumentRenderer::class)->makePartial();
        $renderer->shouldNotReceive('data');
        $this->app->instance(DocumentRenderer::class, $renderer);
        foreach (['open', 'declined', 'accepted'] as $status) {
            $this->proposal->update(['status' => $status]);
            $this->get(route('public.pdf', $signer->token))->assertForbidden();
        }
        $this->assertDatabaseCount('signatures', 0);
        $this->assertSame(0, $this->proposal->events()->where('type', 'downloaded')->count());
    }

    public function test_signed_documents_still_respect_the_published_pdf_setting(): void
    {
        $settings = Setting::create(['data' => ['pdf_enabled' => false]]);
        [$version, $signer] = $this->publish();
        $this->sign($version, $signer);
        $settings->update(['data' => ['pdf_enabled' => true]]);
        $this->get($signer->link())->assertOk()->assertDontSee('PDF herunterladen');
        $this->get(route('public.pdf', $signer->token))->assertForbidden();
    }

    public function test_a_signature_for_another_version_does_not_unlock_the_download(): void
    {
        [$version, $signer] = $this->publish();
        $this->sign($version, $signer);
        $other = $this->proposal->versions()->create([
            'number' => 2, 'snapshot' => $version->snapshot, 'hash' => $version->hash, 'created_at' => now(),
        ]);
        $this->proposal->update(['published_version_id' => $other->id]);
        $this->get($signer->link())->assertOk()->assertDontSee('PDF herunterladen');
        $this->get(route('public.pdf', $signer->token))->assertForbidden();
    }

    public function test_internal_pdf_review_is_available_before_signing(): void
    {
        $this->get(route('proposals.pdf', $this->proposal))->assertRedirect(route('login'));
        $this->actingAs($this->user)->get(route('proposals.preview', $this->proposal))->assertOk()->assertSee('PDF herunterladen');
        $this->get(route('proposals.pdf', $this->proposal))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('signatures', 0);
    }
}
