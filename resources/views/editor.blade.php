@extends('layouts.app')
@section('title',$kind==='proposal'?'Angebot gestalten':'Vorlage gestalten')
@section('content')
@php
$editorConfig = [
    'kind'=>$kind,'content'=>$record->content,'revision'=>$record->revision,
    'meta'=>$kind==='proposal'?['title'=>$record->title,'currency'=>$record->currency,'user_id'=>$record->user_id,'expires_at'=>$record->expires_at?->format('Y-m-d')??'']:['name'=>$record->name,'category'=>$record->category,'description'=>$record->description??''],
    'saveUrl'=>$kind==='proposal'?route('proposals.update',$record):route('templates.update',$record),
    'backUrl'=>$kind==='proposal'?route('proposals.show',$record):route('templates.index'),
    'previewUrl'=>$kind==='proposal'?route('proposals.preview',$record):route('templates.preview',$record),
    'snippetUrl'=>route('snippets.store'),'products'=>$products,'snippets'=>$snippets,
    'defaultTax'=>\App\Models\Setting::current()['tax_rate'],
    'defaultCurrency'=>\App\Models\Setting::current()['currency'],
];
@endphp
<script type="application/json" id="editor-config">@json($editorConfig)</script>
<div class="editor-layout" x-data="proposalEditor">
<header class="editor-toolbar">
    <div class="row grow"><button class="icon-btn" @click="navigate(backUrl)" aria-label="Editor verlassen"><i data-lucide="arrow-left"></i></button><div class="grow">
        @if($kind==='proposal')<input class="editor-title" aria-label="Angebotstitel" x-model="meta.title" @input="changed()" maxlength="250">@else<input class="editor-title" aria-label="Vorlagenname" x-model="meta.name" @input="changed()" maxlength="150">@endif
        <div class="save-state" :class="{'text-danger':error||conflict}"><span x-text="statusText"></span></div>
    </div></div>
    <div class="row" style="gap:8px"><button class="btn btn-sm" @click="inspector='document'">Dokument</button><button class="btn btn-sm" @click="save()" :disabled="saving||conflict"><i data-lucide="save"></i>Speichern</button><button class="btn btn-sm" @click="preview()" :disabled="saving||conflict"><i data-lucide="eye"></i>Vorschau</button><button class="btn btn-primary btn-sm" @click="navigate(backUrl)" :disabled="saving||conflict">{{ $kind==='proposal'?'Weiter zum Teilen':'Fertig' }}<i data-lucide="arrow-right"></i></button></div>
</header>
<aside class="editor-nav">
    <div class="eyebrow">DOKUMENTSTRUKTUR</div>
    <button class="section-link" :class="{selected:inspector==='cover'}" @click="activeSection=0;inspector='cover';activeBlockId=null"><i data-lucide="image"></i>Titelbild</button>
    <div class="section-list" x-ref="sectionList">
        <template x-for="(s,index) in content.sections" :key="s.id"><div class="section-link" :class="{selected:activeSection===index && inspector!=='cover'}" @click="selectSection(index)"><span class="handle" aria-label="Abschnitt verschieben">⠿</span><span x-text="s.title" style="overflow:hidden;text-overflow:ellipsis"></span></div></template>
    </div>
    <button class="btn btn-sm" style="margin:12px 5px" @click="addSection()"><i data-lucide="plus"></i>Abschnitt</button>
    <div class="divider"></div><button class="btn-link" style="font-size:11px;padding:0 8px" @click="libraryOpen=true"><i data-lucide="library"></i>Inhaltsbibliothek</button>
