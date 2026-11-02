<?php

namespace App\Services;

class CoverImage
{
    public function render(string $contents): string
    {
        $size = @getimagesizefromstring($contents);
        if (!$size || $size[2] !== IMAGETYPE_JPEG) return $contents;

        $scale = min(1, 1920 / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $required = memory_get_usage() + $size[0] * $size[1] * 5 + $width * $height * 8 + strlen($contents) + 8 * 1024 * 1024;
        if ($limit > 0 && $required > $limit) return $contents;

        $image = @imagecreatefromstring($contents);
        if ($image === false) return $contents;
        try {
            if ($scale < 1) {
                $scaled = imagecreatetruecolor($width, $height);
                if ($scaled === false) return $contents;
                imagecopyresampled($scaled, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
                imagedestroy($image);
                $image = $scaled;
            }

            // JPEG re-encoding removes EXIF, so apply the camera orientation to
            // the smaller copy first. The shared source and PDF stay untouched.
            $metadata = fopen('php://temp', 'w+b');
            if ($metadata === false) return $contents;
            try {
                fwrite($metadata, $contents);
                rewind($metadata);
                $orientation = (int) (@exif_read_data($metadata, 'IFD0')['Orientation'] ?? 1);
            } finally { fclose($metadata); }
            if (in_array($orientation, [2, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
            if ($orientation === 3) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
                imageflip($image, IMG_FLIP_VERTICAL);
            }
            if ($orientation === 4) imageflip($image, IMG_FLIP_VERTICAL);
            $angle = match ($orientation) { 5, 8 => 90, 6, 7 => -90, default => 0 };
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if ($rotated === false) return $contents;
                imagedestroy($image);
                $image = $rotated;
            }
            imageinterlace($image, true);
            ob_start();
            try {
                $encoded = imagejpeg($image, null, 82);
                $preview = ob_get_contents();
            } finally { ob_end_clean(); }
            return $encoded && strlen($preview) > 0 && strlen($preview) < strlen($contents) ? $preview : $contents;
        } finally { imagedestroy($image); }
    }
}
