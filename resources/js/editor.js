import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Sortable from 'sortablejs';
import Alpine from 'alpinejs';
import { billingLabels, tableLines, totalsByPeriod } from './pricing.js';

const uuid = () => globalThis.crypto?.randomUUID?.() || 'id-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2,12);
const clone = object => JSON.parse(JSON.stringify(object));
const blockLabels = {text:'Text',image:'Bild',split:'Text & Bild',video:'Video',pricing:'Preistabelle',signature:'Unterschrift'};
const layoutDragType = 'application/x-proposals-layout';
function layoutDragOptions() {
    return {
        // A Sortable clone must not mount Alpine/Tiptap a second time. The
        // attribute is copied into both native clones and touch previews.
        onChoose: event=>Alpine.mutateDom(()=>event.item.setAttribute('x-ignore','')),
        onUnchoose: event=>Alpine.mutateDom(()=>event.item.removeAttribute('x-ignore')),
        onClone: event=>event.clone.setAttribute('x-ignore',''),
        setData(dataTransfer) {
            dataTransfer.setData(layoutDragType,'move');
            dataTransfer.setData('text/plain','');
        },
    };
}
function preventLayoutDrop(view,event) {
    if(!Sortable.active?.el.closest('.editor-layout') && !Array.from(event.dataTransfer?.types||[]).includes(layoutDragType))return false;
    event.preventDefault();
    // Let the event bubble to Sortable so it can finish and clean up the drag.
    return true;
}
function restoreOrder(event,selector) {
    if(!Number.isInteger(event.oldDraggableIndex))return;
    const others=[...event.from.children].filter(element=>element.matches(selector)&&element!==event.item);
    const next=others[event.oldDraggableIndex]||null;
    if(event.item.nextElementSibling!==next)Alpine.mutateDom(()=>event.from.insertBefore(event.item,next));
}
function reordered(items,event) {
    const from=event.oldDraggableIndex,to=event.newDraggableIndex;
    if(event.from!==event.to || !Number.isInteger(from) || !Number.isInteger(to) || from===to || from<0 || to<0 || from>=items.length || to>=items.length)return null;
    const result=[...items];
    result.splice(to,0,result.splice(from,1)[0]);
    return result;
}

