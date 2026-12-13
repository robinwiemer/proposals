@php
$fontScale = \App\Services\DocumentContent::fontScale($snapshot['content']);
$billingLabels = ['once' => 'Einmalig', 'month' => 'Monatlich', 'year' => 'Jährlich'];
$nonZeroTotals = fn (array $periods) => array_filter($periods, fn (array $amounts) => (int) $amounts['gross'] !== 0);
$signatureTotals = $nonZeroTotals($totals['periods']);
$coverLogoOnDark = \App\Services\DocumentContent::coverTextColor($snapshot['content']['cover']['color']) === '#ffffff';
@endphp
<!doctype html>
<html lang="de"><head><meta charset="utf-8"><style>
@page{margin:48px 45px 55px}body{font-family:"DejaVu Sans",sans-serif;font-size:10px;line-height:1.6;color:#36463b}h1,h2,h3{color:#274f3b;line-height:1.3}.section h1{font-size:{{ 34 * $fontScale }}px;letter-spacing:-1px}.section h2{font-size:{{ 22 * $fontScale }}px;margin:12px 0 16px}.section h3{font-size:{{ 16 * $fontScale }}px}p{margin:0 0 12px}a{color:#257a53;text-decoration:none}.cover{padding:45px 35px;background:{{ $snapshot['content']['cover']['color'] }};color:white;page-break-after:always;min-height:650px}.cover h3{font-size:16px}.cover h1{color:white;margin-top:130px;font-size:38px}.cover .subtitle{color:#dfece4;font-size:15px;margin-top:22px}.cover small{font-size:9px;letter-spacing:1px;color:#dce9df}.cover .customer{margin-top:85px;font-size:12px}.logo{max-width:170px;max-height:65px}.section{margin-top:35px;font-size:{{ 10 * $fontScale }}px}.section-caption{color:#789480;font-size:{{ 9 * $fontScale }}px;letter-spacing:1px;border-top:1px solid #dce5de;padding-top:15px}.block{margin-bottom:22px;overflow-wrap:break-word}.block p{orphans:3;widows:3}.block h2,.block h3{page-break-after:avoid}.rich blockquote{border-left:3px solid #aac7b4;margin-left:0;padding-left:16px;color:#6b8674}.picture{max-width:100%;max-height:450px}.caption{font-size:{{ 9 * $fontScale }}px;color:#819789;margin-top:5px}.pricing{width:100%;border-collapse:collapse;table-layout:fixed;font-size:{{ 9 * $fontScale }}px}.pricing th{text-align:left;background:#edf3ed;color:#708875;padding:9px 8px;font-weight:normal}.pricing td{padding:12px 8px;border-bottom:1px solid #e5ece7;vertical-align:top;word-wrap:break-word}.pricing thead{display:table-header-group}.pricing tr{page-break-inside:avoid}.pricing small{color:#84988a;font-size:{{ 8 * $fontScale }}px}.amount{text-align:right}.excluded{color:#a6afa9}.totals{margin:25px 0 25px 45%;width:55%;border-collapse:collapse;page-break-inside:avoid}.totals td{padding:9px;border-bottom:1px solid #e1e9e2}.totals strong{font-size:{{ 13 * $fontScale }}px}.signature{padding:22px;background:#f3f7f1;border:1px solid #dbe7d8;page-break-inside:avoid}.signature-name{font-family:"DejaVu Serif",serif;font-size:{{ 28 * $fontScale }}px;font-style:italic;margin:20px 0;color:#3d684a}.signature-image{max-width:280px;max-height:105px}.proof{font-size:{{ 8 * $fontScale }}px;color:#789080;margin-top:20px}.hash{font-family:"DejaVu Sans Mono",monospace;font-size:{{ 6.4 * $fontScale }}px;word-break:break-all;line-height:1.6}.footer{position:fixed;bottom:-32px;left:0;right:0;font-size:8px;color:#92a397;border-top:1px solid #e4ebe4;padding-top:8px}.page:after{content:counter(page)}.draft{color:#a07c48;background:#faf3e5;padding:12px;margin-bottom:20px}
.table-totals td{padding:4px 8px}.table-totals strong{font-size:{{ 11 * $fontScale }}px}.cover-logo-on-dark{background:#fff;padding:6px 9px}
</style>@if(($snapshot['content']['design']??'standard')==='studio')@include('pdf.studio-style')@endif</head><body class="{{ ($snapshot['content']['design']??'standard')==='studio'?'design-studio':'' }}">
<div class="footer">{{ $snapshot['brand']['company'] }} · {{ $snapshot['number'] }} <span style="float:right">Seite <span class="page"></span></span></div>
@if(($snapshot['content']['design']??'standard')==='studio')
<section class="cover studio-cover">
    @if(!empty($images[$coverAssetId??'']))
        @if($legacyPdfCover)
            <img class="studio-cover-art" src="{{ $images[$coverAssetId] }}" alt="">
        @else
            <div class="studio-cover-photo"><img src="{{ $images[$coverAssetId] }}" style="{{ $pdfCoverStyle }}" alt=""></div>
            <div class="studio-cover-slope"></div><div class="studio-cover-mask"></div>
        @endif
    @endif
    <div class="studio-cover-copy">@if($pdfCoverLogo)<img class="studio-cover-logo{{ $coverLogoOnDark ? ' cover-logo-on-dark' : '' }}" src="{{ $pdfCoverLogo }}" alt="{{ $snapshot['brand']['company'] }}">@endif
    <h1>{{ $snapshot['content']['cover']['title'] }}</h1><p class="subtitle">{{ $snapshot['content']['cover']['subtitle'] }}</p></div>
</section>
@else
<section class="cover">
    @if($pdfCoverLogo)<img class="logo{{ $coverLogoOnDark ? ' cover-logo-on-dark' : '' }}" src="{{ $pdfCoverLogo }}" alt="{{ $snapshot['brand']['company'] }}">@else<h3 style="color:white">{{ $snapshot['brand']['company'] }}</h3>@endif
    <h1>{{ $snapshot['content']['cover']['title'] }}</h1><p class="subtitle">{{ $snapshot['content']['cover']['subtitle'] }}</p>
    <div class="customer"><small>VORBEREITET FÜR</small><p>{{ $snapshot['customer']['company'] }}<br>{!! nl2br(e($snapshot['customer']['address'])) !!}</p></div>
    <small>{{ $snapshot['number'] }}@if($snapshot['expires_at']) · Gültig bis {{ \Carbon\Carbon::parse($snapshot['expires_at'])->format('d.m.Y') }}@endif</small>
    @if(!empty($images[$coverAssetId??'']))<div style="margin-top:22px"><img style="max-height:160px;max-width:100%" src="{{ $images[$coverAssetId] }}" alt=""></div>@endif
</section>
@endif
@if(!$proposal->published_version_id)<div class="draft">ENTWURF · {{ $isContract ? 'Dieser Vertrag' : 'Dieses Angebot' }} wurde noch nicht veröffentlicht.</div>@endif
@foreach($snapshot['content']['sections'] as $section)
<section class="section"><p class="section-caption">{{ str_pad($loop->iteration,2,'0',STR_PAD_LEFT) }} / {{ $section['title'] }}</p>
@foreach($section['blocks'] as $block)<div class="block block-type-{{ $block['type'] }} block-layout-{{ $block['layout']??'default' }}" style="{{ !empty($block['color'])?'background-color:'.$block['color'].';':'' }}{{ !empty($block['text_color'])?'color:'.$block['text_color'].';':'' }}">
    @if(in_array($block['type'],['text','split']))<div class="rich">{!! $block['html'] !!}</div>@endif
    @if(in_array($block['type'],['image','split']) && !empty($images[$block['asset_id']??'']))<img class="picture" src="{{ $images[$block['asset_id']] }}" alt="{{ $block['caption']??'' }}">@if(!empty($block['caption']))<p class="caption">{{ $block['caption'] }}</p>@endif @endif
    @if($block['type']==='video' && !empty($block['video_url']))<p>Video: <a href="{{ $block['video_url'] }}">{{ $block['video_url'] }}</a></p>@endif
    @if($block['type']==='pricing')
    <h2>{{ $block['title']??'Ihre Investition' }}</h2><table class="pricing"><thead><tr><th style="width:49%">Leistung</th><th style="width:11%">Menge</th><th style="width:20%">Einzelpreis netto</th><th style="width:20%">Gesamt netto</th></tr></thead><tbody>
        @foreach($block['items'] as $item)
        @php
        $line = $totals['lines'][$item['id']];
        @endphp
        <tr class="{{ $line['included']?'':'excluded' }}">
            <td><strong>{{ $item['name'] }}</strong><br>{{ $item['description'] }}<br><small>
                @if($item['kind']==='discount')@include('discount-description')
                @else{{ $line['included']?'Ausgewählt':'Nicht ausgewählt' }} · {{ $item['tax_rate'] }} % Steuer @if((float)$item['discount_value']>0) · Rabatt {{ $item['discount_value'] }}{{ $item['discount_type']==='percent'?' %':' '.$snapshot['currency'] }}@endif @endif
            </small></td>
            <td>{{ $item['kind']==='discount'?'—':$line['quantity'] }}</td>
            <td class="amount">@if($item['kind']==='discount')—@else{{ number_format((float)$item['unit_price'],2,',','.') }} {{ $snapshot['currency'] }}@endif</td>
            <td class="amount">{{ \App\Services\Pricing::format($line['net'],$snapshot['currency']) }}@if($item['kind']!=='discount')<br><small>{{ ['once'=>'einmalig','month'=>'pro Monat','year'=>'pro Jahr'][$item['billing']] }}</small>@endif</td>
        </tr>
        @endforeach
    </tbody></table>
    @php
    $tableTotals = $nonZeroTotals(\App\Services\Pricing::tableTotals($block, $totals));
    @endphp
    @if($tableTotals)
    <table class="totals table-totals" aria-label="Summen dieser Preistabelle">
        @foreach($tableTotals as $period=>$amounts)
        <tr><td colspan="2"><strong>{{ $billingLabels[$period] }}</strong></td></tr>
        <tr><td>Nettosumme</td><td class="amount">{{ \App\Services\Pricing::format($amounts['net'],$snapshot['currency']) }}</td></tr>
        <tr><td>Steuer</td><td class="amount">{{ \App\Services\Pricing::format($amounts['tax'],$snapshot['currency']) }}</td></tr>
        <tr><td><strong>Bruttosumme</strong></td><td class="amount"><strong>{{ \App\Services\Pricing::format($amounts['gross'],$snapshot['currency']) }}</strong></td></tr>
        @endforeach
    </table>
    @endif
    @endif
    @if($block['type']==='signature')
    <h2>{{ $block['title']??'Nächste Schritte' }}</h2><div class="rich">{!! $block['html']??'' !!}</div>
    @if(!$isContract && $signatureTotals)
    <table class="totals">
        @foreach(array_intersect_key($billingLabels, $signatureTotals) as $key=>$label)
            @php
            $period = $signatureTotals[$key];
            @endphp
            <tr>
                <td>{{ $label }} · netto<br>Steuer<br><strong>{{ $label }} · brutto</strong></td>
                <td class="amount">{{ \App\Services\Pricing::format($period['net'],$snapshot['currency']) }}<br>{{ \App\Services\Pricing::format($period['tax'],$snapshot['currency']) }}<br><strong>{{ \App\Services\Pricing::format($period['gross'],$snapshot['currency']) }}</strong></td>
            </tr>
        @endforeach
    </table>
    @endif
    @if($signature)
    <div class="signature"><strong>{{ $isContract ? 'Elektronisch unterzeichnet' : 'Elektronisch angenommen' }}</strong>
        @if($signature->method==='drawn')<div><img class="signature-image" src="{{ $signature->drawing }}" alt="Unterschrift"></div>@else<div class="signature-name">{{ $signature->name }}</div>@endif
        <p>{{ $signature->name }} · {{ $signature->email }}<br>{{ $signature->signed_at->format('d.m.Y, H:i:s') }} · Europe/Berlin</p>
        <p style="font-size:{{ 9 * $fontScale }}px">{{ $signature->consent }}</p>
        <div class="proof">Dokumentstand {{ $proposal->publishedVersion->number }} · SHA-256</div><p class="hash">{{ $signature->document_hash }}</p>
        <div class="proof">{{ $isContract ? 'Unterschriftsnachweis' : 'Nachweis einschließlich Auswahl, Endbeträgen und Unterschrift' }} · SHA-256</div><p class="hash">{{ $signature->evidence_hash }}</p>
    </div>
    @else<p class="caption">@if($proposal->status==='declined'){{ $isContract ? 'Dieser Vertrag' : 'Dieses Angebot' }} wurde abgelehnt.@else Dieses Dokument wurde noch nicht unterschrieben. Die Unterschrift erfolgt über den persönlichen Link.@endif</p>@endif
    @endif
</div>@endforeach
</section>@endforeach
</body></html>
