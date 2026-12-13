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
        // Older uploads can reference the private S3 disk by its former name.
        $disk = $this->disk === 'private' && config('filesystems.disks.private') === null ? 's3' : $this->disk;

        return Storage::disk($disk);
    }
}
