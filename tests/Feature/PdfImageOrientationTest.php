<?php

namespace Tests\Feature;

use App\Models\{Asset, Customer, Proposal, User};
use App\Services\{CoverImage, DocumentContent, DocumentRenderer, PdfImages, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PdfImageOrientationTest extends TestCase
{
    use RefreshDatabase;

    public static function orientations(): array
    {
        // Expected corner order after the camera's orientation is applied:
        // top left, top right, bottom left, bottom right.
        $corners = [
            1 => ['red', 'green', 'blue', 'yellow'],
            2 => ['green', 'red', 'yellow', 'blue'],
            3 => ['yellow', 'blue', 'green', 'red'],
            4 => ['blue', 'yellow', 'red', 'green'],
            5 => ['red', 'blue', 'green', 'yellow'],
            6 => ['blue', 'red', 'yellow', 'green'],
            7 => ['yellow', 'green', 'blue', 'red'],
            8 => ['green', 'yellow', 'red', 'blue'],
        ];
        $cases = [];
        foreach (['local', 's3'] as $disk) {
            foreach ($corners as $orientation => $expected) {
                $cases["$disk orientation $orientation"] = [$disk, $orientation, $expected];
            }
        }
        return $cases;
    }

    #[DataProvider('orientations')]
    public function test_pdf_matches_camera_orientation_without_changing_the_original(string $disk, int $orientation, array $expected): void
    {
        Storage::fake($disk);
        $bytes = $this->jpeg($orientation);
        $asset = $this->asset($disk, $bytes);
        $images = new PdfImages;
        try {
            $path = substr($images->source($asset), 7);
            [$width, $height] = getimagesize($path);
            $this->assertSame($orientation >= 5 ? [80, 120] : [120, 80], [$width, $height]);
            $image = imagecreatefromjpeg($path);
            try {
                $positions = [[10, 10], [$width - 11, 10], [10, $height - 11], [$width - 11, $height - 11]];
                $colors = ['red' => [240, 20, 20], 'green' => [20, 240, 20], 'blue' => [20, 20, 240], 'yellow' => [240, 240, 20]];
                foreach ($positions as $index => [$x, $y]) {
                    $pixel = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                    foreach (['red', 'green', 'blue'] as $channel => $name) {
                        $this->assertEqualsWithDelta($colors[$expected[$index]][$channel], $pixel[$name], 8);
                    }
                }
            } finally {
                imagedestroy($image);
            }
            $this->assertSame($bytes, $asset->storage()->get($asset->path));
            if ($orientation === 1) $this->assertSame($bytes, file_get_contents($path));
            else $this->assertSame(1, (int) (@exif_read_data($path, 'IFD0')['Orientation'] ?? 1));
        } finally {
            $images->cleanup();
        }
        if ($disk === 's3' || $orientation !== 1) $this->assertFileDoesNotExist($path);
        $asset->storage()->assertExists($asset->path);
    }

    public function test_rotated_cover_is_sized_upright_for_pdf_and_keeps_the_published_source(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $asset = $this->asset('local', $this->jpeg(6));
        $content = DocumentContent::blank();
        $content['design'] = 'studio';
        $content['cover']['asset_id'] = $asset->id;
        $proposal = Proposal::create([
            'title' => 'Bildausrichtung', 'number' => 'ORIENTATION-TEST', 'currency' => 'EUR', 'content' => $content,
            'customer_id' => Customer::create(['company' => 'Testkunde', 'address' => 'Musterstraße 1'])->id,
            'user_id' => $asset->user_id,
        ]);
        $version = app(ProposalWorkflow::class)->publish($proposal, 1);
        $before = $version->fresh()->getAttributes();
        $renderer = app(DocumentRenderer::class);
        $data = $renderer->data($proposal->fresh(), published: true, pdf: true);
        try {
            $this->assertSame($asset->id, $data['coverAssetId']);
            $this->assertSame('width:794.000px;height:1191.000px;left:0.000px;top:-331.000px', $data['pdfCoverStyle']);
        } finally {
            $data['pdfImages']->cleanup();
        }
        $web = $renderer->data($proposal->fresh(), published: true);
        $this->assertSame(route('assets.show', $asset, false), $web['images'][$asset->id]);
        $temporaryBefore = glob(storage_path('app/private/pdf-tmp/image-*'));
        $pdf = $renderer->pdf($proposal->fresh())->getOriginalContent();
        $this->assertMatchesRegularExpression('/\/Width 80\s+\/Height 120/', $pdf);
        $this->assertSame($before, $version->fresh()->getAttributes());
        $this->assertSame($temporaryBefore, glob(storage_path('app/private/pdf-tmp/image-*')));
    }

    public static function webOrientations(): array
    {
        return array_filter(self::orientations(), fn ($case) => $case[0] === 'local');
    }

    #[DataProvider('webOrientations')]
    public function test_web_cover_copy_keeps_camera_rotation_and_mirroring(string $disk, int $orientation, array $expected): void
    {
        $bytes = (new CoverImage)->render($this->jpeg($orientation));
        [$width, $height] = getimagesizefromstring($bytes);
        $this->assertSame($orientation >= 5 ? [80, 120] : [120, 80], [$width, $height]);
        $image = imagecreatefromstring($bytes);
        try {
            $positions = [[10, 10], [$width - 11, 10], [10, $height - 11], [$width - 11, $height - 11]];
            $colors = ['red' => [240, 20, 20], 'green' => [20, 240, 20], 'blue' => [20, 20, 240], 'yellow' => [240, 240, 20]];
            foreach ($positions as $index => [$x, $y]) {
                $pixel = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                foreach (['red', 'green', 'blue'] as $channel => $name) {
                    $this->assertEqualsWithDelta($colors[$expected[$index]][$channel], $pixel[$name], 12);
                }
            }
        } finally { imagedestroy($image); }
    }

    private function asset(string $disk, string $bytes): Asset
    {
        Storage::disk($disk)->put('assets/oriented.jpg', $bytes);
        return Asset::create([
            'user_id' => User::factory()->create()->id, 'disk' => $disk,
            'path' => 'assets/oriented.jpg', 'name' => 'oriented.jpg', 'mime' => 'image/jpeg', 'size' => strlen($bytes),
        ]);
    }

    private function jpeg(int $orientation): string
    {
        $image = imagecreatetruecolor(120, 80);
        foreach ([[0, 0, 240, 20, 20], [60, 0, 20, 240, 20], [0, 40, 20, 20, 240], [60, 40, 240, 240, 20]] as [$x, $y, $r, $g, $b]) {
            imagefilledrectangle($image, $x, $y, $x + 59, $y + 39, imagecolorallocate($image, $r, $g, $b));
        }
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = ob_get_clean();
        imagedestroy($image);
        // Real EXIF/TIFF IFD0 Orientation, exercising both byte orders.
        $little = $orientation % 2 === 0;
        $short = $little ? 'v' : 'n';
        $long = $little ? 'V' : 'N';
        $exif = "Exif\0\0".($little ? 'II' : 'MM').pack($short, 42).pack($long, 8)
            .pack($short, 1).pack($short, 0x0112).pack($short, 3).pack($long, 1)
            .pack($short, $orientation)."\0\0".pack($long, 0);
        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }
}
