import {api,httpsOrigin,permissionFor,panelOrigin,sitePermission} from './api.js';
const $=id=>document.getElementById(id);
function status(s,kind='info'){$('status').textContent=s;$('status').className='message '+kind;}
async function test(){try{const s=await api('session');status('Подключено: '+s.user+'. Вход через текущую сессию.','success');await loadHosts();}catch(e){status(e.message,'error');clearHosts();}}
$('save').onclick=async()=>{
  const origin=httpsOrigin($('panel').value.trim());if(!origin){status('Введите корректный HTTPS-адрес.','error');return;}
  try{
    if(!await chrome.permissions.request({origins:[permissionFor(origin)]})){status('Доступ не разрешён.','error');return;}
    const {panel:old}=await chrome.storage.local.get('panel');
    await chrome.storage.local.set({panel:origin});$('panel').value=origin;
    if(old&&old!==origin&&permissionFor(old)!==permissionFor(origin))await chrome.permissions.remove({origins:[permissionFor(old)]});
    await test();
  }catch(e){status(e.message,'error');}
};
$('test').onclick=test;
$('open').onclick=async()=>{try{await chrome.tabs.create({url:(await panelOrigin())+'/admin'});}catch(e){status(e.message,'error');}};
$('disconnect').onclick=async()=>{const {panel}=await chrome.storage.local.get('panel');await chrome.storage.local.remove('panel');if(panel)await chrome.permissions.remove({origins:[permissionFor(panel)]});$('panel').value='';clearHosts();status('Отключено. Сессия самой панели не изменена.');};
let requestedHosts=[];
function hostStatus(s){$('hosts-status').textContent=s;}
function clearHosts(){requestedHosts=[];$('hosts-allow').disabled=true;hostStatus('Сначала подключитесь к панели.');}
async function loadHosts(){
  clearHosts();
  try{
    const {counts}=await api('counts');const base=await panelOrigin();
    const all=[...new Set(Object.keys(counts).filter(o=>o!==base&&counts[o]>0).map(sitePermission))];
    const missing=[];for(const p of all)if(!await chrome.permissions.contains({origins:[p]}))missing.push(p);
    requestedHosts=missing;$('hosts-allow').disabled=!missing.length;
    hostStatus(!all.length?'В панели нет настроенных хостов веб-почты.':missing.length?'Нужно разрешить: '+missing.map(p=>p.replace(/\/\*$/,'')).join(', '):'Все настроенные адреса разрешены.');
  }catch(e){hostStatus(e.message);}
}
$('hosts-refresh').onclick=loadHosts;
$('hosts-allow').onclick=async()=>{if(!requestedHosts.length)return;try{const ok=await chrome.permissions.request({origins:requestedHosts});if(!ok){hostStatus('Доступ не разрешён.');return;}await loadHosts();chrome.runtime.sendMessage({type:'refresh'}).catch(()=>{});}catch(e){hostStatus(e.message);}};
const {panel}=await chrome.storage.local.get('panel');if(panel){$('panel').value=panel;test();}
