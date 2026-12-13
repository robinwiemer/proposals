@extends('layouts.app')
@section('title','Vorlagen & Inhalte')
@section('content')
<div x-data="{createOpen:false,renameOpen:false,renameName:'',renameUrl:'',tab:'{{ request('tab') === 'snippets' ? 'snippets' : 'templates' }}'}">
<div class="page-heading"><div><h1>Gute Arbeit. Immer wieder.</h1><p>Vorlagen und Inhalte, die Ihnen den nächsten Schritt leichter machen.</p></div><button class="btn btn-primary" @click="createOpen=true"><i data-lucide="plus"></i>Neue Vorlage</button></div>
<div class="tabs" style="padding:0;margin-bottom:25px"><button class="tab" :class="{active:tab==='templates'}" @click="tab='templates'">Vorlagen · {{ $templates->count() }}</button><button class="tab" :class="{active:tab==='snippets'}" @click="tab='snippets'">Inhaltsbibliothek · {{ $snippets->count() }}</button></div>
<div class="template-grid" x-show="tab==='templates'">
@forelse($templates as $template)
@php($templateWebCover = app(\App\Services\DocumentContent::class)->coverAssetId($template->content))
<article class="card">
    <a href="{{ route('templates.preview',$template) }}" class="template-preview {{ $loop->index%3===1?'sand':($loop->index%3===2?'blue':'') }}" style="display:block;{{ ($template->content['design']??'standard')==='studio'?'background:#ffcc3e;color:#222':'' }}">
        @if(($template->content['design']??'standard')==='studio' && !empty($templateWebCover))<img class="template-studio-photo" src="{{ route('assets.show',$templateWebCover) }}" alt="">@endif
        <small>{{ \App\Models\Proposal::DOCUMENT_TYPES[$template->document_type] }} · {{ $template->category }}</small><h3>{{ $template->name }}</h3>
    </a>
    <div class="template-info">
        <h3>{{ $template->name }}</h3><p>{{ $template->description }}</p>
        <div class="row between">
            <a class="btn-link" href="{{ route('templates.edit',$template) }}">Vorlage bearbeiten<i data-lucide="arrow-right" style="width:13px"></i></a>
            <div class="row" style="gap:0">
                <button class="icon-btn" type="button" title="Vorlage umbenennen" aria-label="Vorlage umbenennen: {{ $template->name }}" data-url="{{ route('templates.rename',$template) }}" data-name="{{ $template->name }}" @click="renameUrl=$el.dataset.url;renameName=$el.dataset.name;renameOpen=true"><i data-lucide="pencil"></i></button>
                <a class="icon-btn" href="{{ route('templates.preview',$template) }}" title="Vorschau" aria-label="Vorschau: {{ $template->name }}"><i data-lucide="eye"></i></a>
                <form method="post" action="{{ route('templates.duplicate',$template) }}">@csrf<button class="icon-btn" title="Duplizieren"><i data-lucide="copy"></i></button></form>
                <form method="post" action="{{ route('templates.destroy',$template) }}" data-confirm="Diese Vorlage löschen?">@csrf @method('DELETE')<button class="icon-btn" title="Löschen"><i data-lucide="trash-2"></i></button></form>
            </div>
        </div>
    </div>
</article>
@empty<div class="card empty"><h3>Ihre erste Vorlage beginnt hier.</h3><p>Erstellen Sie ein Grundgerüst, das Sie für viele Kunden verwenden können.</p></div>@endforelse
</div>
<div x-show="tab==='snippets'" x-cloak class="card"><div class="card-header"><div><h2>Ihre Inhaltsbibliothek</h2><p>Speichern Sie Blöcke oder ganze Abschnitte direkt aus dem Editor.</p></div></div><div class="table-wrap"><table><thead><tr><th>BAUSTEIN</th><th>TYP</th><th>GESPEICHERT</th><th></th></tr></thead><tbody>@forelse($snippets as $snippet)<tr><td><strong>{{ $snippet->name }}</strong></td><td><span class="badge">{{ $snippet->kind==='section'?'Abschnitt':'Inhaltsblock' }}</span></td><td class="muted">{{ $snippet->created_at->format('d.m.Y') }}</td><td><form method="post" action="{{ route('snippets.destroy',$snippet) }}" data-confirm="Diesen Baustein aus der Bibliothek entfernen?">@csrf @method('DELETE')<button class="icon-btn" title="Entfernen"><i data-lucide="trash-2"></i></button></form></td></tr>@empty<tr><td colspan="4"><div class="empty"><i data-lucide="library"></i><h3>Einmal schreiben. Oft verwenden.</h3><p>Öffnen Sie einen Editor und speichern Sie Ihre besten Inhalte über das Bibliothek-Symbol.</p></div></td></tr>@endforelse</tbody></table></div></div>
<div class="modal-overlay" x-show="createOpen" x-cloak @click.self="createOpen=false" @keydown.escape.window="createOpen=false">
    <form class="modal" method="post" action="{{ route('templates.store') }}">
        @csrf
        <div class="row between"><h2>Neue Vorlage</h2><button type="button" class="icon-btn" @click="createOpen=false" aria-label="Schließen"><i data-lucide="x"></i></button></div>
        <div class="field"><label for="new-template-name">Name der Vorlage</label><input id="new-template-name" name="name" value="{{ old('name') }}" placeholder="z. B. Website-Projekt" maxlength="150" required></div>
        <div class="form-grid">
            <div class="field"><label for="template-document-type">Dokumenttyp</label><select id="template-document-type" name="document_type">@foreach(\App\Models\Proposal::DOCUMENT_TYPES as $value => $label)<option value="{{ $value }}" @selected(old('document_type', \App\Models\Proposal::TYPE_PROPOSAL) === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="new-template-category">Kategorie</label><select id="new-template-category" name="category">@foreach(['Projekt', 'Beratung', 'Betreuung', 'Allgemein'] as $category)<option @selected(old('category', 'Projekt') === $category)>{{ $category }}</option>@endforeach</select></div>
        </div>
        <div class="field"><label for="new-template-description">Kurzbeschreibung</label><textarea id="new-template-description" name="description" rows="2">{{ old('description') }}</textarea></div>
        <button class="btn btn-primary" style="width:100%">Vorlage gestalten<i data-lucide="arrow-right"></i></button>
    </form>
</div>
<div class="modal-overlay" x-show="renameOpen" x-cloak @click.self="renameOpen=false" @keydown.escape.window="renameOpen=false">
    <form class="modal" method="post" :action="renameUrl">
        @csrf @method('PATCH')
        <div class="row between"><h2>Vorlage umbenennen</h2><button type="button" class="icon-btn" @click="renameOpen=false" aria-label="Schließen"><i data-lucide="x"></i></button></div>
        <div class="field"><label for="template-name">Neuer Name</label><input id="template-name" name="name" x-model="renameName" maxlength="150" required autofocus></div>
        <div class="row" style="justify-content:flex-end"><button type="button" class="btn btn-ghost" @click="renameOpen=false">Abbrechen</button><button class="btn btn-primary">Speichern</button></div>
    </form>
</div>
</div>
@endsection
