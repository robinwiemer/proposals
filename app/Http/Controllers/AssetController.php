<?php
namespace App\Http\Controllers;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
class AssetController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['file' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:8192|dimensions:max_width=6000,max_height=6000']);
        $file = $request->file('file');
        $asset = Asset::create(['user_id' => $request->user()->id, 'path' => $file->store('assets', 'local'), 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
        return response()->json(['id' => $asset->id, 'url' => route('assets.show', $asset)]);
    }
    public function show(Asset $asset)
    {
        return Storage::disk('local')->response($asset->path, null, ['Content-Type' => $asset->mime]);
    }
}
