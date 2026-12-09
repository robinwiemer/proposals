<?php

namespace App\Services;

use Dompdf\Adapter\CPDF;

class FilesystemPathCpdfAdapter extends CPDF
{
    public function image($img, $x, $y, $w, $h, $resolution = "normal")
    {
        // Dompdf resolves local files as file:// URIs, but Cpdf passes that
        // value directly to Imagick for transparent PNGs. Imagick expects a
        // filesystem path, so normalize it at the canvas boundary.
        if (is_string($img) && str_starts_with($img, 'file://')) {
            $img = substr($img, 7);
        }

        parent::image($img, $x, $y, $w, $h, $resolution);
    }
}
