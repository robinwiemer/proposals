import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { build } from 'esbuild';
import { JSDOM, VirtualConsole } from 'jsdom';

const fixtures = resolve('storage/app/test-fixtures');
const mode = process.argv[2];
if (!mode) {
    const { lineAmounts, totalsByPeriod } = await import('../../resources/js/pricing.js');
    const pricingFixture = JSON.parse(await readFile(fixtures + '/table-totals.json', 'utf8'));
    pricingFixture.blocks.forEach((block, index) => {
        const lines = block.items.map(item => {
            const amounts = lineAmounts(item);
            const server = pricingFixture.totals.lines[item.id];
            for (const key of ['net', 'tax', 'gross']) assert.equal(amounts[key], server[key], `${item.id}: ${key} agrees with server rounding`);
            return { ...amounts, billing: item.billing, included: item.kind === 'fixed' || !!item.selected };
        });
        assert.deepEqual(totalsByPeriod(lines), pricingFixture.tableTotals[index]);
    });
    console.log('✓ Preistabellen: Server-/Editor-Summen, Dezimalmengen, Rabatte und Abrechnungsintervalle');
    await build({
        entryPoints: ['resources/js/app.js'], bundle: true, splitting: true,
        format: 'esm', platform: 'browser', target: 'es2022',
        outdir: fixtures + '/js', logLevel: 'silent',
    });
    for (const page of ['settings', 'editor', 'public', 'public-scroll', 'public-deep-link', 'public-invalid-hash', 'studio', 'delete', 'template-editor', 'template-preview']) {
        execFileSync(process.execPath, [import.meta.filename, page], { stdio: 'inherit' });
    }
    process.exit(0);
}

const errors = [];
const virtualConsole = new VirtualConsole();
virtualConsole.on('jsdomError', error => errors.push(error.message));
const fixture = mode === 'studio' ? 'michael-paul/editor' : ['public-deep-link', 'public-invalid-hash'].includes(mode) ? 'public' : mode;
const initialHash = mode === 'public-deep-link' ? '#acceptance' : mode === 'public-invalid-hash' ? '#%E0%A4%A' : '';
const dom = new JSDOM(await readFile(`${fixtures}/${fixture}.html`, 'utf8'), {
    url: 'http://proposals:8888/' + initialHash, pretendToBeVisual: true, virtualConsole,
});
const { window } = dom;
for (const key of ['window', 'document', 'navigator', 'MutationObserver', 'Element', 'HTMLElement', 'HTMLInputElement', 'HTMLSelectElement', 'Node', 'CustomEvent', 'DOMParser', 'ShadowRoot', 'getComputedStyle', 'requestAnimationFrame', 'cancelAnimationFrame']) {
    Object.defineProperty(globalThis, key, { value: window[key], configurable: true, writable: true });
}
globalThis.confirm = () => true;
const scrolledPanels = [];
window.HTMLElement.prototype.scrollIntoView = function () { scrolledPanels.push(this.id); };
window.HTMLCanvasElement.prototype.getContext = () => ({
    beginPath() {}, moveTo() {}, lineTo() {}, stroke() {}, clearRect() {},
});
window.addEventListener('error', event => { errors.push(event.message); event.preventDefault(); });
const tick = () => new Promise(resolve => setTimeout(resolve, 60));
const calls = [];
let conflict = false;
let initialTotals;
const isDocument = mode.startsWith('public') || mode === 'template-preview';
if (isDocument) {
    const config = document.getElementById('document-config');
    const data = JSON.parse(config.textContent);
    data.track = false;
    initialTotals = structuredClone(data.totals);
    config.textContent = JSON.stringify(data);
}
globalThis.fetch = async (url, options) => {
    const body = JSON.parse(options.body);
    calls.push({ url, body });
    let result;
    if (!isDocument) {
        result = conflict ? { message: 'Speicherkonflikt' } : { revision: body.revision + 1, saved_at: '12:00:00' };
    } else {
        result = structuredClone(initialTotals);
        result.selection = structuredClone(body.selection);
        const included = body.selection.selected.includes('optional');
        result.lines.optional.included = included;
        result.periods.once = included ? { net: 14000, tax: 2660, gross: 16660 } : { net: 10000, tax: 1900, gross: 11900 };
    }
    return { ok: !conflict, status: conflict ? 409 : 200, json: async () => result };
};

