import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import '../../extensions/chrome/form.js';

const inspect=globalThis.__ppInspectOrFill;
let fields=[];
class Input {
  constructor(type,name,autocomplete='',form=null){Object.assign(this,{type,name,id:name,autocomplete,form,disabled:false,readOnly:false,isConnected:true,events:[]});}
  getClientRects(){return [1];}
  set value(v){this.val=v;}
  get value(){return this.val;}
  dispatchEvent(e){this.events.push(e.type);}
}
globalThis.HTMLInputElement=Input;
globalThis.getComputedStyle=()=>({visibility:'visible',display:'block',opacity:'1'});
globalThis.location={origin:'https://mail.example.test',protocol:'https:',href:'https://mail.example.test/login',pathname:'/login'};
globalThis.document={querySelectorAll:()=>fields,activeElement:null};
const form={action:location.href,method:'post',querySelectorAll:()=>[],id:'login'};
const login=new Input('text','_user','username',form),pwd=new Input('password','_pass','current-password',form);
fields=[login,pwd];
assert.equal(inspect(location.origin,null,null,'email',true).anchor,pwd);
assert.deepEqual(inspect(location.origin),{ok:true,mode:'both'});
assert.equal(login.value,undefined);
assert.equal(inspect(location.origin,{email:'a@example.test',password:'fake-password'},'both','email').ok,true);
assert.equal(login.value,'a@example.test');assert.equal(pwd.value,'fake-password');
assert.deepEqual(pwd.events,['input','change']);
assert.equal(inspect('https://other.example.test').ok,false);
form.method='get';assert.equal(inspect(location.origin).ok,false);form.method='post';
form.action='https://other.example.test/';assert.equal(inspect(location.origin).ok,false);form.action=location.href;
fields=[login,pwd,new Input('password','repeat','new-password',form)];assert.equal(inspect(location.origin).ok,false);
fields=[login];assert.equal(inspect(location.origin).mode,'login');assert.equal(inspect(location.origin,null,null,'email',true).anchor,login);
fields=[new Input('email','newsletter','',null)];location.pathname='/inbox';assert.equal(inspect(location.origin).ok,false);
fields=[pwd];location.pathname='/login';assert.equal(inspect(location.origin).mode,'password');
location.protocol='http:';location.origin='http://mail.example.test';location.href=location.origin+'/login';form.action=location.href;
assert.equal(inspect(location.origin,null,null,'email',true).ok,true);assert.equal(inspect(location.origin,{password:'x'},'password').ok,false);
const popup=await readFile(new URL('../../extensions/chrome/popup.js',import.meta.url),'utf8');
assert(!popup.includes("api('reveal'"));assert(!popup.includes('__ppPicker'));assert(popup.includes("'show-inline'"));
console.log('PASS: shared form detection, explicit filling, origin/GET/registration safety, two-step login, HTTP restriction, popup-only activation');
