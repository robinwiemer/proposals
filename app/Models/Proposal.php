<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Proposal extends Model
{
    public const TYPE_PROPOSAL = 'proposal';
    public const TYPE_CONTRACT = 'contract';
    public const DOCUMENT_TYPES = [self::TYPE_PROPOSAL => 'Proposal', self::TYPE_CONTRACT => 'Vertrag'];

    protected $guarded = [];
    protected $hidden = ['contract_value_eur_cents'];
    protected $attributes = ['document_type' => self::TYPE_PROPOSAL];
    protected function casts(): array
    {
        return ['content' => 'array', 'selections' => 'array', 'revision' => 'integer', 'published_revision' => 'integer', 'contract_value_eur_cents' => 'integer', 'expires_at' => 'datetime', 'published_expires_at' => 'datetime', 'published_at' => 'datetime', 'accepted_at' => 'datetime', 'archived_at' => 'datetime'];
    }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function owner() { return $this->belongsTo(User::class, 'user_id'); }
    public function versions() { return $this->hasMany(ProposalVersion::class); }
    public function publishedVersion() { return $this->belongsTo(ProposalVersion::class, 'published_version_id'); }
    public function recipients() { return $this->hasMany(Recipient::class); }
    public function events() { return $this->hasMany(ProposalEvent::class); }
    public function signature() { return $this->hasOne(Signature::class); }
    public function deliveries() { return $this->hasMany(Delivery::class); }
    public function getDisplayCurrencyAttribute(): string { return $this->publishedVersion?->snapshot['currency'] ?? $this->currency; }
    public function isContract(): bool { return $this->document_type === self::TYPE_CONTRACT; }
    public static function snapshotIsContract(array $snapshot): bool { return ($snapshot['document_type'] ?? null) === self::TYPE_CONTRACT; }
    public function displaysContract(): bool
    {
        $snapshot = $this->publishedVersion?->snapshot;
        return $snapshot === null ? $this->isContract() : self::snapshotIsContract($snapshot);
    }
    public function canSetContractValue(): bool
    {
        return $this->displaysContract() || ($this->editable() && $this->isContract());
    }
    public function isExpired(): bool { return $this->status === 'open' && (bool) $this->published_expires_at?->isPast(); }
    public function editable(): bool { return !in_array($this->status, ['accepted', 'declined']) && !$this->archived_at; }
    public function canDownloadCustomerPdf(): bool
    {
        return $this->status === 'accepted'
            && $this->signature?->signed_at !== null
            && $this->signature->proposal_version_id === $this->published_version_id
            && (bool) ($this->publishedVersion?->snapshot['brand']['pdf_enabled'] ?? false);
    }
    public function getStatusLabelAttribute(): string
    {
        if ($this->archived_at) return 'Archiviert';
        if ($this->isExpired()) return 'Abgelaufen';
        if ($this->status === 'accepted' && $this->displaysContract()) return 'Unterzeichnet';
        return ['draft' => 'Entwurf', 'open' => 'Offen', 'accepted' => 'Angenommen', 'declined' => 'Abgelehnt'][$this->status] ?? $this->status;
    }
}
