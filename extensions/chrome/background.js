import {api,siteOrigin,panelOrigin,sitePermission} from './api.js';
import './form.js';
const inspectOrFill=globalThis.__ppInspectOrFill;
let cache=null,pending=null,epoch=0;
async function counts(){
  if(cache&&Date.now()-cache.time<20000)return cache.data;
  if(pending)return pending;
  const current=epoch;
  const task=api('counts').then(r=>{if(current===epoch)cache={time:Date.now(),data:r.counts};return r.counts;}).finally(()=>{if(pending===task)pending=null;});
  pending=task;return task;
}
async function refresh(tabId,{show=false}={}){
  try{
    const t=await chrome.tabs.get(tabId), origin=siteOrigin(t.url);
    await chrome.action.setBadgeText({tabId,text:''});
    if(!origin||t.incognito)return {ok:false,error:'Откройте сайт в обычной вкладке.'};
    let n=(await counts())[origin]||0;
    if(!n && cache){cache=null;n=(await counts())[origin]||0;}
    const now=await chrome.tabs.get(tabId);
    if(siteOrigin(now.url)!==origin||now.incognito)return {ok:false,error:'Вкладка изменилась.'};
    await chrome.action.setBadgeBackgroundColor({tabId,color:'#4847a7'});
    await chrome.action.setBadgeText({tabId,text:n?String(Math.min(n,99))+(n>99?'+':''):''});
    if(!n){try{await chrome.tabs.sendMessage(tabId,{type:'inline-refresh'},{frameId:0});}catch{}return {ok:false,error:'Нет подходящих учётных записей.'};}
    if(!now.active||origin===await panelOrigin())return {ok:false,error:'Откройте активную вкладку сайта.'};
    if(!await chrome.permissions.contains({origins:[sitePermission(origin)]}))return {ok:false,error:'Разрешите показ окна на этом сайте.'};
    // Only the active, permitted matching site gets injected, in the isolated world.
    const [injected]=await chrome.scripting.executeScript({target:{tabId},world:'ISOLATED',files:['form.js','picker.js','inline.js']});
    if(show&&injected?.documentId){
      return await chrome.tabs.sendMessage(tabId,{type:'inline-show'},{documentId:injected.documentId});
    }
    return {ok:true};
  }catch(e){try{await chrome.action.setBadgeText({tabId,text:''});await chrome.tabs.sendMessage(tabId,{type:'inline-refresh'},{frameId:0});}catch{}return {ok:false,error:e.message||'Не удалось показать выбор на странице.'};}
}
async function active(){for(const t of await chrome.tabs.query({active:true}))if(t.id!==undefined)refresh(t.id);}
function invalidate(){epoch++;cache=null;pending=null;active();}
chrome.tabs.onActivated.addListener(({tabId})=>refresh(tabId));
chrome.tabs.onUpdated.addListener((id,change,tab)=>{if(tab.active&&(change.url||change.status==='complete'))refresh(id);});
chrome.windows.onFocusChanged.addListener(()=>active());
chrome.storage.onChanged.addListener(invalidate);
chrome.permissions.onRemoved.addListener(invalidate);
chrome.permissions.onAdded.addListener(invalidate);
chrome.runtime.onStartup.addListener(active);
chrome.runtime.onInstalled.addListener(active);
async function inlineRequest(message,sender){
  const origin=siteOrigin(sender.url),tabId=sender.tab?.id,doc=sender.documentId;
  if(!origin||tabId===undefined||!doc||sender.frameId!==0||sender.tab.incognito||sender.documentLifecycle!=='active')throw new Error('Вкладка недоступна.');
  const check=async()=>{const t=await chrome.tabs.get(tabId);if(!t.active||t.incognito||siteOrigin(t.url)!==origin||origin===await panelOrigin()||!await chrome.permissions.contains({origins:[sitePermission(origin)]}))throw new Error('Адрес или разрешение вкладки изменились.');};
  await check();
  const target={tabId,documentIds:[doc]};
  if(message.type==='inline-matches'){
    const list=await api('matches',{origin});await check();
    // Never return passwords to the selector.
    return {ok:true,accounts:list.accounts.map(a=>({source:a.source,id:a.id,label:a.label,source_label:a.source_label,login:a.login,email:a.email}))};
  }
  if(!origin.startsWith('https://'))throw new Error('Заполнение доступно только через HTTPS.');
  if(!['email','website','vk','ok'].includes(message.source)||!Number.isSafeInteger(message.id)||message.id<1)throw new Error('Некорректная учётная запись.');
  const [probe]=await chrome.scripting.executeScript({target,world:'ISOLATED',func:inspectOrFill,args:[origin]});
  if(!probe?.result?.ok)throw new Error(probe?.result?.error||'Форма недоступна.');
  const mode=probe.result.mode;
  let credential;
  if(mode==='login'){
    const list=await api('matches',{origin});const found=list.accounts.find(a=>a.source===message.source&&a.id===message.id);
    if(!found)throw new Error('Доступ отключён или удалён.');credential={login:found.login,email:found.email};
  }else credential=await api('reveal',{origin,source:message.source,id:message.id});
  await check();
  const [result]=await chrome.scripting.executeScript({target,world:'ISOLATED',func:inspectOrFill,args:[origin,credential,mode,message.source==='email'?'email':'auto']});credential=null;
  if(!result?.result?.ok)throw new Error(result?.result?.error||'Не удалось заполнить форму.');
  return {ok:true,mode};
}
chrome.runtime.onMessage.addListener((message,sender,respond)=>{
  if(sender.id!==chrome.runtime.id)return;
  if(message?.type==='refresh'&&[chrome.runtime.getURL('popup.html'),chrome.runtime.getURL('options.html')].includes(sender.url)){invalidate();return;}
  if(message?.type==='show-inline'&&sender.url===chrome.runtime.getURL('popup.html')){
    (async()=>{const [tab]=await chrome.tabs.query({active:true,currentWindow:true});if(tab?.id!==message.tabId||siteOrigin(tab.url)!==message.origin)return {ok:false,error:'Вкладка изменилась.'};epoch++;cache=null;pending=null;return refresh(tab.id,{show:true});})().then(respond,e=>respond({ok:false,error:e.message}));return true;
  }
  if(!['inline-matches','inline-fill'].includes(message?.type)||!sender.tab)return;
  inlineRequest(message,sender).then(respond,e=>respond({ok:false,error:e.message||'Ошибка подключения.'}));return true;
});