</aside>
<main class="editor-canvas">
    <div class="notice error" x-show="error" x-cloak role="alert"><span x-text="error"></span><button x-show="conflict" type="button" class="btn btn-sm" style="margin:10px" @click="if(confirm('Nicht gespeicherte Änderungen werden verworfen. Aktuellen Stand laden?')){dirty=false;location.reload()}">Aktuellen Stand laden</button></div>
    <div class="editor-paper" :class="{'design-studio':content.design==='studio'}">
        <div class="document-cover" x-show="activeSection===0" :style="coverStyle()" @click="inspector='cover';activeBlockId=null" style="cursor:pointer"><template x-if="content.design==='studio' && content.cover.asset_id"><img class="studio-cover-art" :src="imageUrl(content.cover.asset_id)" alt=""></template><template x-if="content.cover.logo_asset_id"><img class="studio-cover-logo" :src="imageUrl(content.cover.logo_asset_id)" alt="Logo"></template><span class="cover-kicker" x-show="content.design!=='studio'">IHR PERSÖNLICHES ANGEBOT</span><div><h1 x-text="content.cover.title"></h1><p x-text="content.cover.subtitle"></p></div><small x-show="content.design!=='studio'">GEMEINSAM DEN NÄCHSTEN SCHRITT GEHEN.</small></div>
        <div style="padding:24px 36px 0;display:flex;justify-content:space-between;align-items:center"><span class="eyebrow muted" style="font-size:9px" x-text="section.title"></span><button class="icon-btn" title="Abschnitt in Bibliothek speichern" @click="openSaveLibrary('section')"><i data-lucide="library"></i></button></div>
        <div x-ref="blocks">
        <template x-for="block in section.blocks" :key="block.id">
            <div class="editor-block" :class="[{selected:activeBlockId===block.id},'block-layout-'+(block.layout||'default')]" @click="selectBlock(block)" :style="{backgroundColor:block.color||'#ffffff','--block-ink':block.text_color||'',color:block.text_color||''}">
                <div class="block-actions"><button class="icon-btn block-handle" title="Block verschieben" style="cursor:grab">⠿</button><button class="icon-btn" @click.stop="openSaveLibrary('block',block)" title="In Bibliothek speichern"><i data-lucide="library"></i></button><button class="icon-btn" @click.stop="duplicateBlock(block)" title="Duplizieren"><i data-lucide="copy"></i></button><button class="icon-btn" @click.stop="removeBlock(block)" title="Löschen"><i data-lucide="trash-2"></i></button></div>
                <template x-if="block.type==='text'||block.type==='split'">
                    <div :class="{'split-block':block.type==='split'}">
                        <div x-data="richEditor(block,()=>changed())"><div class="rich-toolbar"><button @click.stop="command('h2')" title="Überschrift">H2</button><button @click.stop="command('h3')" title="Unterüberschrift">H3</button><button @click.stop="command('bold')" title="Fett"><b>B</b></button><button @click.stop="command('italic')" title="Kursiv"><em>I</em></button><button @click.stop="command('bullet')" title="Aufzählung">• Liste</button><button @click.stop="command('ordered')" title="Nummerierte Liste">1.</button><button @click.stop="command('quote')" title="Zitat">„ “</button><button @click.stop="command('link')" title="Link">Link</button><button @click.stop="command('undo')" title="Rückgängig">↶</button><button @click.stop="command('redo')" title="Wiederholen">↷</button></div><div x-ref="text" class="rich-content"></div></div>
                        <template x-if="block.type==='split'"><div><template x-if="block.asset_id"><img :src="imageUrl(block.asset_id)" class="block-image" :alt="block.caption||'Angebotsbild'"></template><div x-show="!block.asset_id" class="media-placeholder">Bild in den Einstellungen auswählen</div></div></template>
                    </div>
                </template>
                <template x-if="block.type==='image'"><figure><template x-if="block.asset_id"><img :src="imageUrl(block.asset_id)" class="block-image" :alt="block.caption||'Angebotsbild'"></template><div x-show="!block.asset_id" class="media-placeholder">Ein Bild sagt mehr.<br>Wählen Sie rechts Ihr Bild aus.</div><figcaption class="small muted" style="text-align:center;margin-top:10px" x-text="block.caption"></figcaption></figure></template>
                <template x-if="block.type==='video'"><div><template x-if="videoEmbed(block.video_url)"><iframe :src="videoEmbed(block.video_url)" class="video-frame" loading="lazy" title="Video-Vorschau" allowfullscreen></iframe></template><div class="media-placeholder" x-show="!videoEmbed(block.video_url)">YouTube- oder Vimeo-Link in den Einstellungen einfügen.</div></div></template>
                <template x-if="block.type==='pricing'"><div><h2 style="font-size:24px;margin-bottom:22px" x-text="block.title"></h2><div class="table-wrap"><table class="pricing-table"><thead><tr><th>LEISTUNG</th><th>MENGE</th><th>NETTO</th></tr></thead><tbody><template x-for="item in block.items" :key="item.id"><tr><td><strong x-text="item.name"></strong><span class="price-description" x-text="item.description"></span><small class="muted" x-text="item.kind==='optional'?'Optional':item.kind==='choice'?'Paketauswahl':''"></small></td><td x-text="item.quantity"></td><td class="nowrap"><span x-text="money(itemValue(item))"></span><small class="price-description" x-text="item.billing==='month'?'pro Monat':item.billing==='year'?'pro Jahr':''"></small></td></tr></template></tbody></table></div><div x-show="!block.items.length" class="media-placeholder" @click="selectBlock(block)">Klicken Sie hier, um Leistungen einzufügen.</div>@include('editor-pricing-totals')<p class="field-help" style="margin-top:15px">Summen der festen und vorausgewählten Leistungen.</p></div></template>
                <template x-if="block.type==='signature'"><div class="signature-box"><h2 x-text="block.title"></h2><div x-data="richEditor(block,()=>changed())"><div class="rich-toolbar"><button @click.stop="command('bold')" title="Fett"><b>B</b></button><button @click.stop="command('italic')" title="Kursiv"><em>I</em></button><button @click.stop="command('bullet')" title="Aufzählung">• Liste</button><button @click.stop="command('link')" title="Link">Link</button></div><div x-ref="text" class="rich-content"></div></div><div style="border-bottom:1px solid #b7cbbd;height:60px;margin:15px 0 8px"></div><p class="small muted">Name und Unterschrift Ihres Kunden</p><span class="btn btn-primary" style="margin-top:17px;pointer-events:none">Angebot annehmen</span></div></template>
            </div>
        </template>
        </div>
        <div class="editor-add"><button @click="addBlock('text')">+ Text</button><button @click="addBlock('image')">+ Bild</button><button @click="addBlock('split')">+ Text & Bild</button><button @click="addBlock('video')">+ Video</button><button @click="addBlock('pricing')">+ Preise</button><button @click="addBlock('signature')">+ Unterschrift</button><button @click="libraryOpen=true">Bibliothek</button></div>
    </div>
