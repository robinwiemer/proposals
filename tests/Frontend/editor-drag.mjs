import assert from 'node:assert/strict';

export async function runEditorDragTests({ state, root, Sortable, window, tick, calls }) {
    const document = window.document;
    const original = JSON.stringify(state.content);
    const blockList = root.querySelector('[x-ref="blocks"]');
    const sectionList = root.querySelector('[x-ref="sectionList"]');
    const originals = new Map(state.content.sections.flatMap(section => section.blocks.map(block => [block.id, block.html])));
    const visibleBlocks = () => [...blockList.children].filter(element => element.matches('.editor-block'));
    const textBlocks = visibleBlocks().filter(element => element.querySelector('.tiptap'));
    const source = textBlocks[0], target = textBlocks[1].querySelector('.tiptap');
    const payload = new Map();
    const transfer = {
        files: [], get types() { return [...payload.keys()]; },
        setData(type, value) { payload.set(type.toLowerCase() === 'text' ? 'text/plain' : type.toLowerCase(), value); },
        getData(type) { return payload.get(type.toLowerCase() === 'text' ? 'text/plain' : type.toLowerCase()) || ''; },
    };
    const sortable = Sortable.get(blockList);
    sortable.option('setData').call(sortable, transfer, source);
    const view = target.editor.view;
    view.posAtCoords = () => ({ pos: 1, inside: -1 });
    view.setProps({ handleScrollToSelection: () => true });
    const drop = new window.Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(drop, 'dataTransfer', { value: transfer });
    target.dispatchEvent(drop);
    await tick();
    assert.ok(JSON.stringify(state.content) === original, 'Dropping a layout block on text must never insert its toolbar or content');
    assert.equal(state.dirty, false, 'A cancelled layout drop does not change document content');
    const sectionSortable = Sortable.get(sectionList);
    sectionSortable.option('setData').call(sectionSortable, transfer, sectionList.querySelector('.section-link'));
    target.dispatchEvent(drop);
    await tick();
    assert.ok(JSON.stringify(state.content) === original, 'Section drags must not insert section titles into text');
    sortable.option('onEnd')({ item: source, from: blockList, to: blockList, oldDraggableIndex: 1, newDraggableIndex: 1 });
    assert.equal(state.dirty, false, 'Dropping in the same position does not trigger a save');

    // Sortable's touch preview is a DOM clone. It must remain inert to Alpine.
    const choose = sortable.option('onChoose');
    choose?.({ item: source });
    const ghost = source.cloneNode(true);
    ghost.classList.add('sortable-fallback');
    blockList.append(ghost);
    await tick();
    assert.equal(ghost.querySelector('.tiptap').editor, undefined, 'Drag preview must not initialize another text editor');
    ghost.remove();
    sortable.option('onUnchoose')?.({ item: source });
    await tick();
    assert.equal(JSON.stringify(state.content), original);

    const reorder = async (container, selector, from, to) => {
        const instance = Sortable.get(container);
        const children = [...container.children].filter(element => element.matches(selector));
        const item = children[from], remaining = children.filter(child => child !== item);
        instance.option('onChoose')?.({ item });
        container.insertBefore(item, remaining[to] || null);
        await tick();
        instance.option('onUnchoose')?.({ item });
        instance.option('onEnd')({ item, from: container, to: container, oldDraggableIndex: from, newDraggableIndex: to });
        await tick();
    };
    const currentSection = state.section.id;
    const activeEditor = target.editor;
    const expectedSections = state.content.sections.map(section => section.id);
    expectedSections.splice(4, 0, expectedSections.splice(0, 1)[0]);
    await reorder(sectionList, '.section-link', 0, 4);
    assert.deepEqual(state.content.sections.map(section => section.id), expectedSections);
    assert.deepEqual([...sectionList.querySelectorAll('.section-link')].map(element => window.Alpine.$data(element).s.id), expectedSections, 'Visible section order matches saved order');
    assert.equal(state.section.id, currentSection, 'Moving sections preserves the selected section');
    assert.equal(activeEditor.isDestroyed, false);
    await reorder(sectionList, '.section-link', 4, 0);
    await reorder(sectionList, '.section-link', 0, 4);
    assert.equal(state.section.id, currentSection);
    assert.equal(activeEditor.isDestroyed, false, 'Repeated section moves retain the text editor');

    const movingBlockId = state.section.blocks[1].id;
    const expectedBlocks = state.section.blocks.map(block => block.id);
    expectedBlocks.splice(3, 0, expectedBlocks.splice(1, 1)[0]);
    await reorder(blockList, '.editor-block', 1, 3);
    assert.deepEqual(state.section.blocks.map(block => block.id), expectedBlocks);
    assert.deepEqual(visibleBlocks().map(element => window.Alpine.$data(element).block.id), expectedBlocks, 'Visible block order matches saved order');
    await reorder(blockList, '.editor-block', 3, 1);
    await reorder(blockList, '.editor-block', 1, 3);
    const textEditors = visibleBlocks().flatMap(element => [...element.querySelectorAll('.tiptap')]);
    assert.equal(new Set(textEditors.map(element => element.editor)).size, textEditors.length);
    assert.ok(textEditors.every(element => element.editor && !element.editor.isDestroyed));
    for (const section of state.content.sections) for (const block of section.blocks) assert.equal(block.html, originals.get(block.id));

    const movedNode = visibleBlocks()[3];
    const editor = movedNode.querySelector('.tiptap').editor;
    editor.view.setProps({ handleScrollToSelection: () => true });
    editor.commands.insertContentAt(editor.state.doc.content.size, '<p>Nach dem Verschieben bearbeitet.</p>');
    await tick();
    assert.match(state.section.blocks.find(block => block.id === movingBlockId).html, /Nach dem Verschieben bearbeitet/);
    editor.view.posAtCoords = () => ({ pos: editor.state.doc.content.size, inside: -1 });
    const textDrop = new window.Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(textDrop, 'dataTransfer', { value: {
        types: ['text/plain'], files: [], getData: type => ['text/plain', 'Text'].includes(type) ? 'Text aus anderer Quelle.' : '',
    } });
    editor.view.dom.dispatchEvent(textDrop);
    await tick();
    assert.match(state.section.blocks.find(block => block.id === movingBlockId).html, /Text aus anderer Quelle/, 'Normal text drag and drop remains available');
    await state.save();
    const saved = calls.at(-1).body.content;
    assert.deepEqual(saved.sections.map(section => section.id), expectedSections);
    for (const section of saved.sections) for (const block of section.blocks) {
        if (block.id !== movingBlockId) assert.equal(block.html, originals.get(block.id));
    }
    state.selectSection(0);
    await tick();
    state.selectSection(4);
    await tick();
    assert.match(visibleBlocks()[3].textContent, /Nach dem Verschieben bearbeitet/);
}
