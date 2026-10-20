<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ContentSnippet extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['content' => 'array']; }
}
