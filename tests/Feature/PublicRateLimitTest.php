<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, Recipient, Setting, User};
use App\Services\{DocumentContent, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{RateLimiter, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private Proposal $proposal;
    private Recipient $recipient;
    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $file = UploadedFile::fake()->image('cover.png', 100, 100);
        $this->asset = Asset::create([
            'user_id' => $user->id, 'path' => $file->store('assets', 'local'),
            'name' => 'cover.png', 'mime' => 'image/png', 'size' => $file->getSize(),
        ]);
        $content = DocumentContent::blank();
        $content['cover']['asset_id'] = $this->asset->id;
        $this->proposal = Proposal::create([
            'title' => 'Unterschrift', 'number' => 'RATE-TEST', 'currency' => 'EUR', 'content' => $content,
            'user_id' => $user->id, 'customer_id' => Customer::create(['company' => 'Testkunde', 'address' => 'Teststraße 1'])->id,
        ]);
        $workflow = app(ProposalWorkflow::class);
        $workflow->publish($this->proposal, 1);
        $this->proposal->refresh();
        $this->recipient = $workflow->recipient($this->proposal, ['name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true]);
    }

    private function signature(): array
    {
        return ['version' => $this->proposal->published_version_id, 'selection' => [], 'name' => 'Alex Beispiel', 'method' => 'typed', 'consent' => true];
    }

    public function test_loading_images_tracking_and_selecting_prices_does_not_consume_signature_attempts(): void
    {
        $this->get($this->recipient->link())->assertOk();
        for ($i = 0; $i < 15; $i++) {
            $this->get(route('public.asset', [$this->recipient->token, $this->asset]))->assertOk();
        }
        $this->postJson(route('public.event', $this->recipient->token), [
            'id' => (string) Str::uuid(), 'type' => 'opened', 'version' => $this->proposal->published_version_id,
        ])->assertNoContent();
        $this->postJson(route('public.select', $this->recipient->token), [
            'version' => $this->proposal->published_version_id, 'selection' => [],
        ])->assertOk();
        $this->postJson(route('public.accept', $this->recipient->token), $this->signature())->assertOk();
        $this->assertSame('accepted', $this->proposal->fresh()->status);
        $this->assertDatabaseCount('signatures', 1);
    }

    public function test_exhausting_activity_or_pdf_limits_does_not_block_signing(): void
    {
        $activityUrl = route('public.event', $this->recipient->token);
        for ($i = 0; $i < 180; $i++) $this->postJson($activityUrl, [])->assertUnprocessable();
        $this->postJson($activityUrl, [])->assertStatus(429)->assertHeader('Retry-After');
        Setting::create(['id' => 1, 'data' => ['menu_logo' => $this->asset->id]]);
        $this->get(route('public.asset', [$this->recipient->token, $this->asset]))->assertOk()->streamedContent();
        $this->get(route('public.menu-logo', $this->recipient->token))->assertOk()->streamedContent();
        $pdfUrl = route('public.pdf', $this->recipient->token);
        for ($i = 0; $i < 10; $i++) $this->getJson($pdfUrl)->assertForbidden();
        $this->getJson($pdfUrl)->assertStatus(429);
        $this->postJson(route('public.accept', $this->recipient->token), $this->signature())->assertOk();
    }

    public function test_media_limits_are_separate_for_other_readers_pages_and_signatures(): void
    {
        $assetUrl = route('public.asset', [$this->recipient->token, $this->asset]);
        for ($i = 0; $i < 600; $i++) $this->get($assetUrl)->assertOk();
        $this->get($assetUrl)->assertStatus(429)->assertHeader('Retry-After');
        $reader = app(ProposalWorkflow::class)->recipient($this->proposal, ['name' => 'Kim', 'email' => 'kim@example.test', 'is_signer' => false]);
        $this->get(route('public.asset', [$reader->token, $this->asset]))->assertOk()->streamedContent();
        $this->get($this->recipient->link())->assertOk();
        $this->postJson(route('public.accept', $this->recipient->token), $this->signature())->assertOk();
    }

    public function test_signature_limit_is_enforced_localized_and_recovers_without_blocking_other_actions_or_recipients(): void
    {
        $url = route('public.accept', $this->recipient->token);
        $invalid = [...$this->signature(), 'consent' => false];
        for ($i = 0; $i < 10; $i++) $this->postJson($url, $invalid)->assertUnprocessable();
        $blocked = $this->postJson($url, $this->signature())->assertStatus(429)->assertHeader('Retry-After');
        $seconds = (int) $blocked->headers->get('Retry-After');
        $this->assertGreaterThan(0, $seconds);
        $this->assertLessThanOrEqual(60, $seconds);
        $blocked->assertJsonPath('message', 'Zu viele Versuche. Bitte versuchen Sie es in '.$seconds.' Sekunden erneut.');
        $this->assertDatabaseCount('signatures', 0);

        $reader = app(ProposalWorkflow::class)->recipient($this->proposal, ['name' => 'Kim Beispiel', 'email' => 'kim@example.test', 'is_signer' => false]);
        $this->postJson(route('public.accept', $reader->token), $invalid)->assertUnprocessable();
        $this->postJson(route('public.decline', $this->recipient->token), [])->assertUnprocessable();
        $this->get($this->recipient->link())->assertOk();

        $this->travel(61)->seconds();
        $this->postJson($url, $this->signature())->assertOk();
        $this->assertDatabaseCount('signatures', 1);
    }

    public function test_rotating_tokens_cannot_bypass_the_ip_limit(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson(route('public.accept', Str::random(64)), [])->assertUnprocessable();
        }
        $this->postJson(route('public.accept', Str::random(64)), [])->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])
            ->postJson(route('public.accept', $this->recipient->token), $this->signature())->assertOk();
    }

    public function test_previous_shared_counters_do_not_keep_the_customer_locked_out(): void
    {
        for ($i = 0; $i < 20; $i++) RateLimiter::hit(sha1('|127.0.0.1'), 60);
        $this->postJson(route('public.accept', $this->recipient->token), $this->signature())->assertOk();
    }
}