export function editorComponent() {
    let saveTimer, sectionSortable, blockSortable, generation=0;
    let unloadHandler, destroyed=false;
    const config=JSON.parse(document.getElementById('editor-config').textContent);
    return {
        ...config, activeSection:0, activeBlockId:null, inspector:'cover', saving:false, dirty:false, conflict:false,
        error:'', savedAt:'', libraryOpen:false, productOpen:false, libraryName:'', libraryKind:'block', saveLibraryOpen:false,
        uploading:false, pendingNavigation:null,
        get section() { return this.content.sections[this.activeSection]; },
        get selectedBlock() { return this.section?.blocks.find(b=>b.id===this.activeBlockId); },
        get statusText() { return this.conflict?'Konflikt – bitte Stand neu laden':this.saving?'Wird gespeichert …':this.dirty?'Nicht gespeicherte Änderungen':this.savedAt?'Gespeichert um '+this.savedAt:'Alle Änderungen gespeichert'; },
        get totalBlocks() { return this.content.sections.reduce((n,s)=>n+s.blocks.length,0); },
        init() {
            this.$nextTick(()=>this.sortables());
            unloadHandler=event=>{if(this.dirty||this.saving){event.preventDefault();event.returnValue='';}};
            window.addEventListener('beforeunload',unloadHandler);
        },
        destroy() { if(destroyed)return; destroyed=true; clearTimeout(saveTimer); sectionSortable?.destroy(); blockSortable?.destroy(); window.removeEventListener('beforeunload',unloadHandler); },
        sortables() {
            if(destroyed)return;
            sectionSortable?.destroy(); blockSortable?.destroy();
            if(this.$refs.sectionList) sectionSortable=Sortable.create(this.$refs.sectionList,{...layoutDragOptions(),animation:150,handle:'.handle',draggable:'.section-link',onEnd:event=>{
                restoreOrder(event,'.section-link');
                const sections=reordered(this.content.sections,event);
                if(!sections)return;
                const current=this.section?.id;
                this.content.sections=sections;
                this.activeSection=sections.findIndex(s=>s.id===current); this.changed();
            }});
            if(this.$refs.blocks) blockSortable=Sortable.create(this.$refs.blocks,{...layoutDragOptions(),animation:0,handle:'.block-handle',draggable:'.editor-block',onEnd:event=>{
                restoreOrder(event,'.editor-block');
                const blocks=reordered(this.section.blocks,event);
                if(!blocks)return;
                this.section.blocks=blocks;this.changed();
            }});
            window.proposalsIcons?.();
        },
        changed() { this.dirty=true; generation++; this.error=''; clearTimeout(saveTimer); if(!this.conflict)saveTimer=setTimeout(()=>this.save(),900); },
        async save() {
            if(this.conflict||!this.dirty||this.saving) return !this.dirty;
            clearTimeout(saveTimer); this.saving=true;this.error=''; const savingGeneration=generation;
            const body={revision:this.revision,content:clone(this.content),...clone(this.meta)};
            try {
                const result=await window.proposalsRequest(this.saveUrl,body,'PUT');
                this.revision=result.revision;this.savedAt=result.saved_at;this.dirty=generation!==savingGeneration;
            } catch(error) {
                this.error=error.message;this.conflict=error.status===409;return false;
            } finally {this.saving=false; if(this.dirty&&!this.error&&!this.conflict)saveTimer=setTimeout(()=>this.save(),400);}
            return !this.dirty;
        },
        async navigate(url) {
            if(this.saving){this.error='Der Speichervorgang läuft noch. Bitte warten Sie einen Moment.';return;}
            if(await this.save())window.location.href=url;
        },
        async preview() {
            if(this.saving){this.error='Der Speichervorgang läuft noch. Bitte warten Sie einen Moment.';return;}
            if(await this.save())window.location.href=this.previewUrl;
        },
        selectSection(index) { this.activeSection=index;this.activeBlockId=null;this.inspector='section';this.$nextTick(()=>this.sortables()); },
        selectBlock(block) {this.activeBlockId=block.id;this.inspector='block';},
        addSection() {this.content.sections.push({id:uuid(),title:'Neuer Abschnitt',blocks:[]});this.selectSection(this.content.sections.length-1);this.changed();},
        deleteSection() {
            if(this.content.sections.length===1){this.error='Ein Dokument benötigt mindestens einen Abschnitt.';return;}
            if(!confirm('Diesen Abschnitt mit allen Inhalten entfernen?'))return;
            this.content.sections.splice(this.activeSection,1);this.selectSection(Math.max(0,this.activeSection-1));this.changed();
        },
        addBlock(type) {
            if(type==='signature'&&this.content.sections.some(s=>s.blocks.some(b=>b.type==='signature'))){this.error='Das Dokument enthält bereits einen Unterschriftsblock.';return;}
            const block={id:uuid(),type,title:blockLabels[type],html:''};
            if(type==='text'||type==='split')block.html='<h2>Eine gute Überschrift.</h2><p>Hier ist Platz für Ihre Ideen. Klicken Sie auf den Text und erzählen Sie, was Ihr Angebot besonders macht.</p>';
            if(type==='pricing'){block.title='Ihre Investition';block.items=[];block.required_choice=false;}
            if(type==='signature'){block.title='Lassen Sie uns starten.';block.html='<p>Wir freuen uns auf die Zusammenarbeit mit Ihnen.</p>';}
            if(type==='image'||type==='split'){block.asset_id=null;block.caption='';block.image_height=null;}
            if(type==='video')block.video_url='';
            this.section.blocks.push(block);this.selectBlock(block);this.changed();this.$nextTick(()=>this.sortables());
        },
        removeBlock(block) {if(!confirm('Diesen Block entfernen?'))return;this.section.blocks=this.section.blocks.filter(b=>b.id!==block.id);this.activeBlockId=null;this.changed();},
        freshIds(content) {
            const copy=clone(content); const walk=node=>{if(node&&typeof node==='object'){if(node.id)node.id=uuid();Object.values(node).forEach(walk);}};walk(copy);return copy;
        },
        duplicateBlock(block) { if(block.type==='signature'){this.error='Es ist genau ein Unterschriftsblock vorgesehen.';return;}this.section.blocks.splice(this.section.blocks.indexOf(block)+1,0,this.freshIds(block));this.changed();this.$nextTick(()=>this.sortables()); },
        async upload(event,target,field='asset_id') {this.uploading=true;this.error='';try{target[field]=(await window.proposalsUpload(event.target.files[0])).id;this.changed();}catch(e){this.error=e.message;}finally{this.uploading=false;}},
        imageUrl(id) {return id?'/bilder/'+id:'';},
        imageStyle(block) {const height=Number(block.image_height);return Number.isInteger(height)&&height>=1&&height<=3000?{height:height+'px',maxHeight:'none',objectFit:'cover'}:{};},
        coverStyle() {
            const {color,asset_id}=this.content.cover;
            const [red,green,blue]=color.slice(1).match(/.{2}/g).map(value=>parseInt(value,16));
            return {'--cover-color':color,'--cover-ink':(red*299+green*587+blue*114)/1000>=150?'#222222':'#ffffff',backgroundImage:asset_id?'linear-gradient(#00000066,#00000088),url('+this.imageUrl(asset_id)+')':''};
        },
        blockLabel(type) {return blockLabels[type]||type;},
        money(value) {return new Intl.NumberFormat('de-DE',{style:'currency',currency:this.meta.currency||this.defaultCurrency||'EUR'}).format(value);},
        billingLabels,
        itemValue(item,block) {return tableLines(block).find(line=>line.id===item.id).net / 100;},
        discountLabel(item) {
            const value = new Intl.NumberFormat('de-DE',{maximumFractionDigits:2}).format(Number(item.discount_value)||0);
            return item.discount_type==='percent'?value+' % Rabatt auf die Nettosumme dieser Tabelle':this.money(Number(item.discount_value)||0)+' Rabatt netto';
        },
        tableTotals(block) {
            return totalsByPeriod(tableLines(block));
        },
        addDiscount() {
            if(this.selectedBlock?.type!=='pricing')return;
            this.selectedBlock.items.push({id:uuid(),name:'Rabatt',description:'',unit_price:'0',quantity:'1',tax_rate:'0',billing:'once',kind:'discount',selected:false,editable_quantity:false,discount_type:'percent',discount_value:'0'});
            this.changed();
        },
        addItem(product=null) {
            if(this.selectedBlock?.type!=='pricing')return;
            this.selectedBlock.items.push({id:uuid(),name:product?.name||'Neue Leistung',description:product?.description||'',unit_price:String(product?.unit_price||'0.00'),quantity:'1',tax_rate:String(product?.tax_rate??this.defaultTax),billing:product?.billing||'once',kind:'fixed',selected:false,editable_quantity:false,discount_type:'percent',discount_value:'0'});
            this.changed();this.productOpen=false;
        },
        removeItem(index) {this.selectedBlock.items.splice(index,1);this.changed();},
        moveItem(index,direction) {const target=index+direction;if(target<0||target>=this.selectedBlock.items.length)return;this.selectedBlock.items.splice(target,0,this.selectedBlock.items.splice(index,1)[0]);this.changed();},
        openSaveLibrary(kind,block=null) {this.libraryKind=kind;if(block)this.selectBlock(block);this.libraryName=kind==='section'?this.section.title:(this.selectedBlock?.title||this.blockLabel(this.selectedBlock?.type));this.saveLibraryOpen=true;},
        async saveLibrary() {
            try {
                const content=clone(this.libraryKind==='section'?this.section:this.selectedBlock);
                const snippet=await window.proposalsRequest(this.snippetUrl,{name:this.libraryName,kind:this.libraryKind,content});
                this.snippets.unshift(snippet);this.saveLibraryOpen=false;
            }catch(e){this.error=e.message;this.saveLibraryOpen=false;}
        },
        insertSnippet(snippet) {
            const content=this.freshIds(snippet.content);
            const incomingSignature=snippet.kind==='section'?content.blocks.some(b=>b.type==='signature'):content.type==='signature';
            if(incomingSignature&&this.content.sections.some(s=>s.blocks.some(b=>b.type==='signature'))){this.error='Dieser Inhalt enthält eine zweite Unterschrift. Entfernen Sie zuerst den bisherigen Unterschriftsblock.';this.libraryOpen=false;return;}
            if(snippet.kind==='section'){this.content.sections.push(content);this.selectSection(this.content.sections.length-1);}
            else {this.section.blocks.push(content);this.selectBlock(content);}
            this.libraryOpen=false;this.changed();this.$nextTick(()=>this.sortables());
        },
        videoEmbed(url) {
            try{const u=new URL(url);if(['youtube.com','www.youtube.com','m.youtube.com','youtu.be'].includes(u.hostname)){const id=u.hostname==='youtu.be'?u.pathname.slice(1):(u.searchParams.get('v')||u.pathname.split('/').pop());if(/^[\w-]{11}$/.test(id))return'https://www.youtube-nocookie.com/embed/'+id;}if(['vimeo.com','www.vimeo.com'].includes(u.hostname)&&/^\/\d+$/.test(u.pathname))return'https://player.vimeo.com/video'+u.pathname;}catch{}return'';
        },
    };
}

