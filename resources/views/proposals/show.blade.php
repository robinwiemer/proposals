@extends('layouts.app')
@section('title',$proposal->displaysContract()?'Vertragsdetails':'Angebotsdetails')
@section('content')
@php
$hasDraftChanges = $proposal->published_version_id && $proposal->published_revision !== $proposal->revision && $proposal->editable();
@endphp
<div class="page-heading"><div><div class="row" style="margin-bottom:12px"><a class="btn-link" href="{{ route('proposals.index') }}"><i data-lucide="arrow-left" style="width:13px"></i>Alle Angebote</a><x-status :proposal="$proposal" /></div><h1>{{ $proposal->title }}</h1><div class="detail-meta"><span><i data-lucide="building-2"></i>{{ $proposal->customer->company }}</span><span>{{ $proposal->number }}</span><span>{{ $proposal->displaysContract() ? 'Vertrag' : 'Proposal' }}</span><span><i data-lucide="user"></i>{{ $proposal->owner->name }}</span></div></div><div class="row">
@if($proposal->editable())<a class="btn btn-primary" href="{{ route('proposals.edit',$proposal) }}"><i data-lucide="pencil"></i>Bearbeiten</a>@endif
@if($hasDraftChanges)<a class="btn" href="{{ route('proposals.preview',$proposal) }}" target="_blank"><i data-lucide="eye"></i>Entwurf in Vorschau</a>@endif
<a class="btn" href="{{ route('proposals.preview',[$proposal,'published'=>1]) }}" target="_blank"><i data-lucide="eye"></i>{{ $hasDraftChanges?'Veröffentlichte Vorschau':'Vorschau' }}</a>
</div></div>
@if($hasDraftChanges)<div class="notice info">Es gibt Änderungen im Entwurf. Ihre Kunden sehen weiterhin den zuletzt veröffentlichten Stand.</div>@endif
@if(in_array(config('mail.default'),['log','array']))<div class="notice info"><strong>Lokaler Testbetrieb:</strong> E-Mails werden protokolliert. Für externen Versand muss SMTP konfiguriert sein. Lokale Angebotslinks funktionieren auf diesem Rechner.</div>@endif
<div class="two-col">
<div class="stack">
    <section class="card"><div class="card-header"><h2>Dokument & Veröffentlichung</h2>@if($proposal->publishedVersion)<span class="badge">Version {{ $proposal->publishedVersion->number }}</span>@endif</div><div class="card-pad">
        <div class="row wrap" style="margin-bottom:20px">
            @if($proposal->editable())<form method="post" action="{{ route('proposals.publish',$proposal) }}">@csrf<input type="hidden" name="revision" value="{{ $proposal->revision }}"><button class="btn btn-primary"><i data-lucide="check"></i>{{ $proposal->published_version_id ? 'Aktualisierung veröffentlichen' : ($proposal->isContract() ? 'Vertrag veröffentlichen' : 'Angebot veröffentlichen') }}</button></form>@endif
            <a class="btn" href="{{ route('proposals.pdf',$proposal) }}"><i data-lucide="download"></i>PDF herunterladen</a>
            <form method="post" action="{{ route('proposals.duplicate',$proposal) }}">@csrf<button class="btn"><i data-lucide="copy"></i>Duplizieren</button></form>
        </div>
        <div class="summary-row"><span class="muted">Erstellt</span><span>{{ $proposal->created_at->format('d.m.Y') }}</span></div>
        <div class="summary-row"><span class="muted">Zuletzt veröffentlicht</span><span>{{ $proposal->published_at?->format('d.m.Y · H:i') ?? 'Noch nicht veröffentlicht' }}</span></div>
        <div class="summary-row"><span class="muted">Gültigkeit</span><span>{{ $proposal->expires_at?->format('d.m.Y') ?? 'Ohne Ablaufdatum' }}</span></div>
        @if($proposal->signature)<div class="summary-row"><span class="muted">Unterschrieben von</span><strong>{{ $proposal->signature->name }} · {{ $proposal->signature->signed_at->format('d.m.Y H:i') }}</strong></div><div class="notice mt" style="margin-bottom:0">{{ $proposal->displaysContract() ? 'Dieser Vertrag wurde unterzeichnet. Der Vertragsstand ist dauerhaft an die Unterschrift gebunden.' : 'Dieses Angebot ist abgeschlossen. Inhalte, Auswahl und Preise sind dauerhaft an die Unterschrift gebunden.' }}</div>@endif
    </div></section>
    <section class="card"><div class="card-header"><div><h2>Empfänger & persönliche Links</h2><p>Ein Unterzeichner, weitere Empfänger mit Lesezugriff.</p></div></div>
        @forelse($proposal->recipients as $recipient)
        <div class="recipient"><div class="row"><span class="avatar">{{ mb_substr($recipient->name,0,1) }}</span><div class="grow"><strong style="font-size:12px">{{ $recipient->name }}</strong><p class="muted small">{{ $recipient->email }}</p></div><span class="badge">{{ $recipient->revoked_at?'Widerrufen':($recipient->is_signer?'Unterzeichner':'Leser') }}</span></div>
            @if(!$recipient->revoked_at && $proposal->published_version_id)
            <div class="row"><input class="link-input" readonly aria-label="Persönlicher Angebotslink" value="{{ $recipient->link() }}"><button type="button" class="icon-btn" data-copy="{{ $recipient->link() }}" title="Link kopieren"><i data-lucide="copy"></i></button></div>
            <div class="row between" style="margin-top:12px"><small class="muted">{{ $recipient->opened_at ? 'Erstmals geöffnet: '.$recipient->opened_at->format('d.m.Y H:i') : 'Noch nicht geöffnet' }}</small><form method="post" action="{{ route('proposals.revoke',[$proposal,$recipient->id]) }}" data-confirm="Diesen Empfängerlink unwiderruflich deaktivieren?">@csrf @method('DELETE')<button class="btn-link text-danger" style="font-size:10px">Link widerrufen</button></form></div>
            @elseif(!$proposal->published_version_id)<p class="small muted" style="margin-top:10px">Der Link wird nach der Veröffentlichung verfügbar.</p>@endif
        </div>
        @empty<div class="card-pad muted small">Noch keine Empfänger. Fügen Sie zuerst den Unterzeichner hinzu.</div>@endforelse
        @if($proposal->editable())
        <details class="card-pad" style="border-top:1px solid var(--line)"><summary class="btn-link"><i data-lucide="plus"></i>Empfänger hinzufügen</summary>
            <form action="{{ route('proposals.recipient',$proposal) }}" method="post" class="mt">@csrf<div class="form-grid"><div class="field"><label>Name</label><input name="name" required value="{{ old('name',$proposal->recipients->isEmpty()?$proposal->customer->contacts->first()?->name:'') }}"></div><div class="field"><label>E-Mail-Adresse</label><input name="email" type="email" required value="{{ old('email',$proposal->recipients->isEmpty()?$proposal->customer->contacts->first()?->email:'') }}"></div></div><div class="row between"><select name="is_signer" style="max-width:250px"><option value="1">Darf unterschreiben</option><option value="0">Darf nur lesen</option></select><button class="btn btn-primary">Hinzufügen</button></div></form>
        </details>@endif
    </section>
    @if($proposal->published_version_id && $proposal->status==='open' && !$proposal->isExpired() && !$proposal->archived_at)
    @php
    $mailSettings = \App\Models\Setting::current();
    $mailSubject = $proposal->displaysContract() ? 'Ihr Vertrag: {{angebot}}' : $mailSettings['email_subject'];
    $mailMessage = $proposal->displaysContract() ? \App\Models\Setting::CONTRACT_EMAIL_MESSAGE : $mailSettings['email_message'];
    @endphp
    <section class="card"><div class="card-header"><h2>{{ $proposal->displaysContract() ? 'Vertrag' : 'Angebot' }} per E-Mail teilen</h2><i data-lucide="send" class="muted"></i></div>
        <form method="post" action="{{ route('proposals.send',$proposal) }}" x-data="{sending:false}" @submit="sending=true">@csrf<div class="card-pad">
            <div class="field"><label>Empfänger</label><select name="recipient_id" required><option value="">Empfänger auswählen</option>@foreach($proposal->recipients->whereNull('revoked_at') as $recipient)<option value="{{ $recipient->id }}" @selected((int) old('recipient_id') === $recipient->id)>{{ $recipient->name }} · {{ $recipient->email }}</option>@endforeach</select></div>
            <div class="field"><label>Betreff</label><input name="subject" value="{{ old('subject', $mailSubject) }}" required maxlength="200"></div>
            <div class="field"><label>Persönliche Nachricht</label><textarea name="message" rows="6" required>{{ old('message', $mailMessage) }}</textarea><p class="field-help">Platzhalter: @{{kontakt}}, @{{kunde}}, @{{angebot}}, @{{absender}}. Der persönliche Link wird automatisch ergänzt.</p></div>
        </div><div class="form-actions"><button class="btn btn-primary" :disabled="sending"><i data-lucide="send"></i>{{ in_array(config('mail.default'),['log','array'])?'Testversand starten':'E-Mail versenden' }}</button></div></form>
    </section>@endif
    <section class="card"><div class="card-header"><h2>Aktivitätsverlauf</h2><i data-lucide="activity" class="muted"></i></div><div class="timeline">
        @forelse($events as $event)<div class="timeline-entry"><div class="activity-dot"><i data-lucide="{{ $event->type==='accepted'?'check':($event->type==='opened'?'eye':'clock') }}"></i></div><div><h4>{{ $event->label }}</h4><p>{{ $event->recipient?->name ?? $event->data['name'] ?? 'Team' }} · {{ $event->created_at->format('d.m.Y · H:i') }}</p>@if(isset($event->data['title']))<p>{{ $event->data['title'] }} · {{ $event->data['seconds'] ?? 0 }} Sek.</p>@endif @if(!empty($event->data['reason']))<p>{{ $event->data['reason'] }}</p>@endif</div></div>@empty<p class="small muted">Noch keine Aktivitäten.</p>@endforelse
    </div>@if($events->hasPages())<div class="pagination-wrap">{{ $events->links() }}</div>@endif</section>
