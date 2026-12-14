import {api,httpsOrigin} from './api.js';
let cache=null, pending=null, epoch=0;
async function counts() {
  if(cache && Date.now()-cache.time<20000) return cache.data;
  if(pending) return pending;
  const current=epoch;
  const task=api('counts').then(r=>{if(current===epoch) cache={time:Date.now(),data:r.counts}; return r.counts;}).finally(()=>{if(pending===task) pending=null;});
  pending=task; return task;
}
async function refresh(tabId) {
  try {
    const t=await chrome.tabs.get(tabId), origin=httpsOrigin(t.url);
    await chrome.action.setBadgeText({tabId,text:''});
    if (!origin || t.incognito) return;
    const n=(await counts())[origin]||0;
    if (httpsOrigin((await chrome.tabs.get(tabId)).url)!==origin) return;
    await chrome.action.setBadgeBackgroundColor({tabId,color:'#4847a7'});
    await chrome.action.setBadgeText({tabId,text:n?String(Math.min(n,99))+(n>99?'+':''):''});
  } catch {try{await chrome.action.setBadgeText({tabId,text:''});}catch{}}
}
async function active(){for(const t of await chrome.tabs.query({active:true})) if(t.id!==undefined) refresh(t.id);}
chrome.tabs.onActivated.addListener(({tabId})=>refresh(tabId));
chrome.tabs.onUpdated.addListener((id,change,tab)=>{if(tab.active && (change.url||change.status==='complete'))refresh(id);});
chrome.windows.onFocusChanged.addListener(()=>active());
chrome.storage.onChanged.addListener(()=>{epoch++;cache=null;pending=null;active();});
chrome.permissions.onRemoved.addListener(()=>{epoch++;cache=null;pending=null;active();});
chrome.runtime.onStartup.addListener(active);
chrome.runtime.onInstalled.addListener(active);
chrome.runtime.onMessage.addListener((message,sender)=>{
  if(sender.id!==chrome.runtime.id || sender.url!==chrome.runtime.getURL('popup.html'))return;
  if(message?.type==='refresh'){epoch++;cache=null;pending=null;active();}
});
