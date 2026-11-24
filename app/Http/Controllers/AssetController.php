<?php
namespace App\Http\Controllers;
use App\Models\{Asset, Setting};
use App\Services\AssetResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
class AssetController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['file' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:8192|dimensions:max_width=6000,max_height=6000']);
        $file = $request->file('file');
        $disk = config('filesystems.default');
        $path = $file->store('assets', $disk);
        if (!$path) throw UnableToWriteFile::atLocation('assets');
        try {
            $asset = Asset::create(['user_id' => $request->user()->id, 'disk' => $disk, 'path' => $path, 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }
        return response()->json(['id' => $asset->id, 'url' => route('assets.show', $asset, false)]);
    }
    public function menuLogo(AssetResponse $images)
    {
        $asset = Asset::findOrFail(Setting::current()['menu_logo']);
        return $images->response($asset);
    }
    public function show(Asset $asset, AssetResponse $images, Request $request)
    {
        return $images->response($asset, $request->query('variant') === 'cover');
    }
}
