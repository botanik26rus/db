import {api,httpsOrigin,permissionFor,panelOrigin} from './api.js';
const $=id=>document.getElementById(id);
function status(s,kind='info'){$('status').textContent=s;$('status').className='message '+kind;}
async function test(){try{const s=await api('session');status('Подключено: '+s.user+'. Вход через текущую сессию.','success');}catch(e){status(e.message,'error');}}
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
$('disconnect').onclick=async()=>{const {panel}=await chrome.storage.local.get('panel');await chrome.storage.local.remove('panel');if(panel)await chrome.permissions.remove({origins:[permissionFor(panel)]});$('panel').value='';status('Отключено. Сессия самой панели не изменена.');};
const {panel}=await chrome.storage.local.get('panel');if(panel){$('panel').value=panel;test();}
