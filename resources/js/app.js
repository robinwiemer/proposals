import Alpine from 'alpinejs';
import { createIcons, LayoutDashboard, FileText, Layers, Users, UsersRound, Package, Settings2, ChevronRight, Plus, ArrowRight, ArrowLeft, ArrowUpRight, Search, Check, Clock, X, Send, Eye, Copy, Archive, Download, Pencil, Trash2, LogOut, Menu, GripVertical, Image, Type, Video, Signature, CircleCheck, Building2, Mail, User, RefreshCw, Save, Library, Activity, FileClock, Wallet, TrendingUp, ExternalLink, ChevronDown } from 'lucide';
import { publicDocument } from './public-document.js';

const icons = { LayoutDashboard, FileText, Layers, Users, UsersRound, Package, Settings2, ChevronRight, Plus, ArrowRight, ArrowLeft, ArrowUpRight, Search, Check, Clock, X, Send, Eye, Copy, Archive, Download, Pencil, Trash2, LogOut, Menu, GripVertical, Image, Type, Video, Signature, CircleCheck, Building2, Mail, User, RefreshCw, Save, Library, Activity, FileClock, Wallet, TrendingUp, ExternalLink, ChevronDown };
window.proposalsIcons = () => createIcons({ icons });
export async function request(url, body, method = 'POST') {
    const response = await fetch(url, {
        method, credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
        body: JSON.stringify(body),
    });
    const data = response.status === 204 ? {} : await response.json().catch(() => ({}));
    if (!response.ok) {
        const message = Object.values(data.errors || {}).flat()[0] || data.message || 'Die Anfrage konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.';
        const error = new Error(message); error.status = response.status; throw error;
    }
    return data;
}
window.proposalsRequest = request;
window.proposalsUpload = async file => {
    if (!file) throw new Error('Bitte wählen Sie eine Datei.');
    if (file.size > 8 * 1024 * 1024) throw new Error('Die Datei darf höchstens 8 MB groß sein.');
    const body = new FormData(); body.append('file', file);
    const response = await fetch('/bilder', { method: 'POST', headers: {Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content}, body });
    const data = await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || 'Das Bild konnte nicht hochgeladen werden.');
    return data;
};
window.Alpine = Alpine;
if (document.getElementById('editor-config')) {
    const { editorComponent, richEditorComponent } = await import('./editor.js');
    Alpine.data('proposalEditor', editorComponent);
    Alpine.data('richEditor', richEditorComponent);
}
Alpine.data('publicDocument', publicDocument);
Alpine.data('contactsForm', contacts => ({ contacts }));
Alpine.data('menuAppearance', (values, fonts) => ({
    values, fonts, swatches:{...values},
    setColor(key,value) { this.values[key]=value; if(/^#[0-9a-fA-F]{6}$/.test(value))this.swatches[key]=value; },
    previewStyle() { return {
        '--menu-font':this.fonts[this.values.menu_font],
        '--menu-background':this.swatches.menu_background,
        '--menu-text':this.swatches.menu_text_color,
        '--menu-active-background':this.swatches.menu_active_background,
        '--menu-active-text':this.swatches.menu_active_text_color,
    }; },
}));
Alpine.data('brandForm', (logo, color, menuLogo = null) => ({
    logo, menuLogo, color, colorHex:color, busy:false, menuBusy:false, error:'', menuError:'',
    updateHexColor(value) { this.colorHex=value; if(/^#[0-9a-fA-F]{6}$/.test(value))this.color=value; },
    async upload(event, target = 'logo') {
        const file = event.target.files[0];
        if (!file) return;
        const busy = target === 'menuLogo' ? 'menuBusy' : 'busy';
        const error = target === 'menuLogo' ? 'menuError' : 'error';
        if (this[busy]) return;
        this[busy]=true; this[error]='';
        try { this[target]=(await window.proposalsUpload(file)).id; }
        catch(e) { this[error]=e.message; }
        finally { this[busy]=false; event.target.value=''; }
    }
}));
Alpine.start();
window.proposalsIcons();
document.addEventListener('submit', event => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});
document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
        if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(button.dataset.copy);
        else { const input = document.createElement('textarea'); input.value=button.dataset.copy; input.style.position='fixed'; input.style.opacity='0'; document.body.append(input); input.select(); if(!document.execCommand('copy')) throw new Error(); input.remove(); }
        const previous=button.title; button.title='Kopiert'; button.style.color='#167c67';
        if (!button.querySelector('svg')) { const text=button.textContent; button.textContent='Kopiert'; setTimeout(()=>button.textContent=text,1800); }
        setTimeout(()=>{button.title=previous;button.style.color='';},1800);
    } catch { window.prompt('Link zum Kopieren:',button.dataset.copy); }
});
