<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Recipient extends Model
{
    protected $guarded = [];
    protected $hidden = ['token', 'token_hash'];
    protected function casts(): array { return ['token' => 'encrypted', 'is_signer' => 'boolean', 'revoked_at' => 'datetime', 'opened_at' => 'datetime']; }
    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function link(): string { return route('public.show', $this->token); }
}
