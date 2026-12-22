// Shared self-contained function: classic content script and service-worker import.
(() => {
if (globalThis.__ppInspectOrFill) return;
globalThis.__ppInspectOrFill = function inspectOrFill(origin, credentials=null, expectedMode=null, identifier='auto', anchorOnly=false) {
  if (location.origin!==origin || (location.protocol!=='https:' && !(anchorOnly && location.protocol==='http:'))) return {ok:false,error:'Адрес вкладки изменился.'};
  const visible=e=>!e.disabled&&!e.readOnly&&e.getClientRects().length>0&&getComputedStyle(e).visibility==='visible'&&getComputedStyle(e).display!=='none'&&getComputedStyle(e).opacity!=='0';
  const inputs=[...document.querySelectorAll('input')].filter(visible);
  const passwords=inputs.filter(e=>e.type==='password');
  const current=passwords.filter(e=>!e.autocomplete.includes('new-password'));
  if(passwords.length>1 || passwords.length!==current.length) return {ok:false,error:'Несколько полей пароля или форма регистрации. Заполнение отключено.'};
  const pwd=current[0]||null;
  const isLogin=e=>['text','email','tel'].includes(e.type) && !/one-time-code|new-password|cc-/.test(e.autocomplete) && !/search|captcha|otp|code|pin|token/i.test(e.name+' '+e.id);
  const score=e=>{
    if(e.autocomplete.split(/\s+/).includes('username'))return 5;
    if(e.type==='email'||e.type==='tel'||/\b(email|tel)\b/.test(e.autocomplete))return 4;
    if(/login|user(name)?|email|phone|identifier|account/i.test(e.name+' '+e.id))return 3;
    return 0;
  };
  const candidates=inputs.filter(e=>isLogin(e)&&(!pwd || (pwd.form ? e.form===pwd.form : !e.form)));
  const ranked=candidates.map(e=>({e,s:score(e)})).sort((a,b)=>b.s-a.s);
  let login=null;
  if(ranked.length && ranked[0].s>0 && (ranked.length===1||ranked[0].s>ranked[1].s)) login=ranked[0].e;
  else if(pwd && candidates.length===1) login=candidates[0];
  else if(candidates.includes(document.activeElement)&&score(document.activeElement)>0)login=document.activeElement;
  else if(ranked.length>0 && ranked[0].s>0) return {ok:false,error:'Несколько полей логина. Выберите нужное поле на странице.'};
  if (!pwd&&!login) return {ok:false,error:'Форма входа не найдена. Откройте страницу авторизации.'};
  for(const field of [login,pwd].filter(Boolean)) if(field.form){
    const form=field.form;
    try { if(new URL(form.action,location.href).origin!==origin) return {ok:false,error:'Форма отправляет данные на другой адрес.'}; } catch {return {ok:false,error:'Неизвестный адрес формы.'};}
    if(pwd&&form.method.toLowerCase()==='get')return {ok:false,error:'Небезопасный способ отправки пароля (GET).'};
    // Submit buttons can override the form target or method.
    for(const button of form.querySelectorAll('[formaction],[formmethod]')) {
      if(button.hasAttribute('formaction') && new URL(button.getAttribute('formaction'),location.href).origin!==origin)return {ok:false,error:'Форма содержит внешнее действие.'};
      if(pwd&&button.getAttribute('formmethod')?.toLowerCase()==='get')return {ok:false,error:'Форма содержит небезопасное действие.'};
    }
  }
  const mode=pwd?(login?'both':'password'):'login';
  if(!pwd && login){
    // Avoid newsletter/search inputs on webmail hosts: recognize a login context.
    const context=[location.pathname,login.form?.id,login.form?.name,login.form?.action].join(' ');
    const identity=login.name+' '+login.id;
    if(!login.autocomplete.split(/\s+/).includes('username') && !/login|username|identifier|account|logon/i.test(identity) && !/login|sign.?in|auth|logon/i.test(context))
      return {ok:false,error:'Однозначная форма входа не найдена.'};
  }
  if(anchorOnly)return {ok:true,mode,anchor:pwd||login};
  if(!credentials)return {ok:true,mode};
  if(expectedMode!==mode)return {ok:false,error:'Форма изменилась. Выберите аккаунт ещё раз.'};
  if(pwd&&typeof credentials.password!=='string')return {ok:false,error:'Пароль недоступен.'};
  const value=identifier==='email'?credentials.email:identifier==='login'?credentials.login:(login&&(login.type==='email'||login.autocomplete.split(/\s+/).includes('email'))?credentials.email||credentials.login:credentials.login||credentials.email);
  if(login&&!value)return {ok:false,error:'Для этого поля нет подходящего логина.'};
  const set=(e,v)=>{Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(e,v);e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));};
  if(login){set(login,value);if(location.origin!==origin || !login.isConnected)return {ok:false,error:'Форма изменилась после заполнения логина.'};}
  if(pwd){if(!pwd.isConnected||!visible(pwd)||location.origin!==origin)return {ok:false,error:'Поле пароля изменилось.'};set(pwd,credentials.password);}
  return {ok:true,mode};
};
})();
