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
    const { lineAmounts, tableLines, totalsByPeriod } = await import('../../resources/js/pricing.js');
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
    const discountFixtures = JSON.parse(await readFile(fixtures + '/table-discounts.json', 'utf8'));
    for (const [name, fixture] of Object.entries(discountFixtures)) {
        const lines = tableLines(fixture.block);
        for (const line of lines) {
            const server = fixture.totals.lines[line.id];
            for (const key of ['net', 'tax', 'gross']) assert.equal(line[key], server[key], `${name}/${line.id}: ${key} agrees with server`);
        }
        assert.deepEqual(totalsByPeriod(lines), fixture.tableTotals, `${name}: discounted table totals agree with server`);
        assert.deepEqual(totalsByPeriod(Object.values(fixture.totals.lines)), fixture.tableTotals, `${name}: recipient totals agree with server`);
    }
    console.log('✓ Rabattpositionen: Nettobasis, Rundung, Begrenzung, Steuer und Abrechnungsintervalle');
    await build({
        entryPoints: { app: 'resources/js/app.js', 'editor-test-support': 'tests/Frontend/editor-test-support.js' }, bundle: true, splitting: true,
        format: 'esm', platform: 'browser', target: 'es2022',
        outdir: fixtures + '/js', logLevel: 'silent',
    });
    for (const page of ['settings', 'editor', 'editor-drag', 'editor-typography', 'public', 'public-scroll', 'public-deep-link', 'public-scroll-deep-link', 'public-invalid-hash', 'public-tracking', 'public-scroll-tracking', 'studio', 'delete', 'template-editor', 'template-preview']) {
        execFileSync(process.execPath, [import.meta.filename, page], { stdio: 'inherit' });
    }
    process.exit(0);
}

