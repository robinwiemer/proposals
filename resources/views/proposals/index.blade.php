@extends('layouts.app')
@section('title','Angebote')
@section('content')
<div class="page-heading"><div><h1>Proposals & Verträge</h1><p>Von der ersten Idee bis zum unterschriebenen Auftrag.</p></div><a class="btn btn-primary" href="{{ route('proposals.create') }}"><i data-lucide="plus"></i>Neues Dokument</a></div>
<section class="card">
<div class="tabs">@foreach([''=>'Alle Angebote','open'=>'Offen','draft'=>'Entwürfe','accepted'=>'Angenommen','declined'=>'Abgelehnt','expired'=>'Abgelaufen','archived'=>'Archiviert'] as $key=>$label)<a class="tab {{ request('status','')===$key?'active':'' }}" href="{{ route('proposals.index',['status'=>$key]) }}">{{ $label }}</a>@endforeach</div>
<form class="toolbar" method="get"><input type="hidden" name="status" value="{{ request('status') }}"><div class="search-field"><i data-lucide="search"></i><input type="search" name="q" value="{{ request('q') }}" placeholder="Angebote oder Kunden suchen …" aria-label="Angebote suchen"></div><select name="owner" style="width:auto;max-width:230px" aria-label="Verantwortlicher"><option value="">Alle Mitarbeiter</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected(request('owner')==$user->id)>{{ $user->name }}</option>@endforeach</select><button class="btn">Filtern</button><span class="grow"></span><small class="muted">{{ $proposals->total() }} Angebote</small></form>
<x-proposal-table :proposals="$proposals" :pricing="$pricing" />
@if($proposals->hasPages())<div class="pagination-wrap">{{ $proposals->links() }}</div>@endif
</section>
@endsection