</main>
<aside class="editor-inspector">
<div x-show="inspector==='cover'">
    <h3>Titelbild gestalten</h3><div class="field"><label>Überschrift</label><textarea x-model="content.cover.title" @input="changed()" rows="3" maxlength="250"></textarea></div><div class="field"><label>Untertitel</label><textarea x-model="content.cover.subtitle" @input="changed()" rows="2" maxlength="600"></textarea></div><div class="field"><label>Hintergrundfarbe</label><input type="color" x-model="content.cover.color" @input="changed()"></div>
    <div class="field"><label>Hintergrundbild</label><label class="file-button"><span x-text="uploading?'Wird hochgeladen …':'Bild auswählen'"></span><input type="file" accept="image/png,image/jpeg,image/webp" @change="upload($event,content.cover)"></label><button class="btn-link" style="font-size:10px;margin-top:10px" x-show="content.cover.asset_id" @click="content.cover.asset_id=null;changed()">Bild entfernen</button></div>
    <div class="field"><label>Logo auf dem Titelblatt</label><label class="file-button">Logo auswählen<input type="file" accept="image/png,image/jpeg,image/webp" @change="upload($event,content.cover,'logo_asset_id')"></label><template x-if="content.cover.logo_asset_id"><img :src="imageUrl(content.cover.logo_asset_id)" class="image-preview" alt="Logo"></template><button class="btn-link" x-show="content.cover.logo_asset_id" @click="content.cover.logo_asset_id=null;changed()">Logo entfernen</button></div>
    <div class="notice info small">Platzhalter werden beim Anzeigen eines Angebots durch Kundendaten ersetzt.</div><div class="mono muted">@{{kunde}}<br>@{{kontakt}}<br>@{{angebot}}<br>@{{absender}}</div>
