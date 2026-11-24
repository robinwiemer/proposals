<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Support\Facades\Cache;
use League\Flysystem\UnableToReadFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetResponse
{
    public function response(Asset $asset, bool $cover = false): StreamedResponse
    {
        // Uploads already record their length; asking S3 again adds a HEAD
        // request before every image. Authorization runs in the controllers.
        $headers = [
            'Content-Type' => $asset->mime,
            'Content-Length' => (string) $asset->size,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
        ];
        $source = config('filesystems.disks.'.$asset->disk);
        $cover = $cover && $asset->mime === 'image/jpeg';
        if (!$cover && ($source['driver'] ?? null) === 'local') {
            return $asset->storage()->response($asset->path, null, $headers);
        }

        // Paths are immutable on upload. Include the source and record version
        // so a disk migration, replacement, or bucket change cannot reuse bytes
        // from a previous source. Cache files stay outside the public directory.
        $key = $this->key($asset, $source);
        $contents = $cover
            ? $this->cached('cover-1920-jpeg82-v1:'.$key, fn () => app(CoverImage::class)->render($this->contents($asset, $key)))
            : $this->contents($asset, $key);
        $headers['Content-Length'] = (string) strlen($contents);

        return response()->stream(static function () use ($contents): void {
            echo $contents;
        }, 200, $headers);
    }

    private function key(Asset $asset, array $source): string
    {
        return 'asset:'.hash('sha256', json_encode([
            $asset->id, $asset->disk, $asset->path, $asset->size,
            $asset->getRawOriginal('updated_at'),
            $source['endpoint'] ?? null, $source['bucket'] ?? null,
            $source['root'] ?? null, $source['prefix'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    private function contents(Asset $asset, string $key): string
    {
        return $this->cached($key, fn () => retry(2, function () use ($asset) {
            $contents = $asset->storage()->get($asset->path);
            if (!is_string($contents) || strlen($contents) !== (int) $asset->size) {
                throw UnableToReadFile::fromLocation($asset->path, 'Bild ist nicht vollständig lesbar.');
            }
            return $contents;
        }, 100, fn (\Throwable $exception) => $exception instanceof UnableToReadFile));
    }

    private function cached(string $key, \Closure $read): string
    {
        // A disposable file cache must never make a readable S3 image fail,
        // e.g. while deployment cleanup removes a cache directory.
        try {
            $contents = Cache::store('asset_images')->get($key);
            if (is_string($contents) && $contents !== '') return $contents;
        } catch (\Exception $exception) {
            report($exception);
        }

        $contents = $read();
        try {
            Cache::store('asset_images')->put($key, $contents, now()->addDay());
        } catch (\Exception $exception) {
            report($exception);
        }
        return $contents;
    }
}
