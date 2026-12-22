// Shared searchable account picker, in the popup or an isolated content script.
(() => {
  if(globalThis.__ppPicker) return;
  globalThis.__ppPicker = function(root, accounts, onFill, {disabled=false}={}) {
    root.replaceChildren();
    const el=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
    const row=el('div','pp-row'), wrap=el('div','pp-combo');
    const input=el('input','pp-input'); input.type='text';input.placeholder='Выберите аккаунт';input.autocomplete='off';input.spellcheck=false;input.setAttribute('role','combobox');input.setAttribute('aria-label','Поиск и выбор учётной записи');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-expanded','false');
    const toggle=el('button','pp-toggle','⌄');toggle.type='button';toggle.setAttribute('aria-label','Открыть список');
    const list=el('div','pp-list');list.id='pp-account-options';list.setAttribute('role','listbox');list.hidden=true;input.setAttribute('aria-controls',list.id);
    const fill=el('button','pp-fill','Заполнить');fill.type='button';
    const label=a=>String(a.label||(a.source==='email'?a.email:a.login)||a.email||'')+(a.source_label?' · '+a.source_label:'');
    let selected=accounts.length===1?accounts[0]:null, active=0, shown=[], busy=false;
    function sync(){fill.disabled=disabled||busy||!selected;}
    function close(){list.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');}
    function choose(a){selected=a;input.value=label(a);close();sync();}
    function draw(query=''){
      const q=query.trim().toLocaleLowerCase();shown=accounts.filter(a=>[label(a),a.login,a.email,a.label].some(v=>String(v||'').toLocaleLowerCase().includes(q)));active=0;list.replaceChildren();
      shown.forEach((a,i)=>{const n=el('button','pp-option',label(a));n.type='button';n.id='pp-account-option-'+i;n.setAttribute('role','option');n.setAttribute('aria-selected',String(i===active));n.tabIndex=-1;n.addEventListener('pointerdown',e=>e.preventDefault());n.addEventListener('click',e=>{if(e.isTrusted)choose(a);});list.append(n);});
      if(!shown.length)list.append(el('div','pp-empty','Ничего не найдено'));
      list.hidden=false;input.setAttribute('aria-expanded','true');highlight();
    }
    function highlight(){[...list.querySelectorAll('[role=option]')].forEach((n,i)=>n.setAttribute('aria-selected',String(i===active)));const n=list.children[active];if(shown.length&&n){input.setAttribute('aria-activedescendant',n.id);n.scrollIntoView({block:'nearest'});}else input.removeAttribute('aria-activedescendant');}
    input.addEventListener('focus',()=>draw(selected?'':input.value));
    input.addEventListener('input',e=>{if(!e.isTrusted)return;selected=null;sync();draw(input.value);});
    input.addEventListener('keydown',e=>{if(!e.isTrusted)return;if(e.key==='Escape'){e.preventDefault();e.stopPropagation();close();return;}if(['ArrowDown','ArrowUp','Enter'].includes(e.key)){e.preventDefault();e.stopPropagation();if(list.hidden){draw(selected?'':input.value);return;}if(e.key==='Enter'){if(shown[active])choose(shown[active]);return;}active=Math.max(0,Math.min(shown.length-1,active+(e.key==='ArrowDown'?1:-1)));highlight();}});
    toggle.addEventListener('click',e=>{if(!e.isTrusted)return;if(!list.hidden){close();return;}input.focus();draw('');});
    wrap.addEventListener('focusout',()=>queueMicrotask(()=>{if(!wrap.matches(':focus-within'))close();}));
    fill.addEventListener('click',async e=>{if(!e.isTrusted||!selected||busy||disabled)return;close();busy=true;sync();fill.textContent='…';try{await onFill(selected);}finally{busy=false;fill.textContent='Заполнить';sync();}});
    wrap.append(input,toggle,list);row.append(wrap,fill);root.append(row);if(selected)input.value=label(selected);sync();
  };
})();
