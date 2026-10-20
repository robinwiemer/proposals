<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Signature extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['ip_address', 'user_agent'];
    protected function casts(): array { return ['selections' => 'array', 'totals' => 'array', 'signed_at' => 'datetime', 'ip_address' => 'encrypted', 'user_agent' => 'encrypted']; }
    public function version() { return $this->belongsTo(ProposalVersion::class, 'proposal_version_id'); }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Unterschriftsnachweise sind unveränderlich.'));
    }
}
