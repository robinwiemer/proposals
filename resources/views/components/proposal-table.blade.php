@props(['proposals', 'pricing'])
<div class="table-wrap">
<table>
    <thead><tr><th>DOKUMENT</th><th>STATUS</th><th>WERT · EINMALIG</th><th>VERANTWORTLICH</th><th>AKTUALISIERT</th><th></th></tr></thead>
    <tbody>
    @forelse($proposals as $proposal)
        @php($isContract = $proposal->displaysContract())
        @php($total = $isContract ? null : $pricing->calculate($proposal->publishedVersion?->snapshot['content'] ?? $proposal->content, $proposal->selections ?? [])['periods'])
        <tr>
            <td><a class="table-title" href="{{ route('proposals.show',$proposal) }}"><span class="doc-icon"><i data-lucide="file-text"></i></span><span><strong>{{ $proposal->title }}</strong><small>{{ $isContract ? 'Vertrag' : 'Proposal' }} · {{ $proposal->customer->company }} · {{ $proposal->number }}</small></span></a></td>
            <td><x-status :proposal="$proposal" /></td>
            <td class="nowrap">@if($isContract)<span class="muted">—</span>@else<strong>{{ \App\Services\Pricing::format($total['once']['gross'], $proposal->display_currency) }}</strong>@if($total['month']['gross'] || $total['year']['gross'])<small class="muted" style="display:block;font-size:9px">zzgl. wiederkehrender Leistungen</small>@endif @endif</td>
            <td><span class="row" style="gap:8px"><span class="avatar" style="height:23px;width:23px;font-size:9px">{{ mb_substr($proposal->owner->name,0,1) }}</span>{{ $proposal->owner->name }}</span></td>
            <td class="muted nowrap" style="font-size:11px">{{ $proposal->updated_at->diffForHumans() }}</td>
            <td><div class="row" style="gap:2px"><a href="{{ route('proposals.show',$proposal) }}" class="icon-btn" aria-label="Angebot öffnen"><i data-lucide="arrow-up-right"></i></a><x-proposal-delete :proposal="$proposal" :compact="true" /></div></td>
        </tr>
    @empty
        <tr><td colspan="6"><div class="empty"><i data-lucide="file-text"></i><h3>Hier beginnt Ihr nächster Auftrag.</h3><p>Erstellen Sie Ihr erstes Angebot – ganz einfach aus einer Vorlage.</p><a class="btn btn-primary" href="{{ route('proposals.create') }}"><i data-lucide="plus"></i>Angebot erstellen</a></div></td></tr>
    @endforelse
    </tbody>
</table>
</div>
