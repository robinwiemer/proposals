<?php
namespace App\Services;
use App\Models\{Asset, Proposal, Recipient, Setting, Template};
use Barryvdh\DomPDF\Facade\Pdf;

class DocumentRenderer
{
    public function data(Proposal $proposal, ?Recipient $recipient = null, bool $published = false, bool $pdf = false): array
    {
        $snapshot = ($published || $recipient || $proposal->status === 'accepted') && $proposal->publishedVersion
            ? $proposal->publishedVersion->snapshot : app(ProposalWorkflow::class)->snapshot($proposal);
        $isContract = Proposal::snapshotIsContract($snapshot);
        $signature = $proposal->signature;
        $selection = $isContract ? [] : ($signature?->selections ?? (($published || $recipient) ? $proposal->selections : null) ?? []);
        $totals = app(Pricing::class)->calculate($snapshot['content'], $selection);
        $totals['periods'] = $isContract ? [] : ($signature?->totals ?? $totals['periods']);
        $pdfImages = $pdf ? new PdfImages : null;
        try {
            $images = $this->images($snapshot, $recipient, $pdfImages);
            $isPublished = ($published || $recipient || $proposal->status === 'accepted') && (bool) $proposal->published_version_id;
            // Navigation follows the current global setting, including for published documents.
            $settings = Setting::current();
            $continuousScroll = (bool) $settings['continuous_scroll'];
            $menuStyles = Setting::menuStyles($settings);
            $menuLogo = $pdf ? null : $this->menuLogo($settings, $recipient);
            $coverAssetId = app(DocumentContent::class)->coverAssetId($snapshot['content']);
            $legacyPdfCover = $pdf && app(DocumentContent::class)->isLegacyStudioCover($coverAssetId);
            $pdfCoverStyle = $pdf ? $this->pdfCoverStyle($images[$coverAssetId ?? ''] ?? null) : '';
            $coverLogo = $images[$snapshot['content']['cover']['logo_asset_id'] ?? ''] ?? null;
            $pdfCoverLogo = $pdfImages && $coverLogo ? $pdfImages->blackLogo($coverLogo) : null;
            return compact('proposal', 'recipient', 'snapshot', 'signature', 'totals', 'images', 'pdf', 'pdfImages', 'isPublished', 'isContract', 'continuousScroll', 'menuStyles', 'menuLogo', 'coverAssetId', 'legacyPdfCover', 'pdfCoverStyle', 'pdfCoverLogo');
        } catch (\Throwable $exception) {
            $pdfImages?->cleanup();
            throw $exception;
        }
    }
    public function templateData(Template $template): array
    {
        $brand = Setting::current();
        $isContract = $template->isContract();
        $content = $isContract ? DocumentContent::withoutPricing($template->content) : $template->content;
        $customer = ['company' => 'Beispielkunde', 'address' => "Musterstraße 1\n12345 Musterstadt"];
        $snapshot = [
            'title' => $template->name, 'number' => 'VORLAGEN-VORSCHAU', 'currency' => $brand['currency'],
            'customer' => $customer, 'brand' => $brand, 'owner' => $brand['sender_name'], 'expires_at' => null,
            'document_type' => $template->document_type,
            'content' => app(DocumentContent::class)->merge($content, [
                '{{kunde}}' => $customer['company'], '{{kontakt}}' => 'Alex Beispiel',
                '{{angebot}}' => $template->name, '{{absender}}' => $brand['sender_name'] ?: $brand['company'],
            ]),
        ];
        $totals = app(Pricing::class)->calculate($snapshot['content']);
        if ($isContract) {
            $totals['periods'] = [];
        }
        return [
            'template' => $template, 'proposal' => null, 'recipient' => null, 'snapshot' => $snapshot,
            'signature' => null, 'totals' => $totals,
            'images' => $this->images($snapshot), 'pdf' => false, 'isPublished' => false, 'isContract' => $isContract,
            'continuousScroll' => (bool) $brand['continuous_scroll'],
            'menuStyles' => Setting::menuStyles($brand),
            'menuLogo' => $this->menuLogo($brand),
            'coverAssetId' => app(DocumentContent::class)->coverAssetId($snapshot['content']),
        ];
    }
    private function menuLogo(array $settings, ?Recipient $recipient = null): ?string
    {
        $asset = !empty($settings['menu_logo']) ? Asset::find($settings['menu_logo']) : null;
        // Resolve the current logo when the image is requested, too. An open
        // document must not retain a stale asset URL after settings change.
        return $asset ? ($recipient ? route('public.menu-logo', $recipient->token, false) : route('assets.menu-logo', [], false)) : null;
    }
    private function images(array $snapshot, ?Recipient $recipient = null, ?PdfImages $pdfImages = null): array
    {
        $images = [];
        $assetIds = app(DocumentContent::class)->assetIds($pdfImages ? ['content' => $snapshot['content']] : $snapshot);
        foreach (Asset::whereIn('id', $assetIds)->get() as $asset) {
            $images[$asset->id] = $pdfImages
                ? $pdfImages->source($asset)
                : ($recipient ? route('public.asset', [$recipient->token, $asset->id], false) : route('assets.show', $asset, false));
        }
        return $images;
    }
    private function pdfCoverStyle(?string $image): string
    {
        $size = $image ? @getimagesize($image) : false;
        if (!$size || !$size[0] || !$size[1]) return 'width:794px;height:auto';

        // Fit the same source file into the PDF photo window without stretching
        // or producing a second bitmap. Dompdf does not implement object-fit.
        $scale = max(794 / $size[0], 529 / $size[1]);
        $width = $size[0] * $scale;
        $height = $size[1] * $scale;
        return sprintf('width:%.3Fpx;height:%.3Fpx;left:%.3Fpx;top:%.3Fpx',
            $width, $height, (794 - $width) * .6, (529 - $height) / 2);
    }
    public function view(Proposal $proposal, ?Recipient $recipient = null, bool $published = false)
    {
        return view('public.document', $this->data($proposal, $recipient, $published));
    }
    public function pdf(Proposal $proposal, ?Recipient $recipient = null)
    {
        if ($recipient) abort_unless($proposal->canDownloadCustomerPdf(), 403, 'Der PDF-Download ist für dieses Angebot nicht freigegeben.');
        $data = $this->data($proposal, $recipient, true, true);
        try {
            $pdf = Pdf::loadView('pdf.document', $data)->setPaper('a4')
                ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
            $dompdf = $pdf->getDomPDF();
            $canvas = new FilesystemPathCpdfAdapter(
                $dompdf->getPaperSize(),
                $dompdf->getPaperOrientation(),
                $dompdf,
            );
            $dompdf->setCanvas($canvas);
            $dompdf->getFontMetrics()->setCanvas($canvas);

            return $pdf->download($proposal->number.'.pdf');
        } finally {
            $data['pdfImages']->cleanup();
        }
    }
}
