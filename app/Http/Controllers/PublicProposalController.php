<?php
namespace App\Http\Controllers;

use App\Models\{Asset, Proposal, ProposalEvent, Setting};
use App\Services\{AssetResponse, DocumentContent, DocumentRenderer, ProposalWorkflow};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicProposalController extends Controller
{
    public function show(string $token, ProposalWorkflow $workflow, DocumentRenderer $renderer)
    {
        $recipient = $workflow->resolve($token);
        return $renderer->view($recipient->proposal, $recipient);
    }
    public function select(Request $request, string $token, ProposalWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer', 'selection' => 'present|array']);
        return response()->json($workflow->select($workflow->resolve($token), $data['version'], $data['selection']));
    }
    public function accept(Request $request, string $token, ProposalWorkflow $workflow)
    {
        $data = $request->validate([
            'version' => 'required|integer', 'selection' => 'present|array', 'consent' => 'accepted',
            'name' => 'required|string|min:2|max:200', 'method' => 'required|in:typed,drawn',
            'drawing' => 'nullable|string|max:300000',
        ]);
        $drawing = null;
        if ($data['method'] === 'drawn') {
            $raw = str_starts_with($data['drawing'] ?? '', 'data:image/png;base64,') ? base64_decode(substr($data['drawing'], 22), true) : false;
            $size = $raw ? @getimagesizefromstring($raw) : false;
            if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] > 1600 || $size[1] > 800 || $size[0] < 10 || $size[1] < 10) {
                throw ValidationException::withMessages(['drawing' => 'Bitte zeichnen Sie Ihre Unterschrift erneut.']);
            }
            $image = imagecreatefromstring($raw);
            ob_start(); imagepng($image); $png = ob_get_clean(); imagedestroy($image);
            $drawing = 'data:image/png;base64,'.base64_encode($png);
        }
        $recipient = $workflow->resolve($token);
        $signature = $workflow->accept($recipient, $data['version'], $data['selection'], [
            'name' => trim($data['name']), 'method' => $data['method'], 'drawing' => $drawing,
            'ip_address' => (string) $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
        $isContract = Proposal::snapshotIsContract($signature->version->snapshot);
        return response()->json(['redirect' => $recipient->link(), 'message' => $isContract ? 'Vielen Dank. Ihr Vertrag wurde unterzeichnet.' : 'Vielen Dank. Ihr Angebot wurde angenommen.']);
    }
    public function decline(Request $request, string $token, ProposalWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer', 'reason' => 'nullable|string|max:2000']);
        $workflow->decline($workflow->resolve($token), $data['version'], $data['reason'] ?? '');
        return response()->json(['redirect' => route('public.show', $token)]);
    }
    public function event(Request $request, string $token, ProposalWorkflow $workflow)
    {
        $recipient = $workflow->resolve($token);
        $data = $request->validate([
            'id' => 'required|uuid', 'type' => 'required|in:opened,section',
            'version' => 'required|integer', 'section_id' => 'nullable|string|max:70',
            'seconds' => 'nullable|integer|min:1|max:30',
        ]);
        if ($request->user() || $recipient->proposal->status !== 'open') return response()->noContent();
        abort_unless($recipient->proposal->published_version_id === $data['version'], 409);
        $extra = [];
        if ($data['type'] === 'section') {
            $section = collect($recipient->proposal->publishedVersion->snapshot['content']['sections'])->firstWhere('id', $data['section_id'] ?? '');
            abort_unless($section && isset($data['seconds']), 422);
            $extra = ['section_id' => $section['id'], 'title' => $section['title'], 'seconds' => $data['seconds']];
        }
        ProposalEvent::firstOrCreate(
            ['event_key' => hash('sha256', $recipient->id.'|'.$data['id'])],
            ['proposal_id' => $recipient->proposal_id, 'recipient_id' => $recipient->id, 'type' => $data['type'], 'data' => $extra, 'created_at' => now()],
        );
        if ($data['type'] === 'opened' && !$recipient->opened_at) $recipient->update(['opened_at' => now()]);
        return response()->noContent();
    }
    public function pdf(string $token, ProposalWorkflow $workflow, DocumentRenderer $renderer)
    {
        $recipient = $workflow->resolve($token);
        $response = $renderer->pdf($recipient->proposal, $recipient);
        if (!auth()->check()) $workflow->event($recipient->proposal, 'downloaded', [], $recipient);
        return $response;
    }
    public function menuLogo(string $token, ProposalWorkflow $workflow, AssetResponse $images)
    {
        $workflow->resolve($token);
        $asset = Asset::findOrFail(Setting::current()['menu_logo']);
        return $images->response($asset);
    }
    public function asset(string $token, Asset $asset, ProposalWorkflow $workflow, DocumentContent $documents, AssetResponse $images, Request $request)
    {
        $recipient = $workflow->resolve($token);
        // The menu follows current settings, even for an older published document.
        $isMenuLogo = $asset->id === Setting::current()['menu_logo'];
        abort_unless($isMenuLogo || in_array($asset->id, $documents->assetIds($recipient->proposal->publishedVersion->snapshot), true), 404);
        return $images->response($asset, $request->query('variant') === 'cover');
    }
}
