@extends('layouts.app')
@section('title','Übersicht')
@section('content')
<div class="page-heading"><div><h1>Alles im Blick.</h1><p>Ihre Angebote, Ihre Kunden und der nächste gute Abschluss.</p></div><a class="btn" href="{{ route('proposals.index') }}"><i data-lucide="file-text"></i>Alle Angebote</a></div>
<div class="welcome-banner">
    <div><div class="eyebrow text-green">GUTEN TAG, {{ mb_strtoupper(explode(' ',auth()->user()->name)[0]) }}</div><h2>Aus guten Ideen werden neue Aufträge.</h2><p>{{ $stats['drafts'] ? $stats['drafts'].' Entwürfe warten darauf, Ihren nächsten Kunden zu begeistern.' : 'Starten Sie mit einer Vorlage und machen Sie Ihr nächstes Angebot persönlich.' }}</p><a href="{{ route('proposals.create') }}" class="btn-link" style="margin-top:19px">Ein neues Angebot erstellen <i data-lucide="arrow-right" style="width:14px"></i></a></div>
    <div class="welcome-art" aria-hidden="true"><div class="art-sheet"></div><div class="art-sheet front"></div><div class="art-check"><i data-lucide="check"></i></div></div>
</div>
<div class="stats-grid">
    <div class="card stat"><div class="stat-label">Offene Angebote<i data-lucide="file-clock"></i></div><div class="stat-number">{{ $stats['open'] }}</div><div class="stat-foot">Veröffentlicht und noch gültig</div></div>
    <div class="card stat"><div class="stat-label">Offenes Volumen<i data-lucide="wallet"></i></div><div class="stat-number">{{ \App\Services\Pricing::format($stats['pipeline']) }}</div><div class="stat-foot">Einmalige Bruttobeträge · EUR</div></div>
    <div class="card stat"><div class="stat-label">Gewonnene Angebote<i data-lucide="circle-check"></i></div><div class="stat-number">{{ $stats['accepted'] }}</div><div class="stat-foot"><span class="tag">{{ \App\Services\Pricing::format($stats['won']) }}</span>einmalig · EUR</div></div>
    <div class="card stat"><div class="stat-label">Abschlussquote<i data-lucide="trending-up"></i></div><div class="stat-number">{{ $stats['rate'] }}<span style="font-size:19px;color:#9da9a1"> %</span></div><div class="stat-foot">Anteil angenommener Abschlüsse</div></div>
</div>
<div class="dashboard-grid">
    <section class="card"><div class="card-header"><div><h2>Ihre Angebote im Zeitverlauf</h2><p>Die vergangenen sechs Monate</p></div><div class="legend"><span>Veröffentlicht</span><span>Angenommen</span></div></div>
        @php($max = max(1,$months->max('published'),$months->max('accepted')))
        <div class="chart-area" role="img" aria-label="Veröffentlichte und angenommene Angebote der letzten sechs Monate">
            @foreach($months as $month)<div class="chart-month"><div class="chart-bar" title="{{ $month['published'] }} veröffentlicht" style="height:{{ max(2,$month['published']/$max*145) }}px"></div><div class="chart-bar won" title="{{ $month['accepted'] }} angenommen" style="height:{{ max(2,$month['accepted']/$max*145) }}px"></div><span class="chart-label">{{ $month['label'] }}</span></div>@endforeach
        </div>
    </section>
    <section class="card"><div class="card-header"><h2>Letzte Aktivitäten</h2><span class="badge">{{ $events->count() }} zuletzt</span></div><div class="activity">
        @forelse($events->take(4) as $event)
        <a href="{{ route('proposals.show',$event->proposal) }}" class="activity-item"><span class="activity-dot"><i data-lucide="{{ $event->type==='accepted'?'check':($event->type==='opened'?'eye':'file-text') }}"></i></span><div><p><strong>{{ $event->proposal->customer->company }}</strong></p><p class="muted">{{ $event->label }}</p><small>{{ $event->created_at->diffForHumans() }}</small></div></a>
        @empty<div class="empty" style="padding:25px 10px"><p>Hier sehen Sie, was sich bei Ihren Angeboten tut.</p></div>@endforelse
    </div></section>
</div>
<section class="card"><div class="card-header"><div><h2>Zuletzt bearbeitet</h2><p>Direkt dort weitermachen, wo Sie aufgehört haben.</p></div><a class="btn-link" href="{{ route('proposals.index') }}">Alle ansehen <i data-lucide="arrow-right" style="width:14px"></i></a></div><x-proposal-table :proposals="$recent" :pricing="$pricing" /></section>
@endsection
