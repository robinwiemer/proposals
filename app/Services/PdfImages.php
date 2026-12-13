<?php

namespace App\Services;

use App\Models\Asset;
use GdImage;
use Illuminate\Support\Facades\File;
use League\Flysystem\UnableToReadFile;

class PdfImages
{
    private array $temporaryPaths = [];

    public function source(Asset $asset): string
    {
        $path = $this->localPath($asset);
        return 'file://'.$this->orient($path);
    }

    public function blackLogo(string $source): string
    {
        $size = @getimagesize($source);
        $original = match ($size[2] ?? null) {
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            default => false,
        };
        if ($original === false) throw UnableToReadFile::fromLocation($source);

        $scale = min(1, 800 / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $logo = imagecreatetruecolor($width, $height);
        try {
            imagealphablending($logo, false);
            imagesavealpha($logo, true);
            imagecopyresampled($logo, $original, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);

            $hasTransparency = $this->hasTransparency($logo);
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    $pixel = imagecolorat($logo, $x, $y);
                    // For opaque uploads, remove the white matte while retaining smooth edges.
                    $lightness = min(($pixel >> 16) & 255, ($pixel >> 8) & 255, $pixel & 255);
                    $alpha = $hasTransparency ? $pixel >> 24 : (int) round(max(0, min(20, $lightness - 230)) * 127 / 20);
                    imagesetpixel($logo, $x, $y, $alpha << 24);
                }
            }

            $path = $this->temporaryPath();
            if (!imagepng($logo, $path)) throw new \RuntimeException('PDF-Logo konnte nicht gespeichert werden.');

            return 'file://'.$path;
        } finally {
            imagedestroy($logo);
            imagedestroy($original);
        }
    }

    private function hasTransparency(GdImage $image): bool
    {
        $width = imagesx($image);
        $height = imagesy($image);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($image, $x, $y) >> 24) return true;
            }
        }

        return false;
    }

    private function localPath(Asset $asset): string
    {
        if (config('filesystems.disks.'.$asset->disk.'.driver') === 'local') {
            return $asset->storage()->path($asset->path);
        }

        // Keep the HTML small and remote URLs disabled in Dompdf. This directory
        // is private, writable on the application host, and inside Dompdf's chroot.
        $path = $this->temporaryPath();
        $source = $target = null;
        try {
            $source = $asset->storage()->readStream($asset->path);
            $target = fopen($path, 'wb');
            if (!is_resource($source) || !is_resource($target) || stream_copy_to_stream($source, $target) === false) {
                throw UnableToReadFile::fromLocation($asset->path);
            }
        } finally {
            if (is_resource($source)) fclose($source);
            if (is_resource($target)) fclose($target);
        }
        return $path;
    }

    private function orient(string $path): string
    {
        if ((@getimagesize($path)[2] ?? null) !== IMAGETYPE_JPEG) return $path;
        $orientation = (int) (@exif_read_data($path, 'IFD0')['Orientation'] ?? 1);
        if ($orientation < 2 || $orientation > 8) return $path;

        // Browsers apply EXIF orientation automatically; Dompdf embeds the raw
        // pixels. Normalize only a private export copy, before layout measures
        // the cover, keeping the shared original and published snapshot intact.
        $image = @imagecreatefromjpeg($path);
        if ($image === false) throw UnableToReadFile::fromLocation($path);
        try {
            if (in_array($orientation, [2, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
            if ($orientation === 3) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
                imageflip($image, IMG_FLIP_VERTICAL);
            }
            if ($orientation === 4) imageflip($image, IMG_FLIP_VERTICAL);
            $angle = match ($orientation) {
                5, 8 => 90,
                6, 7 => -90,
                default => 0,
            };
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if ($rotated === false) throw new \RuntimeException('PDF-Bild konnte nicht ausgerichtet werden.');
                imagedestroy($image);
                $image = $rotated;
            }
            $orientedPath = $this->temporaryPath();
            if (!imagejpeg($image, $orientedPath, 95)) throw new \RuntimeException('PDF-Bild konnte nicht gespeichert werden.');
            return $orientedPath;
        } finally {
            imagedestroy($image);
        }
    }

    private function temporaryPath(): string
    {
        $directory = storage_path('app/private/pdf-tmp');
        File::ensureDirectoryExists($directory, 0700);
        $path = tempnam($directory, 'image-');
        if ($path === false) throw new \RuntimeException('Temporäres PDF-Bild konnte nicht angelegt werden.');
        $this->temporaryPaths[] = $path;
        return $path;
    }

    public function cleanup(): void
    {
        foreach ($this->temporaryPaths as $path) @unlink($path);
        $this->temporaryPaths = [];
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
