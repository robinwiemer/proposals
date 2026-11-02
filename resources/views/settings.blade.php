@extends('layouts.app')
@section('title','Einstellungen')
@section('content')
<div class="form-narrow"><div class="page-heading"><div><h1>Ganz Ihre Marke.</h1><p>Die Grundlage für Angebote, die sich nach Ihrem Unternehmen anfühlen.</p></div></div>
<form method="post" action="{{ route('settings.update') }}" class="stack" x-data="brandForm(@js(old('logo',$settings['logo'])), @js(old('color',$settings['color'])), @js(old('menu_logo',$settings['menu_logo'])))" @submit="if (busy || menuBusy) $event.preventDefault()">@csrf @method('PUT')
<section class="card"><div class="card-header"><h2>Unternehmen & Erscheinungsbild</h2></div><div class="card-pad">
<div class="field"><label for="company">Unternehmensname</label><input id="company" name="company" value="{{ old('company',$settings['company']) }}" required></div>
<div class="form-grid"><div class="field"><label>Logo</label><input type="hidden" name="logo" :value="logo || ''"><template x-if="logo"><img class="image-preview" :src="'/bilder/'+logo" alt="Unternehmenslogo"></template><label class="file-button"><span x-text="busy?'Wird hochgeladen …':'Logo hochladen · PNG, JPG oder WebP'"></span><input type="file" accept="image/png,image/jpeg,image/webp" @change="upload($event)"></label><button type="button" x-show="logo" class="btn-link" style="margin-top:10px" @click="logo=null">Logo entfernen</button><p class="field-help text-danger" x-text="error"></p></div>
<div><div class="field"><label for="color-hex">Markenfarbe (Hex)</label><div class="row"><input id="color" type="color" value="{{ old('color',$settings['color']) }}" :value="color" @input="color=$event.target.value; colorHex=color" aria-label="Markenfarbe auswählen" style="flex-shrink:0"><input id="color-hex" type="text" name="color" value="{{ old('color',$settings['color']) }}" :value="colorHex" @input="updateHexColor($event.target.value)" placeholder="#167c67" pattern="#[0-9a-fA-F]{6}" maxlength="7" required spellcheck="false" autocomplete="off" aria-describedby="color-help" title="Bitte einen sechsstelligen Hex-Wert mit # eingeben, zum Beispiel #167c67." style="max-width:140px;font-family:monospace"></div><p id="color-help" class="field-help">Hex-Wert mit # eingeben oder eine Farbe auswählen. Für neue Angebote und Branding.</p></div><div class="field"><label for="font">Schrift im Angebot</label><select id="font" name="font"><option @selected($settings['font']==='Inter')>Inter</option><option @selected($settings['font']==='Georgia')>Georgia</option></select></div></div></div>
<div class="form-grid"><div class="field"><label>Standardwährung</label><select name="currency">@foreach(['EUR','CHF','USD','GBP'] as $currency)<option @selected(old('currency',$settings['currency'])===$currency)>{{ $currency }}</option>@endforeach</select></div><div class="field"><label>Standardsteuer in %</label><input type="number" name="tax_rate" min="0" max="100" step=".01" value="{{ old('tax_rate',$settings['tax_rate']) }}" required></div></div>
<div class="field"><label class="row"><input type="hidden" name="pdf_enabled" value="0"><input type="checkbox" name="pdf_enabled" value="1" @checked(old('pdf_enabled',$settings['pdf_enabled']))>Kunden dürfen ihr unterschriebenes Angebot als PDF herunterladen</label></div>
</div></section>
<section class="card"><div class="card-header"><h2>Navigation im Angebot</h2></div><div class="card-pad">
<div class="field"><input type="hidden" name="continuous_scroll" value="0"><label class="row" for="continuous-scroll"><input id="continuous-scroll" type="checkbox" name="continuous_scroll" value="1" @checked(old('continuous_scroll',$settings['continuous_scroll'])) aria-describedby="continuous-scroll-help">Durchscrollen zwischen Abschnitten erlauben</label><p id="continuous-scroll-help" class="field-help">Deaktiviert: Jeder Abschnitt wird einzeln angezeigt und ist über das Menü erreichbar. Innerhalb eines Abschnitts bleibt Scrollen möglich. Aktiviert: Alle Abschnitte stehen untereinander und können durchgehend gescrollt werden. Gilt sofort für alle Angebote und Vorschauen, auch für bereits veröffentlichte Angebote.</p></div>
</div></section>
@php
$menuColors = ['menu_background'=>'Hintergrund', 'menu_text_color'=>'Textfarbe', 'menu_active_background'=>'Aktiver Menüpunkt: Hintergrund', 'menu_active_text_color'=>'Aktiver Menüpunkt: Textfarbe'];
$menuValues = ['menu_font'=>old('menu_font',$settings['menu_font'])];
foreach($menuColors as $key=>$label) $menuValues[$key]=old($key,$settings[$key]);
@endphp
<section class="card" x-data="menuAppearance(@js($menuValues), @js(\App\Models\Setting::MENU_FONTS))">
    <div class="card-header"><h2>Menü im Proposal</h2></div>
    <div class="card-pad">
        <p class="field-help" style="margin:0 0 20px">Logo, Schrift und Farben für das Menü in der Proposal-Ansicht. Nach dem Speichern gelten sie beim nächsten Laden für alle Angebote und Vorschauen, auch für bereits veröffentlichte Angebote.</p>
        <div class="field">
            <label for="menu-logo-upload">Menülogo</label>
            <input type="hidden" name="menu_logo" value="{{ old('menu_logo',$settings['menu_logo']) }}" :value="menuLogo || ''">
            <label class="file-button" for="menu-logo-upload"><span x-text="menuBusy?'Wird hochgeladen …':(menuLogo?'Menülogo ersetzen':'Menülogo hochladen')"></span><input id="menu-logo-upload" type="file" accept="image/png,image/jpeg,image/webp" :disabled="menuBusy" @change="upload($event,'menuLogo')" aria-describedby="menu-logo-help menu-logo-error"></label>
            <button type="button" x-show="menuLogo" x-cloak class="btn-link" style="margin-top:10px" :disabled="menuBusy" @click="menuLogo=null;menuError=''">Menülogo entfernen</button>
            <p id="menu-logo-help" class="field-help">Eigenes Logo für die Menüleiste. PNG, JPG oder WebP, bis 8 MB. Die Vorschau unten zeigt es auf dem gewählten Menühintergrund. Ohne Menülogo wird der Firmenname angezeigt.</p>
            <p id="menu-logo-error" class="field-help text-danger" x-text="menuError" role="alert"></p>
        </div>
        <div class="field"><label for="menu-font">Menüschrift</label><select id="menu-font" name="menu_font" x-model="values.menu_font">@foreach(\App\Models\Setting::MENU_FONTS as $font=>$family)<option value="{{ $font }}" @selected($menuValues['menu_font']===$font)>{{ $font }}</option>@endforeach</select></div>
        <div class="form-grid">
            @foreach($menuColors as $key=>$label)
            <div class="field">
                <label for="{{ $key }}-hex">{{ $label }}</label>
                <div class="row">
                    <input id="{{ $key }}-picker" type="color" value="{{ $menuValues[$key] }}" :value="swatches.{{ $key }}" @input="setColor(@js($key),$event.target.value)" aria-label="{{ $label }} auswählen" style="flex-shrink:0">
                    <input id="{{ $key }}-hex" name="{{ $key }}" type="text" value="{{ $menuValues[$key] }}" :value="values.{{ $key }}" @input="setColor(@js($key),$event.target.value)" pattern="#[0-9a-fA-F]{6}" maxlength="7" required spellcheck="false" autocomplete="off" title="Bitte einen sechsstelligen Hex-Wert mit # eingeben." style="max-width:140px;font-family:monospace">
                </div>
            </div>
            @endforeach
        </div>
        <p class="field-help" style="margin:0 0 16px">Farben auswählen oder als Hex-Wert eingeben. Die Farben des aktiven Menüpunktes gelten auch beim Überfahren mit der Maus.</p>
        <div class="document-sidebar menu-preview" :style="previewStyle()">
            <div class="company-name"><template x-if="menuLogo"><img class="document-menu-logo" :src="'/bilder/'+menuLogo" alt="Menülogo"></template><span x-show="!menuLogo">{{ old('company',$settings['company']) }}</span></div>
            <nav aria-label="Vorschau des Proposal-Menüs"><a href="#" @click.prevent>Ihr Angebot</a><a href="#" @click.prevent aria-current="page">Leistungen</a><a href="#" @click.prevent>Nächste Schritte</a></nav>
        </div>
    </div>
</section>
<section class="card"><div class="card-header"><h2>E-Mail & persönliche Ansprache</h2></div><div class="card-pad">
<div class="form-grid"><div class="field"><label>Absendername</label><input name="sender_name" value="{{ old('sender_name',$settings['sender_name']) }}" required></div><div class="field"><label>Antwortadresse</label><input type="email" name="sender_email" value="{{ old('sender_email',$settings['sender_email']) }}"><p class="field-help">Der tatsächliche Versand erfolgt über den konfigurierten Mailtransport.</p></div></div>
<div class="field"><label>Standardbetreff</label><input name="email_subject" value="{{ old('email_subject',$settings['email_subject']) }}" required></div><div class="field"><label>Standardnachricht</label><textarea name="email_message" rows="7" required>{{ old('email_message',$settings['email_message']) }}</textarea><p class="field-help">Verfügbare Platzhalter: @{{kontakt}}, @{{kunde}}, @{{angebot}}, @{{absender}}.</p></div>
</div></section><div class="row" style="justify-content:flex-end"><button class="btn btn-primary" :disabled="busy || menuBusy">Einstellungen speichern</button></div>
</form></div>
@endsection
