<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProposalEvent extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected function casts(): array { return ['data' => 'array', 'created_at' => 'datetime']; }
    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function recipient() { return $this->belongsTo(Recipient::class); }
    public function getLabelAttribute(): string
    {
        return ['created' => 'Angebot erstellt', 'published' => 'Dokument veröffentlicht', 'opened' => 'Angebot geöffnet', 'section' => 'Abschnitt gelesen', 'downloaded' => 'PDF heruntergeladen', 'accepted' => 'Angebot angenommen', 'declined' => 'Angebot abgelehnt', 'sent' => 'E-Mail versendet', 'logged' => 'Testversand protokolliert', 'failed' => 'Versand fehlgeschlagen', 'revoked' => 'Empfängerlink widerrufen'][$this->type] ?? $this->type;
    }
}