</div>
<div x-show="inspector==='document'">
    <h3>Dokumenteinstellungen</h3><div class="field"><label>Design</label><select :value="content.design||'standard'" @change="content.design=$event.target.value;changed()"><option value="standard">Standard</option><option value="studio">Studio · Gelb & Anthrazit</option></select></div>
    @if($kind==='proposal')
    <div class="field"><label>Währung</label><select x-model="meta.currency" @change="changed()"><option>EUR</option><option>CHF</option><option>USD</option><option>GBP</option></select></div><div class="field"><label>Gültig bis</label><input type="date" x-model="meta.expires_at" @change="changed()"></div><div class="field"><label>Verantwortlich</label><select x-model.number="meta.user_id" @change="changed()">@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></div>
    @else
    <div class="field"><label>Kategorie</label><input x-model="meta.category" @input="changed()"></div><div class="field"><label>Beschreibung</label><textarea x-model="meta.description" @input="changed()"></textarea></div>
    @endif
    <div class="field-help"><span x-text="content.sections.length"></span> Abschnitte · <span x-text="totalBlocks"></span> Inhaltsblöcke</div>
</div>
<div x-show="inspector==='section'"><h3>Abschnitt</h3><div class="field"><label>Name in der Navigation</label><input x-model="section.title" @input="changed()" maxlength="120"></div><button class="btn btn-sm" @click="openSaveLibrary('section')">In Bibliothek speichern</button><div class="divider"></div><button class="btn-link text-danger" @click="deleteSection()">Abschnitt löschen</button></div>
<template x-if="inspector==='block'&&selectedBlock">
<div><h3 x-text="blockLabel(selectedBlock.type)+' bearbeiten'"></h3>
    <div class="field"><label>Hintergrundfarbe</label><input type="color" :value="selectedBlock.color||'#ffffff'" @input="selectedBlock.color=$event.target.value;changed()"></div>
    <div class="field"><label>Textfarbe</label><input type="color" :value="selectedBlock.text_color||'#333333'" @input="selectedBlock.text_color=$event.target.value;changed()"></div>
    <div class="field"><label>Blocklayout</label><select :value="selectedBlock.layout||'default'" @change="selectedBlock.layout=$event.target.value;changed()"><option value="default">Standard</option><option value="band">Titelband</option><option value="panel">Textfläche</option><option value="full-bleed">Bild ohne Rand</option></select></div>
    <template x-if="['pricing','signature'].includes(selectedBlock.type)"><div class="field"><label>Überschrift</label><input x-model="selectedBlock.title" @input="changed()" maxlength="250"></div></template>
    <template x-if="['image','split'].includes(selectedBlock.type)"><div><div class="field"><label>Bild</label><label class="file-button"><span x-text="uploading?'Wird hochgeladen …':'Bild auswählen'"></span><input type="file" accept="image/png,image/jpeg,image/webp" @change="upload($event,selectedBlock)"></label><template x-if="selectedBlock.asset_id"><img :src="imageUrl(selectedBlock.asset_id)" class="image-preview" alt="Ausgewähltes Bild"></template></div><div class="field"><label>Bildbeschreibung</label><input x-model="selectedBlock.caption" @input="changed()" maxlength="600"></div></div></template>
    <template x-if="selectedBlock.type==='video'"><div class="field"><label>YouTube- oder Vimeo-Link</label><input type="url" x-model="selectedBlock.video_url" @input="changed()" placeholder="https://www.youtube.com/watch?v=…"></div></template>
    <template x-if="selectedBlock.type==='text'||selectedBlock.type==='split'"><p class="field-help">Bearbeiten Sie den Text direkt im Dokument. Über die Werkzeugleiste formatieren Sie Überschriften, Listen und Links.</p></template>
    <template x-if="selectedBlock.type==='signature'"><p class="field-help">Der Kunde kann seinen Namen eingeben oder seine Unterschrift zeichnen. Zustimmung, Dokumentstand und Preise werden bei Annahme gemeinsam gespeichert.</p></template>
    <template x-if="selectedBlock.type==='pricing'"><div>
        <div class="field"><label class="row"><input type="checkbox" x-model="selectedBlock.required_choice" @change="changed()">Paketauswahl verpflichtend</label></div>
        <div class="row wrap mb" style="gap:6px"><button class="btn btn-sm" @click="productOpen=true">Aus Katalog</button><button class="btn btn-sm" @click="addItem()">+ Position</button></div>
        <template x-for="(item,index) in selectedBlock.items" :key="item.id"><div class="price-item-settings">
            <div class="row between" style="margin-bottom:12px"><strong class="small" x-text="'Position '+(index+1)"></strong><div><button class="icon-btn" style="width:20px" @click="moveItem(index,-1)" title="Nach oben">↑</button><button class="icon-btn" style="width:20px" @click="moveItem(index,1)" title="Nach unten">↓</button><button class="icon-btn" style="width:20px" @click="removeItem(index)" title="Entfernen">×</button></div></div>
            <div class="field"><label>Bezeichnung</label><input x-model="item.name" @input="changed()"></div><div class="field"><label>Beschreibung</label><textarea x-model="item.description" @input="changed()" rows="2"></textarea></div>
            <div class="form-grid"><div class="field"><label>Einzelpreis netto</label><input type="number" step=".01" min="0" x-model="item.unit_price" @input="changed()"></div><div class="field"><label>Menge</label><input type="number" step=".001" min=".001" x-model="item.quantity" @input="changed()"></div></div>
            <div class="form-grid"><div class="field"><label>Steuer %</label><input type="number" step=".01" min="0" max="100" x-model="item.tax_rate" @input="changed()"></div><div class="field"><label>Abrechnung</label><select x-model="item.billing" @change="changed()"><option value="once">Einmalig</option><option value="month">Monatlich</option><option value="year">Jährlich</option></select></div></div>
            <div class="field"><label>Art der Position</label><select x-model="item.kind" @change="item.selected=false;changed()"><option value="fixed">Feste Leistung</option><option value="optional">Optionale Leistung</option><option value="choice">Alternatives Paket</option></select></div>
            <div class="form-grid"><div class="field"><label>Rabatt</label><input type="number" min="0" step=".01" x-model="item.discount_value" @input="changed()"></div><div class="field"><label>Rabattart</label><select x-model="item.discount_type" @change="changed()"><option value="percent">Prozent</option><option value="fixed">Festbetrag netto</option></select></div></div>
            <label class="row"><input type="checkbox" x-model="item.editable_quantity" @change="changed()">Kunde darf Menge ändern</label><label class="row" x-show="item.kind!=='fixed'"><input type="checkbox" x-model="item.selected" @change="changed()">Vorausgewählt</label>
        </div></template>
    </div></template>
