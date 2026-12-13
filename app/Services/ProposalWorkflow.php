<?php

namespace App\Services;

use App\Models\{Proposal, ProposalVersion, Recipient, Setting, Signature};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProposalWorkflow
{
    public const CONSENT = 'Ich habe das Angebot einschließlich der ausgewählten Leistungen und Preise gelesen und nehme es verbindlich an.';
    public const CONTRACT_CONSENT = 'Ich habe den Vertrag gelesen und stimme seinen Bedingungen verbindlich zu.';

    public function __construct(private DocumentContent $documents, private Pricing $pricing) {}

    public function save(Proposal $proposal, int $revision, array $content, array $attributes = []): Proposal
    {
        $content = $this->documents->clean($content);
        $this->pricing->calculate($content);
        return DB::transaction(function () use ($proposal, $revision, $content, $attributes) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            abort_unless($fresh->editable(), 409, 'Dieses Angebot kann nicht mehr bearbeitet werden.');
            abort_unless($fresh->revision === $revision, 409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte laden Sie den aktuellen Stand.');
            $fresh->update(array_merge($attributes, ['content' => $content, 'revision' => $revision + 1]));
            return $fresh;
        }, 5);
    }

    public function snapshot(Proposal $proposal): array
    {
        $proposal->load('customer.contacts', 'owner');
        $brand = Setting::current();
        $variables = ['{{kunde}}' => $proposal->customer->company, '{{kontakt}}' => $proposal->customer->contacts->first()?->name ?? $proposal->customer->company, '{{angebot}}' => $proposal->title, '{{absender}}' => $brand['sender_name'] ?: $brand['company']];
        $content = $proposal->isContract() ? DocumentContent::withoutPricing($proposal->content) : $proposal->content;
        return [
            'title' => $proposal->title, 'number' => $proposal->number, 'currency' => $proposal->currency,
            'document_type' => $proposal->document_type,
            'customer' => $proposal->customer->only(['company', 'address']), 'brand' => $brand,
            'owner' => $proposal->owner->name, 'content' => $this->documents->merge($content, $variables),
            'expires_at' => $proposal->expires_at?->toIso8601String(),
        ];
    }

    public function publish(Proposal $proposal, int $revision): ProposalVersion
    {
        return DB::transaction(function () use ($proposal, $revision) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            abort_unless($fresh->editable(), 409, 'Dieses Angebot kann nicht veröffentlicht werden.');
            abort_unless($fresh->revision === $revision, 409, 'Bitte laden Sie zunächst den aktuellen Bearbeitungsstand.');
            if ($fresh->expires_at?->isPast()) throw ValidationException::withMessages(['expires_at' => 'Das Ablaufdatum muss in der Zukunft liegen.']);
            if ($fresh->published_revision === $revision) return $fresh->publishedVersion;
            $snapshot = $this->snapshot($fresh);
            $this->documents->assertPublishable($snapshot['content']);
            $this->pricing->calculate($snapshot['content']);
            $version = $fresh->versions()->create([
                'number' => ($fresh->versions()->max('number') ?? 0) + 1, 'snapshot' => $snapshot,
                'hash' => DocumentHash::make($snapshot),
                'created_at' => now(),
            ]);
            $fresh->update(['published_version_id' => $version->id, 'published_revision' => $revision, 'published_at' => now(), 'published_expires_at' => $fresh->expires_at, 'status' => 'open', 'selections' => null]);
            $this->event($fresh, 'published', ['version' => $version->number]);
            return $version;
        }, 5);
    }

    public function recipient(Proposal $proposal, array $data): Recipient
    {
        return DB::transaction(function () use ($proposal, $data) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            abort_unless($fresh->editable(), 409);
            if ($data['is_signer'] && $fresh->recipients()->where('is_signer', true)->whereNull('revoked_at')->exists()) {
                throw ValidationException::withMessages(['email' => 'Es gibt bereits einen Unterzeichner. Widerrufen Sie zuerst dessen Link.']);
            }
            $token = Str::random(64);
            return $fresh->recipients()->create([...$data, 'token' => $token, 'token_hash' => hash('sha256', $token)]);
        }, 5);
    }

    public function resolve(string $token): Recipient
    {
        abort_unless(strlen($token) === 64, 404);
        $recipient = Recipient::where('token_hash', hash('sha256', $token))->firstOrFail();
        $proposal = $recipient->proposal;
        abort_if($recipient->revoked_at || $proposal->archived_at, 410, 'Dieser Angebotslink ist nicht mehr verfügbar.');
        abort_unless($proposal->published_version_id, 404);
        abort_if($proposal->isExpired(), 410, 'Die Gültigkeit dieses Angebots ist abgelaufen.');
        return $recipient;
    }

    public function select(Recipient $recipient, int $version, array $selection): array
    {
        return DB::transaction(function () use ($recipient, $version, $selection) {
            $proposal = Proposal::lockForUpdate()->findOrFail($recipient->proposal_id);
            $recipient = Recipient::findOrFail($recipient->id);
            $this->assertAction($proposal, $recipient, $version);
            $snapshot = $proposal->publishedVersion->snapshot;
            abort_if(Proposal::snapshotIsContract($snapshot), 409, 'Für diesen Vertrag gibt es keine Preisauswahl.');
            $calculated = $this->pricing->calculate($snapshot['content'], $selection);
            $proposal->update(['selections' => $calculated['selection']]);
            return $calculated;
        }, 5);
    }

    public function accept(Recipient $recipient, int $version, array $selection, array $signature): Signature
    {
        return DB::transaction(function () use ($recipient, $version, $selection, $signature) {
            $proposal = Proposal::lockForUpdate()->findOrFail($recipient->proposal_id);
            $recipient = Recipient::findOrFail($recipient->id);
            if ($proposal->status === 'accepted' && $proposal->signature?->recipient_id === $recipient->id && !$recipient->revoked_at) {
                return $proposal->signature;
            }
            $this->assertAction($proposal, $recipient, $version);
            $published = $proposal->publishedVersion;
            $isContract = Proposal::snapshotIsContract($published->snapshot);
            $calculated = $this->pricing->calculate($published->snapshot['content'], $selection, true);
            $totals = $isContract ? [] : $calculated['periods'];
            $consent = $isContract ? self::CONTRACT_CONSENT : self::CONSENT;
            $signedAt = now();
            $evidence = ['version_hash' => $published->hash, 'selection' => $calculated['selection'], 'totals' => $totals, 'name' => $signature['name'], 'email' => $recipient->email, 'consent' => $consent, 'signed_at' => $signedAt->toIso8601String(), 'method' => $signature['method'], 'drawing_hash' => hash('sha256', $signature['drawing'] ?? '')];
            $signed = Signature::create([
                'proposal_id' => $proposal->id, 'proposal_version_id' => $version, 'recipient_id' => $recipient->id,
                'name' => $signature['name'], 'email' => $recipient->email, 'method' => $signature['method'],
                'drawing' => $signature['drawing'] ?? null, 'consent' => $consent,
                'selections' => $calculated['selection'], 'totals' => $totals,
                'document_hash' => $published->hash, 'evidence_hash' => DocumentHash::make($evidence),
                'ip_address' => $signature['ip_address'], 'user_agent' => $signature['user_agent'], 'signed_at' => $signedAt,
            ]);
            $proposal->update(['status' => 'accepted', 'accepted_at' => $signedAt, 'selections' => $calculated['selection']]);
            $this->event($proposal, 'accepted', ['name' => $signature['name']], $recipient);
            return $signed;
        }, 5);
    }

    public function decline(Recipient $recipient, int $version, string $reason): void
    {
        DB::transaction(function () use ($recipient, $version, $reason) {
            $proposal = Proposal::lockForUpdate()->findOrFail($recipient->proposal_id);
            $this->assertAction($proposal, Recipient::findOrFail($recipient->id), $version);
            $proposal->update(['status' => 'declined']);
            $this->event($proposal, 'declined', ['reason' => $reason], $recipient);
        }, 5);
    }

    private function assertAction(Proposal $proposal, Recipient $recipient, int $version): void
    {
        abort_unless($recipient->is_signer && !$recipient->revoked_at, 403, 'Dieser Link ist nur zum Lesen freigegeben.');
        abort_if($proposal->archived_at || $proposal->isExpired(), 410, 'Dieses Angebot ist nicht mehr verfügbar.');
        abort_unless($proposal->status === 'open', 409, 'Dieses Angebot ist bereits abgeschlossen.');
        abort_unless($proposal->published_version_id === $version, 409, 'Das Angebot wurde aktualisiert. Bitte laden und prüfen Sie den neuen Stand.');
    }

    public function event(Proposal $proposal, string $type, array $data = [], ?Recipient $recipient = null): void
    {
        $proposal->events()->create(['type' => $type, 'data' => $data, 'recipient_id' => $recipient?->id, 'created_at' => now()]);
    }
}
