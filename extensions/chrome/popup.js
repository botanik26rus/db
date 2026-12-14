import {api,httpsOrigin,panelOrigin} from './api.js';
import {inspectOrFill} from './form.js';
const $=id=>document.getElementById(id);
let tab,origin,busy=false,generation=0;
function text(tag,value,cls){const node=document.createElement(tag);node.textContent=value;if(cls)node.className=cls;return node;}
function message(value,kind='error'){const e=$('message');e.textContent=value;e.hidden=!value;e.className='message '+kind;}
function setBusy(value){busy=value;for(const b of document.querySelectorAll('#accounts button,#reload'))b.disabled=value;}
async function fill(account,identifier){
  if(busy)return;setBusy(true);message('');
  try {
    const [active]=await chrome.tabs.query({active:true,currentWindow:true});
    if(active?.id!==tab.id||httpsOrigin(active.url)!==origin)throw new Error('Вкладка изменилась. Обновите список.');
    const [probe]=await chrome.scripting.executeScript({target:{tabId:tab.id},world:'ISOLATED',func:inspectOrFill,args:[origin]});
    if(!probe?.result?.ok||!probe.documentId)throw new Error(probe?.result?.error||'Форма недоступна.');
    const mode=probe.result.mode;
    let credential;
    if(mode==='login'){
      const list=await api('matches',{origin});
      const found=list.accounts.find(a=>a.source===account.source&&a.id===account.id);
      if(!found)throw new Error('Доступ отключён или удалён.');
      credential={login:found.login,email:found.email};
    } else credential=await api('reveal',{origin,source:account.source,id:account.id});
    const now=await chrome.tabs.get(tab.id);
    if(httpsOrigin(now.url)!==origin||!now.active)throw new Error('Вкладка изменилась.');
    const [filled]=await chrome.scripting.executeScript({target:{tabId:tab.id,documentIds:[probe.documentId]},world:'ISOLATED',func:inspectOrFill,args:[origin,credential,mode,identifier]});
    credential=null;
    if(!filled?.result?.ok)throw new Error(filled?.result?.error||'Не удалось заполнить форму.');
    message(mode==='login'?'Логин заполнен. Перейдите к вводу пароля и снова выберите аккаунт.':'Данные заполнены. Проверьте форму и войдите самостоятельно.','success');
  }catch(e){message(e.message||'Ошибка заполнения.');}finally{setBusy(false);}
}
function render(a){const card=document.createElement('article');card.className='surface account';card.append(text('div',a.source_label,'eyebrow'),text('strong',a.label),text('div',a.login,'login'));if(a.email&&a.email!==a.login)card.append(text('div',a.email,'muted'));const row=document.createElement('div');row.className='buttons';const btn=text('button','Заполнить','primary');btn.addEventListener('click',()=>fill(a,'auto'));row.append(btn);if(a.email&&a.email!==a.login){const b=text('button','Через email','secondary');b.addEventListener('click',()=>fill(a,'email'));row.append(b);}card.append(row);$('accounts').append(card);}
async function load(){
  if(busy)return;const id=++generation;setBusy(true);message('');$('accounts').replaceChildren();$('login').hidden=true;$('count').textContent='';$('status').textContent='Проверка сессии…';
  try {
    [tab]=await chrome.tabs.query({active:true,currentWindow:true});origin=httpsOrigin(tab?.url);$('site').textContent=origin||'Недоступный адрес';
    const session=await api('session');if(id!==generation)return;$('status').textContent='Подключено · '+session.user;
    if(!origin||tab.incognito){message('Откройте обычную HTTPS-страницу входа.','info');return;}
    const list=await api('matches',{origin});if(id!==generation)return;
    $('count').textContent='Найдено: '+list.accounts.length;
    if(!list.accounts.length)message('Нет подходящих записей. Проверьте адрес входа в панели.','info');
    for(const a of list.accounts)render(a);
    await chrome.action.setBadgeText({tabId:tab.id,text:list.accounts.length?String(Math.min(99,list.accounts.length))+(list.accounts.length>99?'+':''):''});
  } catch(e){$('status').textContent='Не подключено';message(e.message||'Ошибка подключения.');$('login').hidden=false;}
  finally{setBusy(false);}
}
$('settings').onclick=()=>chrome.runtime.openOptionsPage();$('reload').onclick=load;$('login').onclick=async()=>{try{const base=await panelOrigin();await chrome.tabs.create({url:base+'/admin'});}catch{await chrome.runtime.openOptionsPage();}};
$('time').textContent=new Intl.DateTimeFormat('ru-RU',{timeZone:'Europe/Moscow',hour:'2-digit',minute:'2-digit'}).format(new Date())+' МСК';
load();
