export function siteOrigin(value) {
  try { const u=new URL(value);return ['http:','https:'].includes(u.protocol)&&!u.username&&!u.password?u.origin:null; } catch{return null;}
}
export function httpsOrigin(value) {
  try { const u = new URL(value); return u.protocol === 'https:' && !u.username && !u.password ? u.origin : null; }
  catch { return null; }
}
export function permissionFor(origin) { return `https://${new URL(origin).hostname}/*`; }
export function sitePermission(origin) { const u=new URL(origin); if(!['http:','https:'].includes(u.protocol)) throw new Error('Некорректный адрес.'); return `${u.protocol}//${u.hostname}/*`; }
export async function panelOrigin() {
  const {panel} = await chrome.storage.local.get('panel');
  if (!panel || httpsOrigin(panel) !== panel) throw new Error('Укажите HTTPS-адрес панели в настройках.');
  if (!await chrome.permissions.contains({origins:[permissionFor(panel)]})) throw new Error('Разрешите доступ к панели в настройках.');
  return panel;
}
// All fetches stay within the configured origin. No redirects, no saved cookies/tokens.
async function request(base, path, body, csrf) {
  const headers = {'Accept':'application/json','X-Panel-Browser-Access':'1'};
  if (body !== undefined) { headers['Content-Type']='application/json'; headers['X-CSRF-TOKEN']=csrf; }
  const r = await fetch(base+'/admin/browser-access-api/'+path,{method:body===undefined?'GET':'POST',headers,body:body===undefined?undefined:JSON.stringify(body),credentials:'include',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(10000)});
  if (!r.ok) {const err=new Error(r.status===401?'Войдите в панель в этом профиле Chrome.':r.status===419?'Сессия панели истекла. Обновите страницу панели.':r.status===429?'Слишком много запросов. Повторите позже.':`Ошибка панели (${r.status}).`); err.status=r.status; throw err;}
  if (!r.headers.get('content-type')?.includes('application/json')) throw new Error('Панель вернула неожиданный ответ. Проверьте обновление проекта.');
  return r.json();
}
// Fallback for browser policies that block extension-origin session cookies.
// Runs in the isolated world of an already-open panel tab, not in the target website.
async function viaPanelTab(base, operation, body) {
  const tabs=await chrome.tabs.query({});
  const tab=tabs.find(t=>!t.incognito && httpsOrigin(t.url)===base && new URL(t.url).pathname.startsWith('/admin'));
  if (!tab) throw new Error('Откройте панель и войдите в неё. Если cookies ограничены, оставьте вкладку панели открытой.');
  const [result]=await chrome.scripting.executeScript({target:{tabId:tab.id},world:'ISOLATED',func:async (origin,op,payload)=>{
    if (location.origin!==origin) return {error:'Адрес панели изменился.'};
    const headers={'Accept':'application/json','X-Panel-Browser-Access':'1'};
    try {
      const s=await fetch(origin+'/admin/browser-access-api/session',{headers,credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(10000)});
      if (!s.ok) return {error:'Войдите в панель.',status:s.status};
      const session=await s.json();
      if (op==='session') return {data:{user:session.user,version:session.version}};
      if (session.version!==3) return {error:'Несовместимая версия API.'};
      const r=await fetch(origin+'/admin/browser-access-api/'+op,{method:'POST',headers:{...headers,'Content-Type':'application/json','X-CSRF-TOKEN':session.csrf},body:JSON.stringify(payload),credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(10000)});
      if (!r.ok) return {error:`Ошибка панели (${r.status}).`,status:r.status};
      return {data:await r.json()};
    } catch {return {error:'Не удалось связаться с панелью.'};}
  },args:[base,operation,body??{}]});
  if (!result?.result?.data) throw new Error(result?.result?.error||'Не удалось использовать сессию панели.');
  return result.result.data;
}
export async function api(op, body={}) {
  if (!['session','counts','matches','reveal'].includes(op)) throw new Error('Неизвестная операция.');
  const base=await panelOrigin();
  let session;
  try {session=await request(base,'session');}
  catch(e) {if (e.status && e.status!==401 && e.status!==419) throw e; return viaPanelTab(base,op,body);}
  if(session.version!==3) throw new Error('Несовместимая версия API панели.');
  if(op==='session') return {user:session.user,version:session.version};
  try { return await request(base,op,body,session.csrf); }
  catch(e) {if (e.status===401 || e.status===419 || !e.status && e.name==='TypeError') return viaPanelTab(base,op,body); throw e;}
}
