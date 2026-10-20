<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Customer extends Model
{
    protected $guarded = [];
    public function contacts() { return $this->hasMany(Contact::class); }
    public function proposals() { return $this->hasMany(Proposal::class); }
}
