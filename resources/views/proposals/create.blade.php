@extends('layouts.app')
@section('title','Neues Dokument')
@section('content')
<div class="form-narrow">
<div class="page-heading"><div><h1>Neues Dokument</h1><p>Erstellen Sie ein Proposal oder einen Vertrag für Ihren Kunden.</p></div><a class="btn" href="{{ route('proposals.index') }}">Abbrechen</a></div>
<div class="stepper"><span class="active"><b>1</b>Einrichten</span><i data-lucide="chevron-right"></i><span><b>2</b>Gestalten</span><i data-lucide="chevron-right"></i><span><b>3</b>Teilen & abschließen</span></div>
@if($customers->isEmpty())
<div class="card"><div class="empty"><i data-lucide="users"></i><h3>Legen Sie zuerst Ihren Kunden an.</h3><p>Danach können Sie Ihr erstes Angebot erstellen.</p><a class="btn btn-primary" href="{{ route('customers.create') }}">Kunden anlegen</a></div></div>
@else
<form method="post" action="{{ route('proposals.store') }}" class="card">@csrf
<div class="card-pad">
    <div class="form-grid">
        <div class="field"><label for="title">Dokumenttitel</label><input id="title" name="title" value="{{ old('title') }}" placeholder="z. B. Musikproduktion 2026" required maxlength="250"></div>
        <div class="field">
            <label for="document-type">Dokumenttyp</label>
            <select id="document-type" name="document_type" aria-describedby="document-type-help">
                <option value="">Aus Vorlage übernehmen</option>
                @foreach(\App\Models\Proposal::DOCUMENT_TYPES as $value => $label)<option value="{{ $value }}" @selected(old('document_type') === $value)>{{ $label }}</option>@endforeach
            </select>
            <p class="field-help" id="document-type-help">Bei einem leeren Dokument ist Proposal der Standard.</p>
        </div>
    </div>
    <div class="form-grid">
        <div class="field"><label for="customer">Kunde</label><select id="customer" name="customer_id" required><option value="">Kunden auswählen</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected(old('customer_id',request('customer'))==$customer->id)>{{ $customer->company }}</option>@endforeach</select><a class="btn-link" style="margin-top:9px;font-size:11px" href="{{ route('customers.create') }}">+ Neuen Kunden anlegen</a></div>
        <div class="field"><label for="expiry">Gültig bis <span class="muted">(optional)</span></label><input id="expiry" type="date" name="expires_at" min="{{ now()->addDay()->format('Y-m-d') }}" value="{{ old('expires_at') }}"></div>
    </div>
    <div class="field"><label for="currency">Währung</label><select id="currency" name="currency" style="max-width:240px">@foreach(['EUR'=>'Euro · EUR','CHF'=>'Schweizer Franken · CHF','USD'=>'US-Dollar · USD','GBP'=>'Britisches Pfund · GBP'] as $key=>$label)<option value="{{ $key }}" @selected(old('currency',$settings['currency'])===$key)>{{ $label }}</option>@endforeach</select></div>
    <div class="divider"></div><h3 style="margin-bottom:15px">Wählen Sie Ihren Ausgangspunkt</h3>
    <div class="form-grid" style="gap:12px">
        <label class="template-option"><span class="row"><input type="radio" name="template_id" value="" @checked(!old('template_id'))><strong>Leeres Dokument</strong></span></label>
        @foreach($templates as $template)<label class="template-option"><span class="row"><input type="radio" name="template_id" value="{{ $template->id }}" @checked(old('template_id')==$template->id)><span><strong>{{ $template->name }}</strong><small class="muted" style="display:block">{{ \App\Models\Proposal::DOCUMENT_TYPES[$template->document_type] }}@if($template->description) · {{ $template->description }}@endif</small></span></span></label>@endforeach
    </div>
</div>
<div class="form-actions"><button class="btn btn-primary">Dokument gestalten<i data-lucide="arrow-right"></i></button></div>
</form>
@endif
</div>
@endsection
