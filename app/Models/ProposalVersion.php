<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProposalVersion extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected function casts(): array { return ['snapshot' => 'array', 'created_at' => 'datetime']; }
    public function proposal() { return $this->belongsTo(Proposal::class); }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Veröffentlichte Dokumentstände sind unveränderlich.'));
    }
}
