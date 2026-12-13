<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Template extends Model
{
    protected $guarded = [];
    protected $attributes = ['document_type' => Proposal::TYPE_PROPOSAL];
    protected function casts(): array { return ['content' => 'array', 'revision' => 'integer']; }
    public function isContract(): bool { return $this->document_type === Proposal::TYPE_CONTRACT; }
}
