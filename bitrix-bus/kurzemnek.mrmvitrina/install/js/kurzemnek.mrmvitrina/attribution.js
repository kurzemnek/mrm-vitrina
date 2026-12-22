(function(){
"use strict";
if(typeof window==="undefined"||typeof document==="undefined")return;
var CK="b24_mrm_attr_v1",AGE=7776000;
var IDS=["yclid","ysclid","vkclid","gclid"];
var UTM=["utm_source","utm_medium","utm_campaign","utm_content","utm_term"];
var PII=/^(e?-?mail|phone|tel|mobile|name|fio|first_?name|last_?name|surname|pass(word)?|token|auth|sessid|login|user|address)$/i;
function gc(n){
  var p=n+"=",a=(document.cookie||"").split(";");
  for(var i=0;i<a.length;i++){var c=a[i].replace(/^\s+/,"");if(c.indexOf(p)===0)return c.slice(p.length);}
  return "";
}
function cid(v){return String(v||"").replace(/[^a-zA-Z0-9._-]/g,"").slice(0,128);}
function txt(v,m){return String(v||"").replace(/[\x00-\x1F\x7F<>'"]/g,"").replace(/\s+/g," ").trim().slice(0,m||128);}
function pq(s){
  var o={},p=(s||"").replace(/^\?/,"").split("&");
  for(var i=0;i<p.length;i++){
    if(!p[i])continue;
    var e=p[i].indexOf("="),rk=e>=0?p[i].slice(0,e):p[i],rv=e>=0?p[i].slice(e+1):"";
    try{var k=decodeURIComponent(rk.replace(/\+/g," ")).trim();if(k)o[k]=decodeURIComponent(rv.replace(/\+/g," ")).trim();}catch(x){}
  }
  return o;
}
function land(l){
  var pt=txt(l.pathname||"/",180)||"/",q=pq(l.search),out=[];
  for(var k in q){
    if(Object.prototype.hasOwnProperty.call(q,k)&&!PII.test(k)){
      var v=txt(q[k],64);
      if(v.indexOf("@")<0)out.push(encodeURIComponent(k)+"="+encodeURIComponent(v));
    }
  }
  return (out.length?pt+"?"+out.join("&"):pt).slice(0,220);
}
var q=pq(window.location.search),t={},hit=false,i,k,v;
for(i=0;i<IDS.length;i++){k=IDS[i];v=cid(q[k]);if(v){t[k]=v;hit=true;}}
for(i=0;i<UTM.length;i++){k=UTM[i];v=txt(q[k],96);if(v){t[k]=v;hit=true;}}
var ym=cid(gc("_ym_uid")||q._ym_uid),raw=gc(CK),st=null,ch=false;
if(raw){try{st=JSON.parse(decodeURIComponent(raw));}catch(x){}}
if(!st||typeof st!=="object")st={v:1,first:null,last:null,ym_uid:"",landing:""};
if(!st.landing){st.landing=land(window.location);ch=true;}
if(ym&&st.ym_uid!==ym){st.ym_uid=ym;ch=true;}
if(hit){
  t.ts=Math.floor(Date.now()/1000);
  if(!st.first)st.first=t;
  st.last=t;ch=true;
}else if(!st.first&&document.referrer){
  try{
    var h=new URL(document.referrer).hostname;
    if(h&&h!==window.location.hostname){st.first=st.last={utm_source:txt(h,64),utm_medium:"referral"};ch=true;}
  }catch(x){}
}
if(ch){
  var enc=encodeURIComponent(JSON.stringify(st));
  if(enc.length<=2800){
    document.cookie=CK+"="+enc+"; max-age="+AGE+"; path=/; SameSite=Lax"+(window.location.protocol==="https:"?"; Secure":"");
  }
}
})();
