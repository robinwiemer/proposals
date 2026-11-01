import { totalsByPeriod } from './pricing.js';

const eventId=()=>crypto.randomUUID?.()||'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{const r=Math.random()*16|0;return(c==='x'?r:(r&3|8)).toString(16)});
export function publicDocument() {
    let timer,observer,hashChange,lastTick=Date.now(),activeSection=null,canvas,context,drawing=false,lastPoint=null,changeNumber=0,inFlight=false;
    const visibleSections=new Map();
    const config=JSON.parse(document.getElementById('document-config').textContent);
    return {
        ...config, pending:false, error:'', selectionError:false, consent:false, name:config.recipientName||'',
        method:'typed', hasDrawing:false, submitting:false, declineOpen:false, reason:'',
        currentPanel:'cover',
        get showCover() { return this.currentPanel==='cover'; },
        init() {
            hashChange=()=>this.showPanel();
            window.addEventListener('hashchange',hashChange);
            this.showPanel(Boolean(window.location.hash));
            if(this.track) {
                this.trackEvent('opened');
                if(this.continuousScroll) {
                    observer=new IntersectionObserver(entries=>{
                        if(this.showCover)return;
                        entries.forEach(entry=>visibleSections.set(entry.target.id,entry.isIntersecting?entry.intersectionRatio:0));
                        activeSection=[...visibleSections.entries()].filter(([,ratio])=>ratio>0).sort((a,b)=>b[1]-a[1])[0]?.[0]||null;
                    },{threshold:[0,.1,.25,.5,.75,1]});
                    this.observeSections();
                }
                timer=setInterval(()=>{const now=Date.now();const seconds=Math.min(30,Math.round((now-lastTick)/1000));lastTick=now;if(!this.showCover&&!document.hidden&&document.hasFocus()&&activeSection&&seconds>0)this.trackEvent('section',{section_id:activeSection.replace('section-',''),seconds});},15000);
            }
            this.$nextTick(()=>{
                canvas=this.$refs.signatureCanvas;
                if(canvas){canvas.width=1000;canvas.height=360;context=canvas.getContext('2d');context.lineWidth=3;context.lineCap='round';context.lineJoin='round';context.strokeStyle='#234d37';}
            });
        },
        destroy(){clearInterval(timer);observer?.disconnect();if(hashChange)window.removeEventListener('hashchange',hashChange);},
        observeSections() {
            observer?.disconnect();visibleSections.clear();
            this.$nextTick(()=>{
                if(!this.showCover)this.$root.querySelectorAll('[data-section]').forEach(element=>observer?.observe(element));
            });
        },
        navigate(event) {
            if(event.button!==0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)return;
            event.preventDefault();
            const hash=event.currentTarget.hash;
            if(window.location.hash!==hash)window.history.pushState(null,'',hash);
            this.showPanel();
        },
        showPanel(scroll=true) {
            let id;
            try { id=decodeURIComponent(window.location.hash.slice(1)); } catch { id=''; }
            let target=document.getElementById(id);
            if(!target || !this.$root.contains(target) || !target.closest('[data-document-panel]'))target=this.$root.querySelector('[data-document-panel]');
            if(!target)return;
            const panel=target.closest('[data-document-panel]');
            this.currentPanel=panel.id;
            activeSection=!this.continuousScroll&&panel.hasAttribute('data-section')?panel.id:null;
            if(this.continuousScroll)this.observeSections();
            lastTick=Date.now();
            if(scroll)this.$nextTick(()=>{
                target.scrollIntoView({behavior:'instant',block:'start'});
                panel.focus({preventScroll:true});
            });
        },
        money(cents){return new Intl.NumberFormat('de-DE',{style:'currency',currency:this.currency}).format(cents/100);},
        tableTotals(blockId){return totalsByPeriod(Object.values(this.totals.lines).filter(line=>line.block_id===blockId));},
        async trackEvent(type,extra={}){try{await window.proposalsRequest(this.eventUrl,{id:eventId(),type,version:this.version,...extra});}catch{/* Tracking never interrupts the document. */}},
        toggle(id,checked,blockId,kind) {
            if(!this.interactive)return;
            if(kind==='choice') {
                const choiceIds=this.choices[blockId]||[];
                this.selection.selected=this.selection.selected.filter(value=>!choiceIds.includes(value));
            } else this.selection.selected=this.selection.selected.filter(value=>value!==id);
            if(checked)this.selection.selected.push(id);
            this.recalculate();
        },
        async recalculate() {
            changeNumber++;this.pending=true;this.error='';this.selectionError=false;
            if(inFlight)return;
            do {
                const ownChange=changeNumber;inFlight=true;
                const selection=JSON.parse(JSON.stringify(this.selection));
                try {
                    const result=await window.proposalsRequest(this.selectionUrl,{version:this.version,selection});
                    if(ownChange===changeNumber){this.totals=result;this.selection=result.selection;}
                } catch(e) {this.error=e.message;this.selectionError=true;inFlight=false;this.pending=false;return;}
                inFlight=false;
                if(ownChange===changeNumber)break;
            } while(true);
            this.pending=false;
        },
        point(event){const box=canvas.getBoundingClientRect();return{x:(event.clientX-box.left)*canvas.width/box.width,y:(event.clientY-box.top)*canvas.height/box.height};},
        startDraw(event){if(!canvas||!context)return;event.preventDefault();drawing=true;lastPoint=this.point(event);canvas.setPointerCapture(event.pointerId);},
        draw(event){if(!drawing||!context)return;event.preventDefault();const point=this.point(event);context.beginPath();context.moveTo(lastPoint.x,lastPoint.y);context.lineTo(point.x,point.y);context.stroke();lastPoint=point;this.hasDrawing=true;},
        endDraw(){drawing=false;lastPoint=null;},
        clearDrawing(){context?.clearRect(0,0,canvas.width,canvas.height);this.hasDrawing=false;},
        async accept(){
            if(!this.canSign||this.pending||this.selectionError||this.submitting)return;
            if(this.method==='drawn'&&!this.hasDrawing){this.error='Bitte zeichnen Sie zunächst Ihre Unterschrift.';return;}
            this.submitting=true;this.error='';
            try{const result=await window.proposalsRequest(this.acceptUrl,{version:this.version,selection:this.selection,consent:this.consent,name:this.name,method:this.method,drawing:this.method==='drawn'?canvas.toDataURL('image/png'):null});window.location.href=result.redirect;}
            catch(e){this.error=e.message;this.submitting=false;}
        },
        async decline(){
            if(this.submitting)return;this.submitting=true;this.error='';
            try{const result=await window.proposalsRequest(this.declineUrl,{version:this.version,reason:this.reason});window.location.href=result.redirect;}
            catch(e){this.error=e.message;this.submitting=false;this.declineOpen=false;}
        },
    };
}
