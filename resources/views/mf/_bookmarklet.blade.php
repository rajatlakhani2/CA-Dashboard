@php
// Runs on the Prudent Partner Desk "Commission Deal Slip" page while you are logged in there:
// lists the bills, skips the ones already saved here and sends each new month's transaction-wise CSV.
$js = <<<'JS'
(async()=>{const T='__TOKEN__',B='__BASE__';
const say=m=>{let d=document.getElementById('cdsync');if(!d){d=document.createElement('div');d.id='cdsync';d.style.cssText='position:fixed;top:12px;right:12px;z-index:2147483647;background:#0f172a;color:#fff;padding:12px 16px;border-radius:12px;font:14px/1.4 sans-serif;max-width:380px;box-shadow:0 8px 24px rgba(0,0,0,.3)';document.body.appendChild(d);}d.textContent=m;};
if(!/Brokerage\/DealSlip/i.test(location.pathname)){if(/prudentcorporate\.com/.test(location.host)){location.href='/pbd/Brokerage/DealSlip';alert('Opening Commission Deal Slip – click the bookmark again when it has loaded.');}else{alert('Log in to the Prudent Partner Desk first, then click this bookmark.');}return;}
const post=async(p,o)=>{const b=new URLSearchParams(o);b.set('token',T);const r=await fetch(B+p,{method:'POST',body:b});return r.json();};
try{say('CA Dashboard: checking saved bills…');const k=await post('/integrations/prudent/known',{});if(!k.ok){say(k.error||'Not allowed');return;}const known=new Set((k.bills||[]).map(String));
let resp=null;const oS=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.send=function(b){this.addEventListener('load',()=>{if(String(this.responseURL).includes('GetUpfrontData'))resp=this.responseText;});return oS.apply(this,arguments);};
const set=(i,v)=>{const s=document.getElementById(i);s.value=v;s.dispatchEvent(new Event('change',{bubbles:true}));};const n=new Date();
set('ddlFromMonth','1');set('ddlFromYear',known.size?String(n.getFullYear()-1):'2015');set('ddlToMonth',String(n.getMonth()+1));set('ddlToYear',String(n.getFullYear()));set('ddlReportMode','TransactionWise');
document.getElementById('submit').click();let w=0;while(!resp&&w<80){await new Promise(r=>setTimeout(r,500));w++;}XMLHttpRequest.prototype.send=oS;
if(!resp){say('Could not read the bill list from Prudent.');return;}let j=JSON.parse(resp);if(typeof j==='string')j=JSON.parse(j);const all=Array.isArray(j)?j:Object.values(j).find(Array.isArray)||[];
const todo=all.filter(b=>!known.has(String(b.BillId)));if(!todo.length){say('CA Dashboard is up to date – no new Prudent bills.');return;}
const cap=[];const oC=HTMLAnchorElement.prototype.click;HTMLAnchorElement.prototype.click=function(){if(String(this.href).startsWith('blob:'))cap.push(this.href);else oC.call(this);};
let done=0,lines=0;for(const b of todo){say('Sending '+b.BMonth+' ('+(done+1)+' of '+todo.length+')…');const before=cap.length;DownloadDealSlipCSV(String(b.BillId),String(b.BrokerCId));let t=0;while(cap.length===before&&t<240){await new Promise(r=>setTimeout(r,500));t++;}
if(cap.length===before)continue;const csv=await (await fetch(cap[cap.length-1])).text();const r=await post('/integrations/prudent/push',{meta:JSON.stringify(b),csv});if(r.ok){done++;lines+=r.lines||0;}}
HTMLAnchorElement.prototype.click=oC;say('Done: '+done+' new bill(s), '+lines+' trail lines sent to CA Dashboard.');}catch(e){say('Sync stopped: '+e.message);}})();
JS;
$href = 'javascript:'.str_replace(["\n", '__TOKEN__', '__BASE__'], ['', $token, rtrim(config('app.url'), '/')], $js);
@endphp
<a href="{{ $href }}" draggable="true" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white shadow hover:bg-emerald-700" onclick="event.preventDefault(); alert('Drag this button to your bookmarks bar. Then click the bookmark while you are on the Prudent Partner Desk.');">⇪ Sync from Prudent</a>