const errors = [];
const virtualConsole = new VirtualConsole();
virtualConsole.on('jsdomError', error => errors.push(error.message));
const fixture = mode === 'editor-typography' ? 'template-editor' : ['studio', 'editor-drag'].includes(mode) ? 'michael-paul/editor' : mode.startsWith('public-scroll') ? 'public-scroll' : mode.startsWith('public') ? 'public' : mode;
const initialHash = mode.endsWith('deep-link') ? '#acceptance' : mode === 'public-invalid-hash' ? '#%E0%A4%A' : '';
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
const tracking = mode.endsWith('tracking');
let trackingInterval, trackingObserver, trackingClock = Date.now();
if (tracking) {
    const nativeInterval = globalThis.setInterval;
    globalThis.setInterval = (callback, delay, ...args) => {
        if (delay === 15000) { trackingInterval = callback; return 0; }
        return nativeInterval(callback, delay, ...args);
    };
    Date.now = () => trackingClock;
    document.hasFocus = () => true;
    globalThis.IntersectionObserver = class {
        constructor(callback) { this.callback = callback; this.targets = []; trackingObserver = this; }
        observe(target) { this.targets.push(target); }
        disconnect() { this.targets = []; }
    };
}
if (isDocument) {
    const config = document.getElementById('document-config');
    const data = JSON.parse(config.textContent);
    data.track = tracking;
    initialTotals = structuredClone(data.totals);
    config.textContent = JSON.stringify(data);
}
globalThis.fetch = async (url, options) => {
    const body = JSON.parse(options.body);
    calls.push({ url, body });
    if (body.type) return { ok: true, status: 204 };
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
    const brand = window.Alpine.$data(form);
    const companyLogo = '00000000-0000-0000-0000-000000000001';
    const menuLogo = '00000000-0000-0000-0000-000000000002';
    brand.logo = companyLogo;
    const upload = document.getElementById('menu-logo-upload');
    const save = form.querySelector('button.btn-primary');
    const remove = [...form.querySelectorAll('button')].find(button => button.textContent.includes('Menülogo entfernen'));
    const chooseMenuLogo = () => {
        Object.defineProperty(upload, 'files', { configurable:true, value:[new window.File(['image'], 'menu.png', {type:'image/png'})] });
        upload.dispatchEvent(new window.Event('change', { bubbles:true }));
    };
    let finishUpload;
    window.proposalsUpload = () => new Promise(resolve => { finishUpload = resolve; });
    chooseMenuLogo();
    await tick();
    assert.equal(save.disabled, true, 'Saving waits until the menu logo upload completes');
    assert.equal(upload.disabled, true);
    assert.equal(form.dispatchEvent(new window.Event('submit', {bubbles:true, cancelable:true})), false);
    finishUpload({id:menuLogo});
    await tick();
    assert.equal(new window.FormData(form).get('menu_logo'), menuLogo);
    assert.equal(new window.FormData(form).get('logo'), companyLogo, 'Menu upload leaves the company logo unchanged');
    assert.equal(preview.querySelector('img.document-menu-logo').getAttribute('src'), '/bilder/' + menuLogo);
    assert.equal(save.disabled, false);

    window.proposalsUpload = async () => { throw new Error('Upload fehlgeschlagen'); };
    chooseMenuLogo();
    await tick();
    assert.equal(new window.FormData(form).get('menu_logo'), menuLogo, 'A failed replacement preserves the selected logo');
    assert.equal(document.getElementById('menu-logo-error').textContent, 'Upload fehlgeschlagen');
    assert.equal(save.disabled, false);
    remove.click();
    await tick();
    assert.equal(new window.FormData(form).get('menu_logo'), '');
    assert.equal(preview.querySelector('img.document-menu-logo'), null);
    assert.equal(new window.FormData(form).get('logo'), companyLogo);
    assert.deepEqual(errors, [], 'No menu appearance runtime errors');
    dom.window.close();
    console.log('✓ Menügestaltung: eigener Logo-Upload, Vorschau, Entfernen, Uploadfehler, Schrift und Farben');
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
if (mode === 'editor-typography') {
    const section = root.querySelector('[x-ref="blocks"]');
    const cover = root.querySelector('.web-cover');
    const slider = document.getElementById('document-font-scale');
    const output = document.querySelector('output[for="document-font-scale"]');
    const reset = [...root.querySelectorAll('button')].find(button => button.textContent.includes('Auf 100 % zurücksetzen'));
    const originalSections = JSON.stringify(state.content.sections);
    const textEditor = root.querySelector('.tiptap');
    assert.equal(slider.value, '100', 'Legacy templates start at the original font size');
    assert.equal(section.style.getPropertyValue('--document-font-scale'), '1');
    assert.equal(state.dirty, false, 'Opening the editor does not save a new default');
    state.inspector = 'document';
    await tick();
    slider.focus();
    for (const value of [140, 80, 125]) {
        slider.value = String(value);
        slider.dispatchEvent(new window.Event('input', { bubbles: true }));
        await tick();
        assert.equal(output.textContent, `${value} %`);
        assert.equal(section.style.getPropertyValue('--document-font-scale'), String(value / 100), 'Section preview uses the selected scale');
        assert.equal(cover.closest('[style*="--document-font-scale"]'), null, 'Cover never inherits the section font scale');
        assert.equal(document.activeElement, slider, 'Keyboard focus remains on the size control');
        await state.save();
        assert.equal(calls.at(-1).body.content.font_scale, value);
    }
    reset.click();
    await tick();
    assert.equal(slider.value, '100');
    assert.equal(section.style.getPropertyValue('--document-font-scale'), '1');
    assert.equal(reset.disabled, true);
    await state.save();
    assert.equal(calls.at(-1).body.content.font_scale, 100);
    assert.equal(JSON.stringify(state.content.sections), originalSections, 'Scaling never changes text or block data');
    assert.equal(root.querySelector('.tiptap'), textEditor, 'Scaling does not recreate rich-text editors');
    assert.equal(root.style.getPropertyValue('--document-font-scale'), '', 'Editor UI is outside the scaling scope');
    root.remove();
    await tick();
    assert.deepEqual(errors, []);
    dom.window.close();
    console.log('✓ Schriftgröße für Sektionen: festes Titelbild, Vorschau, Speichern, Rücksetzen und Tastaturfokus');
    process.exit(0);
}
if (mode === 'editor-drag') {
    const { runEditorDragTests } = await import('./editor-drag.mjs');
    const { Sortable } = await import(pathToFileURL(`${fixtures}/js/editor-test-support.js`).href);
    await runEditorDragTests({ state, root, Sortable, window, tick, calls });
    root.remove();
    await tick();
    assert.deepEqual(errors, [], 'No editor runtime errors during drag and drop');
    dom.window.close();
    console.log('✓ Drag & Drop: keine Texteinschübe, stabile Editoren, Reihenfolge und gespeicherte Inhalte');
    process.exit(0);
}
const openPanel = async element => {
    const panel = element.closest('[data-document-panel]');
    document.querySelector(`.document-sidebar a[href="#${panel.id}"]`).click();
    await tick();
    return panel;
};
const openCover = async () => {
    window.location.hash = '#cover';
    await tick();
};
if (isDocument) {
    assert.equal(root.querySelector('.doc-actionbar a[href$="/pdf"]'), null, 'Unsigned customer documents have no PDF download link');
    const panels = [...document.querySelectorAll('[data-document-panel]')];
    assert.equal(panels[0].closest('[style*="--document-font-scale"]'), null, 'Public cover is outside the section typography scope');
    for (const section of panels.slice(1)) assert.equal(section.style.getPropertyValue('--document-font-scale'), '1');
    const visiblePanels = () => panels.filter(panel => panel.style.display !== 'none');
    const firstSection = panels[1], lastSection = panels.at(-1);
    const expectCover = () => {
        assert.equal(state.showCover, true);
        assert.deepEqual(visiblePanels(), [panels[0]], 'Cover is the only visible panel');
        assert.equal(document.querySelector('.document-sidebar').style.display, 'none', 'Cover hides navigation');
        assert.equal(document.querySelector('.document-main').style.display, 'none', 'Cover hides content, download and footer');
        assert.ok(root.classList.contains('public-shell--cover'), 'Cover occupies the full grid width');
    };
    const expectSection = section => {
        assert.equal(state.showCover, false);
        assert.equal(state.currentPanel, section.id);
        assert.deepEqual(visiblePanels(), state.continuousScroll ? panels.slice(1) : [section]);
        assert.notEqual(document.querySelector('.document-sidebar').style.display, 'none');
        assert.notEqual(document.querySelector('.document-main').style.display, 'none');
        assert.ok(!root.classList.contains('public-shell--cover'));
        assert.equal(document.activeElement, section, 'Keyboard focus follows the selected section');
    };
    if (mode.endsWith('deep-link')) {
        expectSection(document.getElementById('acceptance').closest('[data-document-panel]'));
        assert.equal(scrolledPanels.at(-1), 'acceptance');
        await openCover();
    }
    expectCover();
    document.querySelector('.web-cover-open').click();
    await tick();
    expectSection(firstSection);
    assert.equal(scrolledPanels.at(-1), firstSection.id);
    window.history.back();
    await tick();
    expectCover();
    window.history.forward();
    await tick();
    expectSection(firstSection);
    await openPanel(lastSection);
    expectSection(lastSection);
    window.history.back();
    await tick();
    expectSection(firstSection);
    window.history.forward();
    await tick();
    expectSection(lastSection);
    window.location.hash = '#acceptance';
    await tick();
    expectSection(document.getElementById('acceptance').closest('[data-document-panel]'));
    window.location.hash = '#missing-section';
    await tick();
    expectCover();
    await openPanel(firstSection);
    await openCover();
    expectCover();
    console.log(`✓ Navigation (${mode}): Sichtbarkeit, Menü, Direktlinks und Browser-Verlauf`);
}
if (tracking) {
    const firstSection = document.querySelector('[data-section]');
    const step = async () => { trackingClock += 16000; trackingInterval(); await tick(); };
    assert.equal(calls.length, 1);
    assert.equal(calls[0].body.type, 'opened');
    await step();
    assert.equal(calls.length, 1, 'Cover must not count as time in a section');
    document.querySelector('.web-cover-open').click();
    await tick();
    if (trackingObserver) {
        assert.ok(trackingObserver.targets.includes(firstSection));
        trackingObserver.callback([{ target: firstSection, isIntersecting: true, intersectionRatio: 1 }]);
    }
    await step();
    assert.equal(calls.length, 2);
    assert.equal(calls[1].body.type, 'section');
    assert.equal(calls[1].body.section_id, firstSection.id.replace('section-', ''));
    assert.equal(calls[1].body.seconds, 16);
    await openCover();
    if (trackingObserver) trackingObserver.callback([{ target: firstSection, isIntersecting: true, intersectionRatio: 1 }]);
    await step();
    assert.equal(calls.length, 2, 'Returning to cover stops section tracking, including stale observer callbacks');
    root.remove();
    await tick();
    assert.deepEqual(errors, []);
    dom.window.close();
    console.log('✓ Tracking: Öffnung, Abschnittszeit und kein Tracking versteckter Inhalte auf dem Cover');
    process.exit(0);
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
    assert.ok(document.querySelector('.web-cover-logo[src]'));
    const coverStyles = document.createElement('style');
    coverStyles.textContent = await readFile('resources/css/web-cover.css', 'utf8');
    document.head.append(coverStyles);
    const coverLogo = document.querySelector('.web-cover-logo');
    assert.ok(['', 'none'].includes(getComputedStyle(coverLogo).filter), 'Cover logos keep their original colors on studio photos');
    const coverImage = state.content.cover.asset_id;
    assert.equal(Object.hasOwn(state.content.cover, 'web_asset_id'), false);
    assert.ok(state.coverStyle().backgroundImage.includes(coverImage), 'Web cover uses the shared title image');
    assert.equal(document.querySelectorAll('input[aria-label="Titelbild auswählen"]').length, 1);
    const removeCover = [...document.querySelectorAll('.editor-inspector button')].find(button => button.textContent === 'Bild entfernen');
    removeCover.click();
    await tick();
    assert.equal(state.content.cover.asset_id, null);
    assert.equal(state.coverStyle().backgroundImage, '');
    assert.equal(state.coverStyle()['--cover-ink'], '#222222', 'Text remains readable on the plain white background');
    state.content.cover.asset_id = coverImage;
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
    assert.equal(calls[0].body.content.cover.asset_id, coverImage);
    assert.equal(Object.hasOwn(calls[0].body.content.cover, 'web_asset_id'), false);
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
    const addDiscount = [...document.querySelectorAll('button')].find(button => button.textContent.trim() === '+ Rabatt');
    assert.ok(addDiscount, 'Dedicated discount action is available');
    addDiscount.click();
    await tick();
    const discount = block.items.at(-1);
    assert.equal(discount.kind, 'discount');
    const discountSettings = [...document.querySelectorAll('.price-item-settings')].at(-1);
    assert.equal(discountSettings.querySelectorAll('input[type="checkbox"]').length, 0, 'Discounts cannot be made optional or given editable quantities');
    const discountValue = discountSettings.querySelector('[aria-label="Rabattwert für Rabatt"]');
    discountValue.value = '10';
    discountValue.dispatchEvent(new window.Event('input', { bubbles: true }));
    await tick();
    assert.match(tableSummary.querySelector('.table-total-gross').textContent, /160,65/, 'Percentage discount reduces the net before tax');
    assert.match([...document.querySelectorAll('.editor-block tbody tr')].at(-1).textContent, /-28,50/, 'Discount row uses all billing periods of this table');
    const discountType = discountSettings.querySelector('[aria-label="Rabattart für Rabatt"]');
    discountType.value = 'fixed';
    discountType.dispatchEvent(new window.Event('change', { bubbles: true }));
    await tick();
    assert.match([...document.querySelectorAll('.editor-block tbody tr')].at(-1).textContent, /-10,00/, 'Fixed net discount is rendered as a negative position');
    await state.save();
    assert.equal(calls.at(-1).body.content.sections[1].blocks[0].items.at(-1).discount_type, 'fixed', 'Autosave preserves the discount type and value');
    // Remove the test row through its real control and continue the existing editor checks.
    discountSettings.querySelector('[title="Entfernen"]').click();
    await tick();
    assert.equal(block.items.length, 5);
    assert.match(tableSummary.querySelector('.table-total-gross').textContent, /178,50/, 'Removing the discount restores the totals');
    state.selectSection(0);
    await tick();
    assert.ok(document.querySelector('.tiptap'), 'Tiptap remounts when switching sections');
    const before = state.section.blocks.length;
    document.querySelector('.editor-add button').click();
    await tick();
    assert.equal(state.section.blocks.length, before + 1, 'Add-text button is wired');
    assert.equal(document.querySelectorAll('.tiptap').length, 2, 'New text block gets its own editor');
    await state.save();
    assert.equal(state.revision, 3);
    assert.equal(calls.at(-1).body.content.sections[1].blocks[0].items.length, 5, 'Autosave contains all changes');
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
    if (mode === 'public') {
        const originalFetch = globalThis.fetch;
        const message = 'Zu viele Versuche. Bitte versuchen Sie es in 30 Sekunden erneut.';
        globalThis.fetch = async () => ({ ok: false, status: 429, json: async () => ({ message }) });
        state.method = 'typed';
        await state.accept();
        await tick();
        assert.equal(state.error, message, 'The retry message reaches the customer');
        assert.equal(state.submitting, false, 'The signature form can be retried');
        assert.equal(accept.disabled, false);
        assert.equal(state.name, 'Anna Kunde');
        assert.equal(state.consent, true);
        assert.equal(state.selection.selected.includes('optional'), true, 'A rate limit does not clear the customer selection');
        assert.match(document.querySelector('.notice.error').textContent, /30 Sekunden/);
        globalThis.fetch = originalFetch;
    }
    console.log('✓ Kundenansicht: optional selection, server totals, consent and signature guard');
}
root.remove();
await tick();
assert.deepEqual(errors, [], 'No Alpine or DOM runtime errors');
dom.window.close();
