<?php
namespace App\Services;
use App\Models\{Asset, Proposal, Recipient};
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;

class DocumentRenderer
{
    public function data(Proposal $proposal, ?Recipient $recipient = null, bool $published = false, bool $pdf = false): array
    {
        $snapshot = ($published || $recipient || $proposal->status === 'accepted') && $proposal->publishedVersion
            ? $proposal->publishedVersion->snapshot : app(ProposalWorkflow::class)->snapshot($proposal);
        $signature = $proposal->signature;
        $selection = $signature?->selections ?? (($published || $recipient) ? $proposal->selections : null) ?? [];
        $totals = app(Pricing::class)->calculate($snapshot['content'], $selection);
        if ($signature) $totals['periods'] = $signature->totals;
        $images = [];
        foreach (Asset::whereIn('id', app(DocumentContent::class)->assetIds($snapshot))->get() as $asset) {
            $images[$asset->id] = $pdf
                ? 'file://'.Storage::disk('local')->path($asset->path)
                : ($recipient ? route('public.asset', [$recipient->token, $asset->id]) : route('assets.show', $asset));
        }
        $isPublished = ($published || $recipient || $proposal->status === 'accepted') && (bool) $proposal->published_version_id;
        return compact('proposal', 'recipient', 'snapshot', 'signature', 'totals', 'images', 'pdf', 'isPublished');
    }
    public function view(Proposal $proposal, ?Recipient $recipient = null, bool $published = false)
    {
        return view('public.document', $this->data($proposal, $recipient, $published));
    }
    public function pdf(Proposal $proposal, ?Recipient $recipient = null)
    {
        $data = $this->data($proposal, $recipient, true, true);
        if ($recipient) abort_unless($data['snapshot']['brand']['pdf_enabled'], 403, 'PDF-Downloads sind für dieses Angebot deaktiviert.');
        return Pdf::loadView('pdf.document', $data)->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->download($proposal->number.'.pdf');
    }
}
