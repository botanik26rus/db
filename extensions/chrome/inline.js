(() => {
  if(globalThis.__ppInline) {globalThis.__ppInline.refresh();return;}
  const CSS_TEXT="*{box-sizing:border-box}:host{font:13px/1.45 system-ui,sans-serif;color-scheme:light dark;--surface:#fff;--border:#e0e5ed;--text:#17233a;--muted:#52617a;--tint:#eef0ff}@media(prefers-color-scheme:dark){:host{--surface:#1a2230;--border:#344053;--text:#eef2fa;--muted:#a9b5c9;--tint:#2d3357}}.pp-card{background:var(--surface);color:var(--text);border:1px solid var(--border);border-radius:12px;padding:11px;box-shadow:0 8px 28px #0003;font:13px/1.45 system-ui,sans-serif}.pp-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}.pp-head strong{font-weight:650}.pp-close{background:none;border:0;color:var(--muted);cursor:pointer;font:20px/1 system-ui;padding:0 3px}.pp-status{font-size:12px;color:var(--muted);overflow-wrap:anywhere}.pp-status:not(:empty){margin-top:7px}button:focus-visible,input:focus-visible{outline:2px solid #6366f1}.pp-row{display:flex;align-items:flex-start;gap:7px;min-width:0}.pp-combo{position:relative;flex:1;min-width:0}.pp-input{box-sizing:border-box;width:100%;height:38px;border:1px solid var(--border);border-radius:8px;padding:8px 31px 8px 10px;background:var(--surface);color:var(--text);font:inherit;text-overflow:ellipsis;outline-offset:1px}.pp-toggle{position:absolute;right:3px;top:3px;width:28px;height:32px;min-height:0;padding:0;border:0;border-radius:6px;background:transparent;color:var(--muted);font:inherit;font-size:18px;cursor:pointer}.pp-fill{flex:none;height:38px;min-height:0;padding:0 12px;border:0;border-radius:8px;background:#4847a7;color:white;font:inherit;font-weight:650;cursor:pointer}.pp-fill:disabled{opacity:.5;cursor:default}.pp-list{position:absolute;top:calc(100% + 4px);left:0;right:0;max-height:180px;overflow:auto;z-index:10;background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:4px;box-shadow:0 5px 16px #0002}.pp-list[hidden]{display:none!important}.pp-option{display:block;width:100%;min-height:32px;height:auto;text-align:left;padding:7px 8px;overflow-wrap:anywhere;border:0;background:transparent;color:var(--text);font:inherit;border-radius:5px;cursor:pointer}.pp-option:hover,.pp-option[aria-selected=true]{background:var(--tint)}.pp-empty{padding:7px;color:var(--muted)}\n";
  const origin=location.origin;
  if(window.top!==window||!['https:','http:'].includes(location.protocol))return;
  let host=null, anchor=null, picker=null, status=null, heading=null, lastKey='', timer=null, dismissed=false, loading=false, lastFetch=0, current=[], finished=false;
  const send=(type,extra={})=>chrome.runtime.sendMessage({type,...extra});
  function find(){try{const result=globalThis.__ppInspectOrFill?.(origin,null,null,'auto',true);return result?.ok?result.anchor:null;}catch{return null;}}
  function hide(){if(host){host.hidden=true;host.style.display='none';}}
  function position(){
    if(!host||host.hidden||!anchor)return;
    const r=anchor.getBoundingClientRect(), w=Math.min(395,Math.max(1,innerWidth-24));
    host.style.width=w+'px';const h=host.offsetHeight;
    // Prefer beside the login form on desktop; fall back to above/below on narrow screens.
    const form=(anchor.form||anchor).getBoundingClientRect();
    let x,y;
    if(form.right+w+24<=innerWidth){x=form.right+12;y=r.top;}
    else if(form.left-w-24>=0){x=form.left-w-12;y=r.top;}
    else {x=r.left;y=r.bottom+h+200<=innerHeight?r.bottom+8:r.top-h-8;}
    host.style.left=Math.max(12,Math.min(innerWidth-w-12,x))+'px';
    host.style.top=Math.max(12,Math.min(innerHeight-h-12,y))+'px';
  }
  function mount(){host=document.createElement('div');host.style.cssText='all:initial;position:fixed;z-index:2147483647;display:block;box-sizing:border-box;';
    const shadow=host.attachShadow({mode:'closed'});const style=document.createElement('style');style.textContent=CSS_TEXT;const card=document.createElement('section');card.className='pp-card';const top=document.createElement('div');top.className='pp-head';heading=document.createElement('strong');const close=document.createElement('button');close.type='button';close.className='pp-close';close.textContent='×';close.setAttribute('aria-label','Закрыть');close.onclick=e=>{if(e.isTrusted){dismissed=true;hide();}};top.append(heading,close);picker=document.createElement('div');status=document.createElement('div');status.className='pp-status';status.setAttribute('role','status');card.append(top,picker,status);shadow.append(style,card);document.documentElement.append(host);
  }
  function render(rows){current=rows;if(!rows.length){lastKey='';hide();return;}if(!host||!host.isConnected){mount();lastKey='';}const key=JSON.stringify(rows);if(lastKey!==key){lastKey=key;heading.textContent='Учётные записи · '+rows.length;status.textContent=location.protocol==='http:'?'Заполнение доступно только через HTTPS.':'';globalThis.__ppPicker(picker,rows,async a=>{status.textContent='Заполнение…';try{const r=await send('inline-fill',{source:a.source,id:a.id});if(!r?.ok)throw new Error(r?.error||'Не удалось заполнить форму.');status.textContent=r.mode==='login'?'Логин заполнен. Продолжите вход.':'Данные заполнены.';finished=true;hide();}catch(e){status.textContent=e.message||'Ошибка заполнения.';}},{disabled:location.protocol!=='https:'});}if(!dismissed&&!finished){host.hidden=false;host.style.display='block';position();}}
  async function scan(force=false){if(document.hidden)return false;const a=find();if(a!==anchor){anchor=a;dismissed=false;finished=false;}if(!anchor){hide();return false;}if(dismissed||finished){hide();return false;}if(loading)return !!anchor;if(!force&&lastFetch&&Date.now()-lastFetch<25000){if(current.length)render(current);return !!current.length;}loading=true;try{const r=await send('inline-matches');lastFetch=Date.now();if(!r?.ok){current=[];lastKey='';hide();return false;}if(find()&&anchor){render(r.accounts||[]);return !!current.length;}return false;}catch{current=[];lastKey='';hide();return false;}finally{loading=false;}}
  function schedule(){if(timer)return;timer=setTimeout(()=>{timer=null;scan();},180);}
  const observer=new MutationObserver(records=>{if(records.some(r=>r.target!==host))schedule();});observer.observe(document.documentElement,{subtree:true,childList:true,attributes:true,attributeFilter:['type','class','style','hidden','disabled','readonly','autocomplete']});
  addEventListener('scroll',position,true);addEventListener('resize',position);document.addEventListener('visibilitychange',()=>{if(!document.hidden)scan(true);else hide();});document.addEventListener('focusin',schedule);setInterval(()=>scan(true),30000);
  chrome.runtime.onMessage.addListener((m,s,respond)=>{
    if(s.id!==chrome.runtime.id)return;
    if(m?.type==='inline-refresh'){lastFetch=0;current=[];lastKey='';hide();scan(true);}
    if(m?.type==='inline-show'){
      dismissed=false;finished=false;lastFetch=0;
      scan(true).then(found=>respond(found?{ok:true}:{ok:false,error:'Форма входа не найдена или нет доступных аккаунтов. Откройте страницу входа.'}));
      return true;
    }
  });
  globalThis.__ppInline={refresh:()=>scan(true)};scan(true);
})();
