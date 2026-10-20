<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Delivery extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['sent_at' => 'datetime']; }
    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function recipient() { return $this->belongsTo(Recipient::class); }
}