export function richEditorComponent(block,onChange) {
    let editor;
    return {
        init(){editor=new Editor({element:this.$refs.text,extensions:[StarterKit.configure({heading:{levels:[2,3]},link:{openOnClick:false}})],content:block.html||'<p></p>',editorProps:{handleDOMEvents:{dragenter:preventLayoutDrop,dragover:preventLayoutDrop,drop:preventLayoutDrop}},onUpdate:({editor})=>{block.html=editor.getHTML();onChange();}});},
        destroy(){editor?.destroy();},
        command(command){
            const chain=editor.chain().focus();
            if(command==='bold')chain.toggleBold().run();
            if(command==='italic')chain.toggleItalic().run();
            if(command==='h2')chain.toggleHeading({level:2}).run();
            if(command==='h3')chain.toggleHeading({level:3}).run();
            if(command==='bullet')chain.toggleBulletList().run();
            if(command==='ordered')chain.toggleOrderedList().run();
            if(command==='quote')chain.toggleBlockquote().run();
            if(command==='undo')chain.undo().run();
            if(command==='redo')chain.redo().run();
            if(command==='link'){const url=prompt('Link-Adresse (https:// …)',editor.getAttributes('link').href||'https://');if(url===null)return;if(!url)chain.unsetLink().run();else if(/^(https?:\/\/|mailto:)/i.test(url))chain.extendMarkRange('link').setLink({href:url}).run();}
        },
    };
}
