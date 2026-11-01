<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
class Asset extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $attributes = ['disk' => 'local'];

    public function storage(): FilesystemAdapter
    {
        return Storage::disk($this->disk);
    }
}
