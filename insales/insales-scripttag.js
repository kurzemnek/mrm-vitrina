/*! MRM-Vitrina InSales ScriptTag Connector v1.0.0 | apps.insales.ru | MIT | 0 external calls */
(function(W,D){
'use strict';
if(!W||!D)return;
var CK='mrm_attr_v1',OF='order[fields_values_attributes][',
CL=['yclid','ysclid','vkclid','rb_clickid','gclid'],
UT=['utm_source','utm_medium','utm_campaign','utm_content','utm_term'],
asg=Object.assign;
function cln(v,m){return v?String(v).replace(/[\x00-\x1f\x7f<>"]/g,'').trim().slice(0,m||128):'';}
function rCk(n){
var m=(D.cookie||'').match(new RegExp('(?:^|;\\s*)'+n.replace(/\W/g,'\\$&')+'=([^;]*)'));
try{return m?decodeURIComponent(m[1]):'';}catch(e){return '';}
}
function gSt(){
var r=rCk(CK);
if(r){try{var p=JSON.parse(r);if(p&&typeof p==='object')return p;}catch(e){}}
return{v:1,f:null,l:null,ym_uid:''};
}
function sync(){
var loc=W.location||{},st=gSt(),now=Date.now()/1000|0,sp,i,k,v,ck={},utm=[],has=0;
try{sp=new URLSearchParams(loc.search||'');}catch(e){}
if(sp){
for(i=0;i<5;i++){
k=CL[i];v=cln(sp.get(k),128);if(v&&/^[\w.-]+$/.test(v)){ck[k]=v;has=1;}
k=UT[i];v=cln(sp.get(k),96);if(v){utm.push(k+'='+v);has=1;}
}
}
var ym=cln(rCk('_ym_uid')||(sp&&sp.get('ym_uid')),64);
if(ym&&/^[\w.-]+$/.test(ym))st.ym_uid=ym;
var tch=has?asg({ts:now},ck,utm.length?{utm:utm.join('&')}:{}):null;
var lnd=cln((loc.hostname||'')+(loc.pathname||'/'),240)||'/';
if(!st.f)st.f=tch?asg({landing:lnd},tch):{landing:lnd,ts:now};
else if(tch&&!st.f.utm&&!CL.some(function(c){return st.f[c];}))st.f=asg({landing:st.f.landing||lnd},tch);
if(tch)st.l=tch;else if(!st.l&&st.f)st.l={ts:st.f.ts};
D.cookie=CK+'='+encodeURIComponent(JSON.stringify(st))+'; Max-Age=7776000; Path=/; SameSite=Lax'+(loc.protocol==='https:'?'; Secure':'');
return st;
}
function gPl(st){
st=st||gSt();
var f=st.f||{},l=st.l||{},o={};
CL.forEach(function(c){if(f[c]||l[c])o['mrm_'+c]=f[c]||l[c];});
if(st.ym_uid)o.mrm_ym_uid=st.ym_uid;
if(f.utm)o.mrm_first_utm=f.utm;
if(l.utm||f.utm)o.mrm_last_utm=l.utm||f.utm;
if(f.landing)o.mrm_landing=f.landing;
return o;
}
function sHd(fm,n,v){
var e=fm.querySelector?fm.querySelector('input[name="'+n+'"]'):null;
if(!e&&D.createElement){e=D.createElement('input');e.type='hidden';e.name=n;fm.appendChild(e);}
if(e)e.value=v;
}
function bind(){
var p=gPl(sync()),mp=W.MRM_INSALES_FIELDS||null,i,el,h,fm,k,id;
if(D.querySelectorAll){
var els=D.querySelectorAll('input[name*="fields_values_attributes"],input[data-handle],input[data-field-handle]');
for(i=0;i<els.length;i++){
el=els[i];h=el.getAttribute('data-handle')||el.getAttribute('data-field-handle')||'';
if(h&&(p[h]||p['mrm_'+h]))el.value=p[h]||p['mrm_'+h];
}
var fms=D.querySelectorAll('form[action*="/orders"],form#checkout_form,.co-checkout-order_form,form[data-insales-checkout]');
for(i=0;i<fms.length;i++){
fm=fms[i];
for(k in p){
if(mp&&mp[k]){id=String(mp[k]).replace(/[^\w-]/g,'');sHd(fm,OF+id+'][field_id]',id);sHd(fm,OF+id+'][value]',p[k]);}
else{sHd(fm,OF+k+'][handle]',k);sHd(fm,OF+k+'][value]',p[k]);}
}
}
}
if(W.Cart){
if(W.Cart.setAttributes)W.Cart.setAttributes(p);
else W.Cart.mrmAttributes=asg({},W.Cart.mrmAttributes||{},p);
}
return p;
}
W.MRMInSales=W.MRMVitrina={sync:sync,getState:gSt,getPayload:gPl,bind:bind};
try{
bind();
if(D.addEventListener){D.addEventListener('DOMContentLoaded',bind);D.addEventListener('submit',bind,true);}
if(W.EventBus&&W.EventBus.subscribe){W.EventBus.subscribe('update_items:insales:cart',bind);W.EventBus.subscribe('checkout:loaded',bind);}
}catch(e){}
})(typeof window!=='undefined'?window:null,typeof document!=='undefined'?document:null);