await import(pathToFileURL(`${fixtures}/js/app.js`).href);
await tick();
if (mode === 'settings') {
    const form = document.querySelector('form.stack');
    const preview = document.querySelector('.menu-preview');
    const font = document.getElementById('menu-font');
    font.value = 'Roboto Condensed';
    font.dispatchEvent(new window.Event('change', { bubbles:true }));
    await tick();
    assert.equal(preview.style.getPropertyValue('--menu-font'), '"Roboto Condensed",Arial,sans-serif');
    const fields = {
        menu_background:'--menu-background', menu_text_color:'--menu-text',
        menu_active_background:'--menu-active-background', menu_active_text_color:'--menu-active-text',
    };
    for (const [key, property] of Object.entries(fields)) {
        const hex = document.getElementById(key + '-hex');
        const picker = document.getElementById(key + '-picker');
        hex.value = '#112233';
        hex.dispatchEvent(new window.Event('input', { bubbles:true }));
        await tick();
        assert.equal(picker.value, '#112233');
        assert.equal(preview.style.getPropertyValue(property), '#112233');
        hex.value = '#12';
        hex.dispatchEvent(new window.Event('input', { bubbles:true }));
        await tick();
        assert.equal(hex.checkValidity(), false, 'Partial hex colors cannot be saved');
        assert.equal(preview.style.getPropertyValue(property), '#112233', 'Preview keeps the last valid color while typing');
        picker.value = '#abcdef';
        picker.dispatchEvent(new window.Event('input', { bubbles:true }));
        await tick();
        assert.equal(hex.value, '#abcdef');
        assert.equal(hex.checkValidity(), true);
        assert.equal(preview.style.getPropertyValue(property), '#abcdef');
        assert.equal(new window.FormData(form).get(key), '#abcdef', 'The selected hex value is submitted');
    }
    assert.equal(new window.FormData(form).get('menu_font'), 'Roboto Condensed');
    assert.equal(calls.length, 0, 'Previewing styles does not save them');
    assert.deepEqual(errors, [], 'No menu appearance runtime errors');
    dom.window.close();
    console.log('✓ Menügestaltung: Schrift, Hex-Eingabe, Farbwähler, Vorschau und Formularwerte');
    process.exit(0);
}
if (mode === 'delete') {
    const forms = [...document.querySelectorAll('form[data-confirm]')].filter(form =>
        form.querySelector('[name="_method"]')?.value === 'DELETE' &&
        /^\/angebote\/\d+$/.test(new URL(form.action).pathname));
    assert.equal(forms.length, 2, 'Every proposal row has a delete action');
    for (const form of forms) {
        assert.ok(form.querySelector('[name="_token"]'), 'Delete form includes CSRF protection');
        assert.match(form.dataset.confirm, /Unterschriftsnachweise/);
        assert.match(form.dataset.confirm, /nicht rückgängig/);
        let message;
        window.confirm = text => { message = text; return false; };
        assert.equal(form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true })), false, 'Cancel prevents deletion');
        assert.equal(message, form.dataset.confirm);
        window.confirm = () => true;
        assert.equal(form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true })), true, 'Confirmation allows the delete request');
    }
    assert.deepEqual(errors, [], 'No DOM runtime errors');
    dom.window.close();
    console.log('✓ Angebote löschen: Bestätigung, Abbrechen, CSRF und DELETE-Formular');
    process.exit(0);
}
const root = document.querySelector(isDocument ? '.public-shell' : '.editor-layout');
const state = window.Alpine.$data(root);
const openPanel = async element => {
    const panel = element.closest('[data-document-panel]');
    document.querySelector(`.document-sidebar a[href="#${panel.id}"]`).click();
    await tick();
    return panel;
};
if (isDocument) {
    const panels = [...document.querySelectorAll('[data-document-panel]')];
    const visiblePanels = () => panels.filter(panel => panel.style.display !== 'none');
    if (mode === 'public-scroll') {
        assert.equal(state.continuousScroll, true);
        assert.equal(visiblePanels().length, panels.length, 'Scrolling mode keeps all sections visible');
        await openPanel(panels[1]);
        assert.equal(visiblePanels().length, panels.length, 'Menu links preserve continuous scrolling');
    } else {
        const initialPanel = mode === 'public-deep-link' ? document.getElementById('acceptance').closest('[data-document-panel]') : panels[0];
        assert.deepEqual(visiblePanels(), [initialPanel], 'Only the cover or deep-linked section is visible');
        const firstSection = panels[1];
        const lastSection = panels.at(-1);
        await openPanel(firstSection);
        assert.deepEqual(visiblePanels(), [firstSection], 'Menu switches to one section');
        assert.equal(document.activeElement, firstSection, 'Keyboard focus follows the selected section');
        assert.equal(scrolledPanels.at(-1), firstSection.id, 'Section opens at the top');
        assert.equal(document.querySelector('.document-sidebar [aria-current="page"]').hash, '#' + firstSection.id);
        await openPanel(lastSection);
        assert.deepEqual(visiblePanels(), [lastSection]);
        window.history.back();
        await tick();
        assert.deepEqual(visiblePanels(), [firstSection], 'Browser Back restores the previous section');
        window.history.forward();
        await tick();
        assert.deepEqual(visiblePanels(), [lastSection], 'Browser Forward restores the next section');
        window.location.hash = '#acceptance';
        await tick();
        assert.deepEqual(visiblePanels(), [document.getElementById('acceptance').closest('[data-document-panel]')], 'Nested anchors reveal their section');
        window.location.hash = '#missing-section';
        await tick();
        assert.deepEqual(visiblePanels(), [panels[0]], 'Unknown anchors fall back to the cover');
        await openPanel(panels[0]);
        assert.deepEqual(visiblePanels(), [panels[0]], 'Cover remains reachable through the menu');
    }
    console.log(`✓ Navigation (${mode}): Sichtbarkeit, Menü, Direktlinks und Browser-Verlauf`);
}
if (mode === 'template-editor') {
    assert.match(state.previewUrl, /\/vorlagen\/\d+\/vorschau$/);
    const preview = document.querySelector('.editor-toolbar button[\\@click="preview()"]');
    assert.ok(preview, 'Template editor offers a preview action');
    state.previewUrl = '#template-preview';
    state.meta.name = 'Aktueller Vorlagenstand';
    state.changed();
    preview.click();
    await tick();
    assert.equal(calls.length, 1);
    assert.equal(calls[0].body.name, 'Aktueller Vorlagenstand');
    assert.match(calls[0].url, /\/vorlagen\/\d+$/);
    assert.equal(state.dirty, false, 'Preview saves pending edits');
    assert.equal(window.location.hash, '#template-preview');
    window.location.hash = '';
    conflict = true;
    state.meta.name = 'Konflikt';
    state.changed();
    preview.click();
    await tick();
    assert.equal(state.conflict, true);
    assert.equal(window.location.hash, '', 'Failed save prevents navigating to stale preview');
    assert.equal(preview.disabled, true);
    console.log('✓ Vorlageneditor: Vorschau, Speichern vor dem Öffnen und Konfliktschutz');
} else if (mode === 'template-preview') {
    assert.equal(state.track, false);
    assert.equal(state.canSign, false);
    assert.equal(state.acceptUrl, null);
    assert.equal(document.querySelector('.signature-form'), null);
    assert.equal(calls.length, 0, 'Opening a preview sends no tracking events');
    const optional = document.querySelector('input[aria-label="Leistung optional"]');
    await openPanel(optional);
    assert.equal(optional.disabled, false);
    optional.checked = true;
    optional.dispatchEvent(new window.Event('change', { bubbles: true }));
    await tick();
    assert.match(calls[0].url, /\/vorlagen\/\d+\/vorschau\/auswahl$/);
    assert.equal(state.totals.periods.once.gross, 16660);
    assert.match(root.textContent, /166,60/);
    assert.match(document.querySelector('[data-pricing-totals] .table-total-gross').textContent, /166,60/);
    assert.match(document.querySelector('.preview-banner a').href, /\/vorlagen\/\d+\/bearbeiten$/);
    assert.equal(calls.length, 1);
    console.log('✓ Vorlagenvorschau: interaktive Preise, Rücklink, ohne Tracking und Unterschrift');
} else if (mode === 'studio') {
    assert.ok(document.querySelector('.editor-paper.design-studio'));
    assert.ok(document.querySelector('.studio-cover-logo[src]'));
    assert.ok(document.querySelector('.studio-cover-art[src]'));
    assert.equal(state.coverStyle().backgroundImage, '', 'Studio cover uses its separate image');
    const band = state.section.blocks.find(block => block.layout === 'band');
    state.selectBlock(band);
    await tick();
    const colors = document.querySelectorAll('.editor-inspector input[type="color"]');
    const ink = [...colors].find(input => input.getAttribute('@input')?.includes('text_color'));
    ink.value = '#101010';
    ink.dispatchEvent(new window.Event('input', { bubbles: true }));
    await tick();
    assert.equal(band.text_color, '#101010', 'Text color control updates the selected block');
    const layout = [...document.querySelectorAll(".editor-inspector select")].find(input => input.getAttribute("@change")?.includes("selectedBlock.layout"));
    layout.value = 'panel';
    layout.dispatchEvent(new window.Event('change', { bubbles: true }));
    await tick();
    assert.equal(band.layout, 'panel');
    const imageBlock = state.section.blocks.find(block => block.type === 'image');
    const imageSelector = `.editor-canvas .block-image[src="${state.imageUrl(imageBlock.asset_id)}"]`;
    state.selectBlock(imageBlock);
    await tick();
    const heightInput = document.getElementById('image-height');
    assert.equal(heightInput.value, '320', 'Saved image height is loaded into the inspector');
    assert.equal(document.querySelector(imageSelector).style.height, '320px');
    for (const type of ['image', 'split']) {
        imageBlock.type = type;
        heightInput.value = '720';
        heightInput.dispatchEvent(new window.Event('input', { bubbles: true }));
        await tick();
        const image = document.querySelector(imageSelector);
        assert.equal(image.style.height, '720px', `${type}: entered height is previewed immediately`);
        assert.equal(image.style.maxHeight, 'none', 'Explicit heights override the normal image limit');
        assert.equal(image.style.objectFit, 'cover');
        heightInput.value = '';
        heightInput.dispatchEvent(new window.Event('input', { bubbles: true }));
        await tick();
        assert.equal(image.style.height, '', 'Clearing the field restores automatic height');
        assert.equal(imageBlock.image_height, null);
    }
    imageBlock.type = 'image';
    heightInput.value = '360';
    heightInput.dispatchEvent(new window.Event('input', { bubbles: true }));
    state.selectSection(5);
    await tick();
    assert.equal(document.querySelectorAll('.editor-block tbody tr').length, 4);
    await state.save();
    assert.equal(calls[0].body.content.design, 'studio');
    assert.equal(calls[0].body.content.sections[0].blocks[1].text_color, '#101010');
    assert.equal(calls[0].body.content.sections[0].blocks[0].image_height, 360, 'Pixel height is included in autosave');
    assert.ok(calls[0].body.content.cover.logo_asset_id);
    assert.equal(state.dirty, false);
    console.log('✓ Studio-Vorlage: Titelblatt, Farben, Layout, Preise und Speichern');
} else if (mode === 'editor') {
    assert.ok(document.querySelector('.tiptap[contenteditable="true"]'), 'Tiptap must initialize');
    state.selectSection(1);
    await tick();
    assert.equal(document.querySelectorAll('.editor-block tbody tr').length, 4, 'Pricing table renders all items');
    const tableSummary = document.querySelector('[data-pricing-totals]');
    assert.equal(tableSummary.querySelectorAll('.table-total-period').length, 3, 'Billing periods stay separate');
    assert.match(tableSummary.textContent, /Nettosumme/);
    assert.match(tableSummary.querySelector('.table-total-gross').textContent, /119,00/);
    const block = state.section.blocks[0];
    block.items[0].quantity = '1.5';
    state.changed();
    await tick();
    assert.match(tableSummary.querySelector('.table-total-gross').textContent, /178,50/, 'Table totals react to fractional quantities');
    state.selectBlock(block);
    await tick();
    state.addItem();
    await tick();
    assert.equal(document.querySelectorAll('.price-item-settings').length, 5, 'Inspector reacts to new item');
    state.selectSection(0);
    await tick();
    assert.ok(document.querySelector('.tiptap'), 'Tiptap remounts when switching sections');
    const before = state.section.blocks.length;
    document.querySelector('.editor-add button').click();
    await tick();
    assert.equal(state.section.blocks.length, before + 1, 'Add-text button is wired');
    assert.equal(document.querySelectorAll('.tiptap').length, 2, 'New text block gets its own editor');
    await state.save();
    assert.equal(state.revision, 2);
    assert.equal(calls[0].body.content.sections[1].blocks[0].items.length, 5, 'Autosave contains all changes');
    assert.equal(state.dirty, false);
    state.meta.title = 'Conflicting edit';
    state.changed();
    conflict = true;
    await state.save();
    await tick();
    assert.equal(state.conflict, true);
    assert.match(root.textContent, /Konflikt – bitte Stand neu laden/);
    const count = calls.length;
    await state.save();
    assert.equal(calls.length, count, 'Conflict blocks further writes');
    console.log('✓ Editor: Tiptap, section switching, adding prices/text, save payload and conflict handling');
} else {
    const optional = document.querySelector('input[aria-label="Leistung optional"]');
    await openPanel(optional);
    const accept = document.querySelector('.signature-form button.btn-primary');
    assert.equal(accept.disabled, true, 'Consent required');
    optional.checked = true;
    optional.dispatchEvent(new window.Event('change', { bubbles: true }));
    await tick();
    assert.equal(state.selection.selected.includes('optional'), true);
    assert.equal(state.totals.periods.once.gross, 16660);
    assert.match(root.textContent, /166,60/);
    await openPanel(accept);
    assert.equal(optional.checked, true, 'Selection survives switching to the signature section');
    const consent = document.querySelector('.consent-label input');
    consent.checked = true;
    consent.dispatchEvent(new window.Event('change', { bubbles: true }));
    await tick();
    assert.equal(accept.disabled, false);
    state.name = 'Anna Kunde';
    await openPanel(optional);
    await openPanel(accept);
    assert.equal(state.name, 'Anna Kunde');
    assert.equal(consent.checked, true, 'Signature inputs survive section changes');
    assert.equal(state.totals.periods.once.gross, 16660);
    assert.equal(calls[0].body.version, state.version, 'Selection carries published revision');
    state.method = 'drawn';
    await state.accept();
    assert.match(state.error, /zeichnen/, 'Empty drawing cannot be submitted');
    assert.equal(calls.length, 1);
    console.log('✓ Kundenansicht: optional selection, server totals, consent and signature guard');
}
root.remove();
await tick();
assert.deepEqual(errors, [], 'No Alpine or DOM runtime errors');
dom.window.close();
