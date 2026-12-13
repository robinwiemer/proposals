@php
$isTemplatePreview = isset($template);
$documentLabel = $isContract ? 'Vertrag' : 'Angebot';
$consent = $isContract ? \App\Services\ProposalWorkflow::CONTRACT_CONSENT : \App\Services\ProposalWorkflow::CONSENT;
$canSign = $recipient && $recipient->is_signer && $proposal?->status==='open';
$choices = [];
foreach($snapshot['content']['sections'] as $section) foreach($section['blocks'] as $block) if($block['type']==='pricing') $choices[$block['id']]=collect($block['items'])->where('kind','choice')->pluck('id')->all();
$publicConfig = [
    'continuousScroll'=>$continuousScroll,
    'currency'=>$snapshot['currency'],'totals'=>$totals,'selection'=>$totals['selection'],'choices'=>$choices,
    'version'=>$proposal?->published_version_id,'canSign'=>(bool)$canSign,'interactive'=>!$isContract && ($canSign || (!$recipient && $proposal?->status!=='accepted')),
    'track'=>(bool)($recipient && !auth()->check()),'recipientName'=>$recipient?->name,
    'selectionUrl'=>$recipient?route('public.select',$recipient->token):($isTemplatePreview?route('templates.preview-price',$template):route('proposals.preview-price',[$proposal,'published'=>$isPublished?1:0])),
    'eventUrl'=>$recipient?route('public.event',$recipient->token):null,
    'acceptUrl'=>$recipient?route('public.accept',$recipient->token):null,
    'declineUrl'=>$recipient?route('public.decline',$recipient->token):null,
];
$cover=$snapshot['content']['cover'];
$webCoverImage=isset($images[$coverAssetId??''])?$images[$coverAssetId].'?variant=cover':null;
$coverLogo=$images[$cover['logo_asset_id']??'']??null;
@endphp
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>{{ $snapshot['title'] }} · {{ $snapshot['brand']['company'] }}</title><link rel="icon" href="{{ asset('favicon.svg') }}">@if($webCoverImage)<link rel="preload" as="image" href="{{ $webCoverImage }}" fetchpriority="high">@endif @vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="public-body" style="--green:{{ $snapshot['brand']['color'] }};--green-dark:{{ $snapshot['brand']['color'] }}">
<script type="application/json" id="document-config">@json($publicConfig)</script>
@if(!$recipient)<div class="preview-banner">{{ $isTemplatePreview?'Vorlagenvorschau · mit Beispieldaten':'Interne Vorschau · ohne Tracking und ohne Unterschrift' }} <a href="{{ $isTemplatePreview?route('templates.edit',$template):route('proposals.show',$proposal) }}" style="font-weight:600;margin-left:15px">{{ $isTemplatePreview?'Zurück zur Vorlage':'Zurück zum '.$documentLabel }} →</a></div>@endif
<div class="public-shell public-shell--cover {{ $continuousScroll?'':'public-shell--sections' }} {{ !$recipient?'public-shell--preview':'' }}" :class="{'public-shell--cover':showCover}" x-data="publicDocument">
    <header class="web-cover {{ ($snapshot['content']['design']??'standard')==='studio'?'design-studio':'' }} {{ $webCoverImage?'web-cover--image':'' }}" id="cover" data-document-panel tabindex="-1" x-show="showCover" style="--cover-color:{{ $cover['color'] }};--cover-ink:{{ \App\Services\DocumentContent::coverTextColor($cover['color']) }};{{ $webCoverImage?'background-image:linear-gradient(#00000066,#00000088),url('.$webCoverImage.')':'' }}">
        <div class="web-cover-copy">
            @if($coverLogo)<img class="web-cover-logo" src="{{ $coverLogo }}" alt="{{ $snapshot['brand']['company'] }}">@endif
            <h1>{{ $cover['title'] }}</h1>
            @if(!empty($cover['subtitle']))<p>{{ $cover['subtitle'] }}</p>@endif
            <a class="web-cover-open" href="#section-{{ $snapshot['content']['sections'][0]['id'] }}" @click="navigate($event)">{{ $documentLabel }} öffnen <span aria-hidden="true">→</span></a>
        </div>
    </header>
    <aside class="document-sidebar" x-show="!showCover" x-cloak style="@foreach($menuStyles as $property=>$value){{ $property }}:{{ $value }};@endforeach">
        <div class="company-name">@if($menuLogo)<img class="document-menu-logo" src="{{ $menuLogo }}" alt="{{ $snapshot['brand']['company'] }}" loading="eager" decoding="async">@else{{ $snapshot['brand']['company'] }}@endif</div>
        <nav aria-label="Dokumentabschnitte">@foreach($snapshot['content']['sections'] as $section)<a href="#section-{{ $section['id'] }}" @click="navigate($event)" :aria-current="!continuousScroll && currentPanel===@js('section-'.$section['id']) ? 'page' : null">{{ $section['title'] }}</a>@endforeach</nav>
        <div class="sidebar-bottom"><div class="divider"></div><p class="small muted">{{ $snapshot['number'] }}</p><p class="small muted" style="margin-top:6px">Für {{ $snapshot['customer']['company'] }}</p>@if($snapshot['expires_at'])<p class="field-help">Gültig bis {{ \Carbon\Carbon::parse($snapshot['expires_at'])->format('d.m.Y') }}</p>@endif</div>
    </aside>
    <main class="document-main" x-show="!showCover" x-cloak style="{{ $snapshot['brand']['font']==='Georgia'?'font-family:Georgia,serif':'' }}">
        @if($signature)<div class="public-status"><strong>Vielen Dank für Ihr Vertrauen.</strong><br>{{ $isContract ? 'Unterzeichnet' : 'Angenommen' }} von {{ $signature->name }} am {{ $signature->signed_at->format('d.m.Y · H:i') }}.</div>@elseif($proposal?->status==='declined')<div class="notice">{{ $isContract ? 'Dieser Vertrag' : 'Dieses Angebot' }} wurde abgelehnt.</div>@endif
        <div class="notice error" x-show="error" x-cloak role="alert" style="position:sticky;top:10px;z-index:30"><span x-text="error"></span></div>
        <div class="document-sheet {{ ($snapshot['content']['design']??'standard')==='studio'?'design-studio':'' }}">
            @foreach($snapshot['content']['sections'] as $section)
            <section class="public-section" style="--document-font-scale:{{ \App\Services\DocumentContent::fontScale($snapshot['content']) }}" id="section-{{ $section['id'] }}" data-section data-document-panel tabindex="-1" x-show="!showCover && (continuousScroll || currentPanel===@js('section-'.$section['id']))" x-cloak>
                <div class="section-caption">{{ str_pad($loop->iteration,2,'0',STR_PAD_LEFT) }} / {{ $section['title'] }}</div>
                @foreach($section['blocks'] as $block)
                <div class="public-block block-layout-{{ $block['layout']??'default' }}" style="{{ !empty($block['color'])?'background-color:'.$block['color'].';':'' }}{{ !empty($block['text_color'])?'--block-ink:'.$block['text_color'].';color:'.$block['text_color'].';':'' }}">
                    @if(in_array($block['type'],['text','split']))
                    <div class="{{ $block['type']==='split'?'split-block':'' }}"><div class="rich-content">{!! $block['html'] !!}</div>@if($block['type']==='split' && !empty($images[$block['asset_id']??'']))<img class="block-image" loading="lazy" decoding="async" src="{{ $images[$block['asset_id']] }}" alt="{{ $block['caption']??'' }}" @if(!empty($block['image_height'])) style="height:{{ (int) $block['image_height'] }}px;max-height:none;object-fit:cover" @endif>@endif</div>
                    @elseif($block['type']==='image')
                    @if(!empty($images[$block['asset_id']??'']))<figure><img class="block-image" loading="lazy" decoding="async" src="{{ $images[$block['asset_id']] }}" alt="{{ $block['caption']??'' }}" @if(!empty($block['image_height'])) style="height:{{ (int) $block['image_height'] }}px;max-height:none;object-fit:cover" @endif>@if(!empty($block['caption']))<figcaption class="small muted" style="text-align:center;margin-top:12px">{{ $block['caption'] }}</figcaption>@endif</figure>@endif
                    @elseif($block['type']==='video')
                    @php($embed=app(\App\Services\DocumentContent::class)->videoEmbed($block['video_url']??''))
                    @if($embed)<div x-data="{play:false}"><button class="media-placeholder" x-show="!play" @click="play=true" style="width:100%"><i data-lucide="video"></i>Video abspielen<small>Das Video wird von {{ str_contains($embed,'vimeo')?'Vimeo':'YouTube' }} geladen.</small></button><template x-if="play"><iframe class="video-frame" src="{{ $embed }}" title="{{ $block['title']??'Video zum Angebot' }}" loading="lazy" allowfullscreen></iframe></template></div>@endif
                    @elseif($block['type']==='pricing')
                    <h2 style="font-size:calc(26px * var(--document-font-scale, 1));margin-bottom:23px">{{ $block['title']??'Ihre Investition' }}</h2>
                    @if($block['required_choice']??false)<p class="field-help" style="margin-bottom:15px">Bitte wählen Sie eines der angebotenen Pakete aus.</p>@endif
                    <div class="table-wrap"><table class="pricing-table"><thead><tr><th>LEISTUNG</th><th>MENGE</th><th style="text-align:right">NETTO</th></tr></thead><tbody>
                    @foreach($block['items'] as $item)
                    <tr :style="{opacity:totals.lines[@js($item['id'])]?.included?1:.5}">
                        <td><div class="row" style="align-items:flex-start;gap:9px">
                            @if(in_array($item['kind'], ['optional', 'choice']))<input style="margin-top:4px" type="{{ $item['kind']==='choice'?'radio':'checkbox' }}" name="choice-{{ $block['id'] }}" aria-label="{{ $item['name'] }}" :checked="selection.selected.includes(@js($item['id']))" :disabled="!interactive||submitting" @change="toggle(@js($item['id']),$event.target.checked,@js($block['id']),@js($item['kind']))">@endif
                            <div><strong>{{ $item['name'] }}</strong>@if($item['description'])<span class="price-description">{{ $item['description'] }}</span>@endif<small class="price-description">@if($item['kind']==='discount')@include('discount-description')@else{{ $item['kind']==='optional'?'Optional · ':($item['kind']==='choice'?'Paket · ':'') }}{{ number_format((float)$item['unit_price'],2,',','.') }} {{ $snapshot['currency'] }} je Einheit · {{ $item['tax_rate'] }} % Steuer @if((float)$item['discount_value']>0) · Rabatt: {{ $item['discount_value'] }} {{ $item['discount_type']==='percent'?'%':$snapshot['currency'] }}@endif @endif</small></div>
                        </div></td>
                        <td style="width:85px">@if($item['kind']==='discount')—@elseif($item['editable_quantity']??false)<input type="number" min=".001" max="100000" step=".001" aria-label="Menge für {{ $item['name'] }}" x-model="selection.quantities[@js($item['id'])]" @change="recalculate()" :disabled="!interactive||submitting" style="width:78px;padding:6px;font-size:calc(11px * var(--document-font-scale, 1));min-height:30px">@else{{ $item['quantity'] }}@endif</td>
                        <td class="nowrap" style="text-align:right"><span x-text="money(totals.lines[@js($item['id'])]?.net||0)">{{ \App\Services\Pricing::format($totals['lines'][$item['id']]['net'],$snapshot['currency']) }}</span><small class="price-description">@if($item['kind']!=='discount'){{ ['once'=>'einmalig','month'=>'pro Monat','year'=>'pro Jahr'][$item['billing']] }}@endif</small></td>
                    </tr>
                    @endforeach
                    </tbody></table></div>
                    @include('public.pricing-totals')
                    @if(!($block['required_choice']??false) && count($choices[$block['id']]??[]))
                    <button type="button" class="btn-link" style="margin-top:12px" x-show="interactive" :disabled="submitting" @click="toggle('',false,@js($block['id']),'choice')">Paketauswahl zurücksetzen</button>
                    @endif
                    @elseif($block['type']==='signature')
                    <div class="signature-box" id="acceptance"><h2>{{ $block['title']??'Lassen Sie uns starten.' }}</h2><div class="rich-content">{!! $block['html']??'' !!}</div>
                        @if(!$isContract)
                        <div style="margin:22px 0"><h3 style="font-size:calc(12px * var(--document-font-scale, 1))">Ihre gewählten Leistungen insgesamt</h3>
                            @foreach(['once'=>'Einmalig','month'=>'Monatlich','year'=>'Jährlich'] as $period=>$label)<div class="pricing-period" x-show="totals.periods.{{ $period }}.gross>0 || @js($period==='once')"><div class="row between"><span class="small muted">{{ $label }}</span><strong x-text="money(totals.periods.{{ $period }}.gross)"></strong></div><small style="text-align:right">inkl. <span x-text="money(totals.periods.{{ $period }}.tax)"></span> Steuern</small></div>@endforeach
                            <p class="field-help" x-show="pending">Ihre Auswahl wird neu berechnet …</p>
                        </div>
                        @endif
                        @if($signature)
                            @if($signature->method==='drawn')<img class="signature-image" src="{{ $signature->drawing }}" alt="Unterschrift von {{ $signature->name }}">@else<div class="signed-name">{{ $signature->name }}</div>@endif
                            <p class="small"><strong>{{ $signature->name }}</strong> · {{ $signature->email }}</p><p class="field-help">{{ $isContract ? 'Unterzeichnet' : 'Angenommen' }} am {{ $signature->signed_at->format('d.m.Y, H:i:s') }} · Europe/Berlin</p><p class="field-help">{{ $signature->consent }}</p><div class="divider"></div><p class="field-help">Dokument-Prüfsumme</p><p class="mono muted">{{ $signature->document_hash }}</p>
                        @elseif($canSign)
                            <form class="signature-form" @submit.prevent="accept()">
                                <div class="field"><label for="sign-name">Ihr vollständiger Name</label><input id="sign-name" x-model="name" required minlength="2" maxlength="200" autocomplete="name"></div>
                                <div class="row wrap mb"><label class="row"><input type="radio" x-model="method" value="typed">Mit Namen unterschreiben</label><label class="row"><input type="radio" x-model="method" value="drawn">Unterschrift zeichnen</label></div>
                                <div x-show="method==='typed'" class="signed-name" x-text="name||'Ihre Unterschrift'"></div>
                                <div x-show="method==='drawn'"><canvas x-ref="signatureCanvas" class="signature-pad" aria-label="Unterschrift zeichnen" @pointerdown="startDraw($event)" @pointermove="draw($event)" @pointerup="endDraw()" @pointercancel="endDraw()"></canvas><button type="button" class="btn-link" style="font-size:calc(11px * var(--document-font-scale, 1));margin-top:8px" @click="clearDrawing()">Neu zeichnen</button></div>
                                <label class="consent-label"><input type="checkbox" x-model="consent" required><span>{{ $consent }}</span></label>
                                <button class="btn btn-primary" style="width:100%" :disabled="pending||selectionError||submitting||!consent"><span x-text="submitting?'Wird abgeschlossen …':@js($isContract ? 'Vertrag unterzeichnen' : 'Angebot verbindlich annehmen')"></span><i data-lucide="arrow-right"></i></button>
                                <p class="field-help" style="margin-top:13px">{{ $isContract ? 'Mit der Unterschrift werden Vertragsstand, Zeitpunkt und technische Nachweisdaten gespeichert.' : 'Mit der Annahme werden Dokumentstand, Auswahl, Zeitpunkt und technische Nachweisdaten gespeichert.' }} Sie können anschließend eine Kopie herunterladen.</p>
                            </form>
                        @elseif(!$recipient)<div class="notice info" style="margin-top:20px;margin-bottom:0">@unless($isContract)In der Vorschau können Sie Preise ausprobieren. @endunless Unterzeichnen kann ausschließlich der benannte Empfänger über seinen persönlichen Link.</div>
                        @elseif($proposal?->status==='declined')<p class="small muted">{{ $isContract ? 'Dieser Vertrag' : 'Dieses Angebot' }} wurde abgelehnt.</p>
                        @else<p class="small muted" style="margin-top:20px">Sie haben Lesezugriff. {{ $isContract ? 'Der benannte Unterzeichner kann den Vertrag unterschreiben.' : 'Die Annahme erfolgt durch den benannten Unterzeichner.' }}</p>@endif
                    </div>
                    @endif
                </div>
                @endforeach
            </section>
            @endforeach
            <div class="doc-actionbar"><span class="small muted">{{ $snapshot['number'] }}</span><div class="row wrap">
                @if($canSign)<button class="btn-link" style="font-size:11px;color:#9c8f86" @click="declineOpen=true">{{ $documentLabel }} ablehnen</button>@endif
                @if(!$isTemplatePreview && (!$recipient || $proposal->canDownloadCustomerPdf()))<a class="btn btn-sm" href="{{ $recipient?route('public.pdf',$recipient->token):route('proposals.pdf',$proposal) }}"><i data-lucide="download"></i>PDF herunterladen</a>@endif
            </div></div>
        </div><footer class="public-footer">{{ $snapshot['brand']['company'] }} · Für {{ $snapshot['customer']['company'] }}<br>@if($recipient)Beim Lesen werden Aufrufe und aktive Betrachtungszeiten erfasst.@elseIn dieser Vorschau werden keine Aufrufe erfasst.@endif</footer>
    </main>
    @if($canSign)<div class="modal-overlay" x-show="declineOpen" x-cloak @click.self="declineOpen=false"><form class="modal" @submit.prevent="decline()"><h2>{{ $documentLabel }} ablehnen?</h2><p>{{ $isContract ? 'Wenn Sie den Vertrag ablehnen, endet der Unterschriftsvorgang.' : 'Wenn Sie das Angebot ablehnen, kann es anschließend nicht mehr unterschrieben werden. Teilen Sie uns gerne mit, was wir verbessern können.' }}</p><div class="field"><label>Ihre Rückmeldung (optional)</label><textarea x-model="reason" maxlength="2000"></textarea></div><div class="row" style="justify-content:flex-end"><button type="button" class="btn" @click="declineOpen=false">Zurück</button><button class="btn btn-danger" :disabled="submitting">{{ $documentLabel }} ablehnen</button></div></form></div>@endif
</div></body></html>
