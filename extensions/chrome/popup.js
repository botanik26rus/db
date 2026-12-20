import {api,siteOrigin,panelOrigin,sitePermission} from './api.js';
const $=id=>document.getElementById(id);
let tab,origin,busy=false;
function message(value,kind='error'){const e=$('message');e.textContent=value;e.hidden=!value;e.className='message '+kind;}
function setBusy(value){busy=value;for(const b of document.querySelectorAll('#allow,#show,#reload'))b.disabled=value;}
async function show(){
  if(!origin||!tab||busy)return;
  setBusy(true);message('Проверка формы на странице…','info');
  try{
    const r=await chrome.runtime.sendMessage({type:'show-inline',tabId:tab.id,origin});
    if(!r?.ok)throw new Error(r?.error||'Не удалось показать выбор на странице.');
    window.close();
  }catch(e){message(e.message||'Ошибка показа.');}finally{setBusy(false);}
}
$('allow').onclick=async()=>{
  if(!origin||busy)return;
  try{
    if(!await chrome.permissions.request({origins:[sitePermission(origin)]})){message('Доступ не разрешён.');return;}
    $('allow').hidden=true;$('show').hidden=false;await show();
  }catch(e){message(e.message);}
};
$('show').onclick=show;
async function load(){
  if(busy)return;setBusy(true);message('');$('login').hidden=true;$('allow').hidden=true;$('show').hidden=true;$('count').textContent='';$('status').textContent='Проверка сессии…';
  try {
    [tab]=await chrome.tabs.query({active:true,currentWindow:true});origin=siteOrigin(tab?.url);$('site').textContent=origin||'Недоступный адрес';
    const session=await api('session');$('status').textContent='Подключено · '+session.user;
    if(!origin||tab.incognito||origin===await panelOrigin()){message('Откройте страницу входа в веб-почту.','info');return;}
    const {counts}=await api('counts');
    const count=counts[origin]||0;
    $('count').textContent='Найдено: '+count;
    if(!count){message('Нет подходящих ящиков. Проверьте адрес веб-почты у почтового домена.','info');return;}
    const allowed=await chrome.permissions.contains({origins:[sitePermission(origin)]});
    $('allow').hidden=allowed;$('show').hidden=!allowed;
    message(!origin.startsWith('https://')?'Заполнение доступно только через HTTPS.':allowed?'Выбор ящика появляется прямо на странице входа.':'Однократно разрешите показ на этом сайте.','info');
  }catch(e){$('status').textContent='Не подключено';message(e.message||'Ошибка подключения.');$('login').hidden=false;}finally{setBusy(false);}
}
$('settings').onclick=()=>chrome.runtime.openOptionsPage();$('reload').onclick=load;
$('login').onclick=async()=>{try{const base=await panelOrigin();await chrome.tabs.create({url:base+'/admin'});}catch{await chrome.runtime.openOptionsPage();}};
$('time').textContent=new Intl.DateTimeFormat('ru-RU',{timeZone:'Europe/Moscow',hour:'2-digit',minute:'2-digit'}).format(new Date())+' МСК';
load();