</div>
<aside class="stack" style="align-content:start">
    @if(!$proposal->displaysContract())
    <section class="card"><div class="card-header"><h2>Angebotswert</h2></div><div class="card-pad">@foreach(['once'=>'Einmalig','month'=>'Monatlich','year'=>'Jährlich'] as $key=>$label)@if($totals['periods'][$key]['gross'] || $key==='once')<div class="pricing-period"><span class="muted small">{{ $label }}</span><div style="font-size:25px;font-weight:600;margin:7px 0">{{ \App\Services\Pricing::format($totals['periods'][$key]['gross'],$proposal->display_currency) }}</div><small>inkl. {{ \App\Services\Pricing::format($totals['periods'][$key]['tax'],$proposal->display_currency) }} Steuern</small></div>@endif @endforeach<p class="field-help" style="margin-top:14px">Basierend auf dem veröffentlichten Stand und der aktuellen Auswahl des Unterzeichners.</p></div></section>
    @endif
    @if($proposal->canSetContractValue())
    <section class="card">
        <div class="card-header"><h2>Interner Vertragswert</h2></div>
        <form method="post" action="{{ route('proposals.contract-value', $proposal) }}">
            @csrf
            @method('PATCH')
            @php
            $savedValue = $proposal->contract_value_eur_cents;
            $contractValue = old('contract_value', $savedValue === null ? '' : number_format($savedValue / 100, 2, ',', '.'));
            @endphp
            <div class="card-pad">
                <div class="field">
                    <label for="contract-value">Einmaliger Wert in EUR</label>
                    <input id="contract-value" name="contract_value" type="text" inputmode="decimal" maxlength="13"
                        value="{{ is_string($contractValue) ? $contractValue : '' }}" placeholder="0,00" aria-describedby="contract-value-help">
                    <p class="field-help" id="contract-value-help">Nur intern sichtbar und Teil der Statistik.</p>
                </div>
                <button class="btn" type="submit">Wert speichern</button>
            </div>
        </form>
    </section>
    @endif
    <section class="card"><div class="card-header"><h2>Gelesene Abschnitte</h2></div><div class="card-pad">@forelse($tracking as $title=>$seconds)<div class="summary-row"><span>{{ $title }}</span><strong>{{ intdiv($seconds,60) }}:{{ str_pad($seconds%60,2,'0',STR_PAD_LEFT) }}</strong></div>@empty<p class="small muted">Sobald Ihr Kunde das Angebot liest, erscheinen hier die betrachteten Abschnitte.</p>@endforelse<p class="field-help mt">Aktive Betrachtungsdauer als Näherungswert. Interne Vorschauen zählen nicht mit.</p></div></section>
    @if($proposal->deliveries->isNotEmpty())
    @php
    $deliveryStatuses = ['queued' => 'Früher eingereiht', 'pending' => 'Wird vorbereitet', 'sending' => 'Wird versendet',
        'logged' => 'Lokal protokolliert', 'sent' => 'Versendet', 'failed' => 'Fehlgeschlagen', 'cancelled' => 'Abgebrochen'];
    @endphp
    <section class="card">
        <div class="card-header"><h2>E-Mail-Versand</h2></div>
        <div class="card-pad">
            @foreach($proposal->deliveries->sortByDesc('id')->take(8) as $delivery)
                <div style="padding:10px 0;border-bottom:1px solid var(--line)">
                    <div class="row between wrap">
                        <strong class="small">{{ $delivery->recipient->name }}</strong>
                        <span class="badge {{ match ($delivery->status) { 'sent' => 'badge-accepted', 'failed' => 'badge-declined', default => '' } }}">
                            {{ $deliveryStatuses[$delivery->status] ?? $delivery->status }}
                        </span>
                    </div>
                    @if($delivery->sent_at)
                        <time class="field-help" datetime="{{ $delivery->sent_at->toIso8601String() }}">{{ $delivery->sent_at->format('d.m.Y · H:i') }} Uhr</time>
                    @endif
                    @if($delivery->error)<p class="field-help">{{ $delivery->error }}</p>@endif
                </div>
            @endforeach
        </div>
    </section>
    @endif
    <form method="post" action="{{ route('proposals.archive',$proposal) }}" data-confirm="{{ $proposal->archived_at?'Das Angebot wiederherstellen?':'Das Angebot archivieren? Empfängerlinks sind dann nicht mehr erreichbar.' }}">@csrf<button class="btn" style="width:100%"><i data-lucide="archive"></i>{{ $proposal->archived_at?'Aus Archiv wiederherstellen':'Angebot archivieren' }}</button></form>
    <x-proposal-delete :proposal="$proposal" />
</aside>
</div>
@endsection