</div>
</template>
</aside>
<div class="modal-overlay" x-show="libraryOpen" x-cloak @click.self="libraryOpen=false" @keydown.escape.window="libraryOpen=false"><div class="modal"><div class="row between mb"><h2>Inhaltsbibliothek</h2><button class="icon-btn" @click="libraryOpen=false" aria-label="Schließen"><i data-lucide="x"></i></button></div><p>Einfügen erstellt eine unabhängige Kopie des Inhalts.</p><template x-for="snippet in snippets" :key="snippet.id"><button class="template-option row between" style="width:100%;margin-bottom:10px" @click="insertSnippet(snippet)"><span x-text="snippet.name"></span><span class="badge" x-text="snippet.kind==='section'?'Abschnitt':'Block'"></span></button></template><div class="empty" x-show="!snippets.length">Noch keine Inhalte gespeichert. Speichern Sie einen Block über das Bibliothek-Symbol im Editor.</div></div></div>
<div class="modal-overlay" x-show="saveLibraryOpen" x-cloak @click.self="saveLibraryOpen=false"><form class="modal" @submit.prevent="saveLibrary()"><h2>Inhalt wiederverwenden</h2><div class="field"><label>Name in der Bibliothek</label><input x-model="libraryName" required maxlength="150"></div><div class="row" style="justify-content:flex-end"><button type="button" class="btn" @click="saveLibraryOpen=false">Abbrechen</button><button class="btn btn-primary">Speichern</button></div></form></div>
<div class="modal-overlay" x-show="productOpen" x-cloak @click.self="productOpen=false"><div class="modal"><div class="row between mb"><h2>Leistung einfügen</h2><button class="icon-btn" @click="productOpen=false" aria-label="Schließen"><i data-lucide="x"></i></button></div><template x-for="product in products" :key="product.id"><button class="template-option row between" style="width:100%;margin-bottom:10px" @click="addItem(product)"><span x-text="product.name"></span><span class="small muted" x-text="money(Number(product.unit_price))"></span></button></template><div x-show="!products.length" class="empty">Der Katalog ist noch leer. Sie können auch eine eigene Position hinzufügen.</div></div></div>
</div>
@endsection
