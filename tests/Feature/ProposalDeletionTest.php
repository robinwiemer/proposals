<?php

namespace Tests\Feature;

use App\Jobs\SendProposal;
use App\Models\{Asset, Customer, Proposal, Template, User};
use App\Services\{DocumentContent, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Mail, Storage};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProposalDeletionTest extends TestCase
{
    use RefreshDatabase;

    public static function statuses(): array
    {
        return array_map(fn ($status) => [$status], ['draft', 'open', 'accepted', 'declined', 'expired', 'archived']);
    }

    #[DataProvider('statuses')]
    public function test_deleting_any_status_removes_only_its_own_records(string $status): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'member', 'active' => true]);
        $customer = Customer::create(['company' => 'Testkunde']);
        $customer->contacts()->create(['name' => 'Alex Beispiel', 'email' => 'alex@example.test']);
        Storage::disk('local')->put('assets/shared.png', 'shared image');
        $asset = Asset::create(['user_id' => $user->id, 'name' => 'shared.png', 'path' => 'assets/shared.png', 'mime' => 'image/png', 'size' => 12]);
        $content = DocumentContent::blank();
        $content['cover']['asset_id'] = $asset->id;
        $template = Template::create(['name' => 'Gemeinsame Vorlage', 'content' => $content]);
        $proposal = Proposal::create([
            'title' => 'Zu löschendes Angebot', 'number' => 'ANG-DELETE', 'user_id' => $user->id,
            'customer_id' => $customer->id, 'currency' => 'EUR', 'content' => $content,
        ]);
        $other = $proposal->replicate();
        $other->number = 'ANG-KEEP';
        $other->save();
        $workflow = app(ProposalWorkflow::class);
        $workflow->event($proposal, 'created');
        $workflow->event($other, 'created');
        $recipient = null;
        $version = null;
        $delivery = null;
        if ($status !== 'draft') {
            $version = $workflow->publish($proposal, 1);
            $proposal->refresh();
            $recipient = $workflow->recipient($proposal, [
                'name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true,
            ]);
            $delivery = $proposal->deliveries()->create([
                'recipient_id' => $recipient->id, 'subject' => 'Angebot', 'message' => 'Hallo',
            ]);
            if ($status === 'accepted') {
                $workflow->accept($recipient, $version->id, [], [
                    'name' => 'Alex Beispiel', 'method' => 'typed',
                    'ip_address' => '127.0.0.1', 'user_agent' => 'Test',
                ]);
                $this->assertDatabaseHas('signatures', ['proposal_id' => $proposal->id]);
            } elseif ($status === 'declined') {
                $workflow->decline($recipient, $version->id, 'Kein Bedarf');
            } elseif ($status === 'expired') {
                $proposal->update(['published_expires_at' => now()->subDay()]);
            } elseif ($status === 'archived') {
                $proposal->update(['archived_at' => now()]);
            }
        }

        $this->actingAs($user);
        $details = $this->get(route('proposals.show', $proposal))->assertOk();
        $details->assertSee('Angebot löschen')->assertSee($status === 'archived' ? 'Aus Archiv wiederherstellen' : 'Angebot archivieren');
        $details->assertSee('Unterschriftsnachweise')->assertSee('Dies kann nicht rückgängig gemacht werden.');
        $list = $this->get(route('proposals.index', $status === 'archived' ? ['status' => 'archived'] : []))->assertOk();
        $list->assertSee(route('proposals.destroy', $proposal), false);
        if ($status === 'draft') {
            $directory = storage_path('app/test-fixtures');
            if (!is_dir($directory)) mkdir($directory, 0777, true);
            file_put_contents($directory.'/delete.html', $list->getContent());
        }

        $this->delete(route('proposals.destroy', $proposal))
            ->assertRedirect(route('proposals.index', $status === 'archived' ? ['status' => 'archived'] : []))
            ->assertSessionHas('success', 'Angebot endgültig gelöscht.');
        foreach (['proposal_versions', 'recipients', 'proposal_events', 'deliveries', 'signatures'] as $table) {
            $this->assertDatabaseMissing($table, ['proposal_id' => $proposal->id]);
        }
        $this->assertDatabaseMissing('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseHas('proposals', ['id' => $other->id]);
        $this->assertDatabaseHas('proposal_events', ['proposal_id' => $other->id]);
        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
        $this->assertDatabaseHas('contacts', ['customer_id' => $customer->id]);
        $this->assertDatabaseHas('templates', ['id' => $template->id]);
        $this->assertDatabaseHas('assets', ['id' => $asset->id]);
        Storage::disk('local')->assertExists($asset->path);
        $this->get(route('proposals.show', $proposal))->assertNotFound();
        $this->get(route('proposals.pdf', $proposal))->assertNotFound();
        $this->delete(route('proposals.destroy', $proposal))->assertNotFound();
        if ($recipient) {
            $this->get($recipient->link())->assertNotFound();
            $this->get(route('public.pdf', $recipient->token))->assertNotFound();
            $this->get(route('public.asset', [$recipient->token, $asset]))->assertNotFound();
            $this->postJson(route('public.accept', $recipient->token), [
                'version' => $version->id, 'selection' => [], 'consent' => true,
                'name' => 'Alex Beispiel', 'method' => 'typed',
            ])->assertNotFound();
            Mail::shouldReceive('send')->never();
            (new SendProposal($delivery->id))->handle($workflow);
        }
    }

    public function test_only_active_authenticated_staff_can_delete(): void
    {
        $user = User::factory()->create(['active' => false]);
        $customer = Customer::create(['company' => 'Testkunde']);
        $proposal = Proposal::create([
            'title' => 'Geschütztes Angebot', 'number' => 'ANG-PROTECTED',
            'user_id' => $user->id, 'customer_id' => $customer->id, 'content' => DocumentContent::blank(),
        ]);
        $this->delete(route('proposals.destroy', $proposal))->assertRedirect(route('login'));
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        $this->actingAs($user)->delete(route('proposals.destroy', $proposal))->assertRedirect(route('login'));
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }
}
