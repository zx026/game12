<?php
require __DIR__ . '/db.php'; settle_colour();
$u = me(); if (!$u) { header('Location: login.php'); exit; }
?><!DOCTYPE html>
<html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Udaan &amp; Rang Khel</title>
<style>
:root{--bg:#e8f1fb;--p:#fff;--ink:#14213d;--m:#5b6b86;--l:#c9d8ec;--a:#e8590c;--g:#1fa463;--r:#e03a3e;--v:#8450d6;color-scheme:light dark}
@media(prefers-color-scheme:dark){:root{--bg:#101a33;--p:#18264a;--ink:#eef3ff;--m:#9fb0d3;--l:#2c3d69;--a:#ffa94d;--g:#3ddc8e;--r:#ff7b7b;--v:#a47cf0}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:system-ui,sans-serif;display:flex;justify-content:center;padding:14px}
main{width:100%;max-width:540px}header{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap}
h1{font-size:1.3rem;margin:0}.u{font-size:.9rem;color:var(--m)}.u a{color:var(--a)}
.card{background:var(--p);border:1px solid var(--l);border-radius:14px;padding:14px;margin-bottom:12px}
.row{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:10px}
.q{font:inherit;font-size:.9rem;padding:6px 12px;border-radius:8px;border:1px solid var(--l);background:var(--bg);color:var(--ink);cursor:pointer}.q.on{background:var(--a);border-color:var(--a);color:#fff}
input{font:inherit;padding:7px 9px;border-radius:8px;border:1px solid var(--l);background:var(--bg);color:var(--ink);width:110px}
.go{width:100%;font:inherit;font-size:1.15rem;font-weight:800;padding:13px;border:0;border-radius:12px;background:var(--a);color:#fff;cursor:pointer}.go.cash{background:var(--g);color:#06210f}.go:disabled,.b:disabled{opacity:.45;cursor:not-allowed}
.stage{position:relative;border-radius:12px;overflow:hidden;border:1px solid var(--l)}canvas{display:block;width:100%;height:240px}
#cm{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none;font-size:3rem;font-weight:800;color:#14213d;text-shadow:0 1px 4px rgba(255,255,255,.6)}#cm small{font-size:.9rem;font-weight:500}
.chip{display:inline-block;padding:2px 9px;margin:0 4px 4px 0;border:1px solid var(--l);border-radius:99px;font-size:.82rem;font-weight:700}.hi{color:var(--g)}.lo{color:var(--r)}
.top{display:flex;justify-content:space-between;align-items:center;gap:10px}#rt{font-size:2.2rem;font-weight:800;line-height:1;font-variant-numeric:tabular-nums}#rt.lk{color:var(--r)}.s{font-size:.8rem;color:var(--m)}
#ball{width:72px;height:72px;border-radius:50%;display:grid;place-items:center;font-size:2rem;font-weight:800;color:#fff;background:var(--l);flex:none}
.tg{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:8px}.nums{display:grid;grid-template-columns:repeat(5,1fr);gap:8px}
.b{font:inherit;font-weight:700;border:0;border-radius:10px;padding:11px 2px;color:#fff;cursor:pointer}.b small{display:block;font-size:.7rem;font-weight:500}
table{width:100%;border-collapse:collapse;font-size:.88rem}th,td{text-align:left;padding:5px 3px;border-bottom:1px solid var(--l)}th{color:var(--m);font-weight:500}.dot{display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:3px}
.msg{min-height:1.3em;font-weight:600;margin:6px 0 0}.note{font-size:.78rem;color:var(--m);text-align:center}
button:focus-visible,input:focus-visible{outline:3px solid var(--a);outline-offset:2px}.hide{display:none}
</style></head><body><main>
<header><h1>Udaan &amp; Rang Khel</h1><div class="u"><?= h($u['username']) ?> &middot; <b id="pts"><?= h(round($u['points'], 2)) ?></b> points
<?php if ($u['is_admin']): ?> &middot; <a href="admin.php">Admin</a><?php endif; ?> &middot; <a href="deposit.php">Deposit</a> &middot; <a href="login.php?out=1">Logout</a></div></header>
<div class="row"><button class="q on" id="t1">Udaan (Crash)</button><button class="q" id="t2">Rang Khel</button></div>

<section id="p1" class="card">
<div class="stage"><canvas id="cv"></canvas><div id="cm">1.00x<small id="cs">Bet lagao aur udaan shuru karo</small></div></div>
<div style="margin:10px 0" id="ch"></div>
<div class="row"><label for="cb">Bet</label><input id="cb" type="number" min="1" value="50"><label for="ca">Auto cash-out</label><input id="ca" type="number" min="1.01" step="0.01" placeholder="2.00"></div>
<button class="go" id="cgo">Bet lagao</button><p class="msg" id="cmsg"></p>
</section>

<section id="p2" class="hide">
<div class="row" id="rmodes"></div>
<div class="card top"><div><div class="s" id="rper"></div><div id="rt">0:30</div><div class="s" id="rst"></div></div><div id="ball">?</div></div>
<div class="card"><div class="row" id="rchips"><span class="s">Bet:</span></div>
<div class="tg"><button class="b" style="background:var(--g)" data-t="c" data-v="green">Green<small>2x</small></button><button class="b" style="background:var(--v)" data-t="c" data-v="violet">Violet<small>4.5x</small></button><button class="b" style="background:var(--r)" data-t="c" data-v="red">Red<small>2x</small></button></div>
<div class="nums" id="rnums"></div><p class="s" id="rbets" style="margin-bottom:0"></p><p class="msg" id="rmsg"></p></div>
<div class="card"><table><thead><tr><th>Round</th><th>Number</th><th>Rang</th></tr></thead><tbody id="rhist"></tbody></table></div>
</section>
<p class="note">Practice game: fake points. Result aur crash point server par random banta hai.</p>
</main>
<script>
var CS=<?= json_encode(csrf()) ?>,$=function(i){return document.getElementById(i)};
function api(a,d){d=d||{};d.a=a;return fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':CS},body:JSON.stringify(d)}).then(function(r){if(r.status===401){location='login.php';throw 0}return r.json()})}
function setPts(p){$('pts').textContent=(+p).toFixed(2).replace(/\.?0+$/,'')}
function fmt(x){return x.toFixed(2)+'x'}
$('t1').onclick=function(){$('p1').classList.remove('hide');$('p2').classList.add('hide');$('t1').classList.add('on');$('t2').classList.remove('on')};
$('t2').onclick=function(){$('p2').classList.remove('hide');$('p1').classList.add('hide');$('t2').classList.add('on');$('t1').classList.remove('on');rload()};
var cv=$('cv'),cx=cv.getContext('2d'),coff=0,cid=0,cst=0,ca=null,cmul=null,cph='idle',cpoll=0,craf=0,bt=0,ct=0,cm=1;
function nowS(){return Date.now()/1000+coff}
function cui(){var g=$('cgo');if(cph==='idle'){g.textContent='Bet lagao';g.className='go';g.disabled=false}else if(cmul===null&&ca===null){g.textContent='Cash Out';g.className='go cash';g.disabled=false}else{g.textContent=cmul!==null?'Cash out ho gaya':'Round chal raha hai';g.className='go';g.disabled=true}}
function cmsg(t,c){var e=$('cmsg');e.textContent=t;e.style.color=c||''}
function chist(l){$('ch').innerHTML=l.map(function(v){return '<span class="chip '+(v>=2?'hi':'lo')+'">'+fmt(v)+'</span>'}).join('')}
function flight(id,st,amt){cid=id;cst=st;bt=amt;ca=null;cmul=null;cph='fly';cui();cancelAnimationFrame(craf);craf=requestAnimationFrame(cloop);clearInterval(cpoll);cpoll=setInterval(cpl,400)}
function cpl(){if(cph!=='fly'||ca!==null)return;api('crash_status',{id:cid}).then(function(r){if(r.error||cph!=='fly')return;setPts(r.points);if(r.done&&ca===null){ca=r.crash_at;if(r.cashed_m){cmul=r.cashed_m;cmsg('Jeet: +'+Math.floor(r.payout-bt)+' ('+fmt(cmul)+')','var(--g)')}cui()}})}
function cloop(){if(cph!=='fly')return;ct=nowS()-cst;cm=Math.exp(0.12*Math.max(0,ct));if(ca!==null&&cm>=ca){cm=ca;cend();return}$('cm').firstChild.nodeValue=fmt(cm);$('cs').textContent=cmul!==null?'Cash out ho gaya':'Cash Out dabao';cdraw();craf=requestAnimationFrame(cloop)}
function cend(){cph='idle';clearInterval(cpoll);$('cm').firstChild.nodeValue=fmt(ca);$('cs').textContent='Crash hua';cdraw(true);if(cmul===null)cmsg('Crash! '+bt+' points gaye.','var(--r)');cui();api('state',{mode:RM}).then(function(r){if(!r.error){setPts(r.points);chist(r.chist)}})}
$('cgo').onclick=function(){if(cph==='idle'){api('crash_start',{amt:+$('cb').value,auto:+$('ca').value||0}).then(function(r){if(r.error){cmsg(r.error,'var(--r)');return}coff=r.now-Date.now()/1000;setPts(r.points);cmsg('');flight(r.id,r.started,+$('cb').value)})}else if(cmul===null&&ca===null){api('crash_cash',{id:cid}).then(function(r){if(r.error){cmsg(r.error,'var(--r)');return}setPts(r.points);ca=r.crash_at;if(r.cashed_m){cmul=r.cashed_m;cmsg('Jeet: +'+Math.floor(r.payout-bt)+' ('+fmt(cmul)+')','var(--g)')}cui()})}};
function cdraw(boom){var w=cv.clientWidth,h=cv.clientHeight,d=window.devicePixelRatio||1;if(cv.width!==Math.round(w*d)){cv.width=w*d;cv.height=h*d}cx.setTransform(d,0,0,d,0,0);
var dk=matchMedia('(prefers-color-scheme: dark)').matches,g=cx.createLinearGradient(0,0,0,h);g.addColorStop(0,dk?'#0a1330':'#5aa9ee');g.addColorStop(1,dk?'#27407a':'#e4f2ff');cx.fillStyle=g;cx.fillRect(0,0,w,h);
if(cph==='idle'&&!ct){plane(60,h-34,0);return}
var pad=24,xm=Math.max(6,ct),ym=Math.max(2,cm*1.15),X=function(a){return pad+(w-2*pad-40)*a/xm},Y=function(v){return h-pad-(h-2*pad)*(v-1)/(ym-1)},px,py,i;
cx.beginPath();for(i=0;i<=60;i++){var tt=ct*i/60;px=X(tt);py=Y(Math.exp(0.12*tt));i?cx.lineTo(px,py):cx.moveTo(px,py)}
var col=boom?'#e03a3e':'#e8590c';cx.strokeStyle=col;cx.lineWidth=4;cx.stroke();cx.lineTo(px,h-pad);cx.lineTo(X(0),h-pad);cx.closePath();cx.globalAlpha=.18;cx.fillStyle=col;cx.fill();cx.globalAlpha=1;
if(boom){cx.fillStyle='#ff6b6b';cx.beginPath();cx.arc(px,py,22,0,7);cx.fill();cx.fillStyle='#ffa94d';cx.beginPath();cx.arc(px,py,13,0,7);cx.fill();return}
var t2=Math.max(0,ct-.2),a=Math.atan2(Y(Math.exp(0.12*ct))-Y(Math.exp(0.12*t2)),X(ct)-X(t2));plane(px,py,Math.max(-.8,Math.min(0,a)))}
function plane(x,y,a){cx.save();cx.translate(x,y);cx.rotate(a);cx.scale(1.1,1.1);cx.lineWidth=1;cx.strokeStyle='#5b6b86';
cx.fillStyle='#c92a2a';cx.beginPath();cx.moveTo(-26,-3);cx.lineTo(-35,-18);cx.lineTo(-26,-18);cx.lineTo(-13,-4);cx.closePath();cx.fill();
cx.fillStyle='#9aa7bd';cx.beginPath();cx.moveTo(0,-3);cx.lineTo(-14,-15);cx.lineTo(-7,-15);cx.lineTo(12,-3);cx.closePath();cx.fill();
cx.fillStyle='#f4f6fa';cx.beginPath();cx.moveTo(33,1);cx.bezierCurveTo(31,-8,19,-8,6,-8);cx.lineTo(-26,-5);cx.lineTo(-33,-1);cx.lineTo(-26,4);cx.lineTo(6,7);cx.bezierCurveTo(21,8,31,7,33,1);cx.closePath();cx.fill();cx.stroke();
cx.fillStyle='#c92a2a';cx.fillRect(-24,0,50,2);cx.fillStyle='#339af0';for(var i=0;i<6;i++)cx.fillRect(-15+i*5.5,-4.5,3,3);
cx.fillStyle='#dfe5ef';cx.beginPath();cx.moveTo(-3,3);cx.lineTo(-19,17);cx.lineTo(-10,17);cx.lineTo(13,3);cx.closePath();cx.fill();cx.stroke();cx.restore()}
var RM=30,RS=null,roff=0,ramt=10,lastPrev=null,loading=false;
function cols(n){return n===0?['r','v']:n===5?['g','v']:n%2?['g']:['r']}
function bgc(n){var c=cols(n),V={g:'var(--g)',r:'var(--r)',v:'var(--v)'};return c.length===1?V[c[0]]:'linear-gradient(135deg,'+V[c[0]]+' 50%,var(--v) 50%)'}
for(var i=0;i<10;i++){var nb=document.createElement('button');nb.className='b';nb.style.background=bgc(i);nb.dataset.t='n';nb.dataset.v=i;nb.innerHTML=i+'<small>9x</small>';$('rnums').appendChild(nb)}
[10,50,100,500].forEach(function(v){var c=document.createElement('button');c.className='q'+(v===ramt?' on':'');c.textContent=v;c.onclick=function(){ramt=v;$('ra').value=v;mk()};$('rchips').appendChild(c)});
var ri=document.createElement('input');ri.id='ra';ri.type='number';ri.min='1';ri.value=ramt;ri.oninput=function(){ramt=Math.floor(+ri.value)||0;mk()};$('rchips').appendChild(ri);
function mk(){[].forEach.call($('rchips').querySelectorAll('button'),function(c){c.classList.toggle('on',+c.textContent===ramt)})}
[['30 sec',30],['1 min',60],['3 min',180]].forEach(function(m){var c=document.createElement('button');c.className='q'+(m[1]===RM?' on':'');c.textContent=m[0];c.onclick=function(){
if(RS&&RS.mine.length){$('rmsg').style.color='';$('rmsg').textContent='Pehle is round ka result aane do.';return}
RM=m[1];RS=null;lastPrev=null;$('ball').textContent='?';$('ball').style.background='';$('rmsg').textContent='';[].forEach.call($('rmodes').children,function(x){x.classList.toggle('on',x===c)});rload()};$('rmodes').appendChild(c)});
function rload(){if(loading)return;loading=true;api('state',{mode:RM}).then(function(r){loading=false;if(r.error)return;roff=r.now-Date.now()/1000;coff=roff;RS=r;setPts(r.points);
var pv=r.idx-1;if(lastPrev!==null&&pv!==lastPrev&&r.prev.n>0){var n=r.prev.p-r.prev.s,m=$('rmsg');
if(n>0){m.style.color='var(--g)';m.textContent='Jeet +'+Math.floor(n)}else if(r.prev.p>0){m.style.color='';m.textContent='Kuch wapas, net '+Math.floor(n)}else{m.style.color='var(--r)';m.textContent='Haar -'+Math.floor(r.prev.s)}}
lastPrev=pv;chist(r.chist);if(r.open&&cph==='idle'){coff=roff;flight(r.open.id,r.open.started,r.open.amt)}
$('rhist').innerHTML=r.hist.map(function(h){return '<tr><td>'+RM+'s #'+h.idx+'</td><td>'+h.result+'</td><td>'+cols(h.result).map(function(c){return '<span class="dot" style="background:var(--'+c+')"></span>'}).join('')+'</td></tr>'}).join('');
$('rbets').textContent=r.mine.length?'Is round: '+r.mine.map(function(x){return(x.type==='n'?'Number '+x.val:x.val)+' ('+x.amt+')'}).join(', '):'Is round mein abhi koi bet nahi.'}).catch(function(){loading=false})}
function rtick(){if(!RS)return;var now=Date.now()/1000+roff,idx=Math.floor(now/RM),rem=(idx+1)*RM-now;if(idx!==RS.idx){rload()}
var lk=rem<=20||idx!==RS.idx,sc=Math.ceil(rem);$('rt').textContent=Math.floor(sc/60)+':'+String(sc%60).padStart(2,'0');$('rt').classList.toggle('lk',lk);
$('rper').textContent='Round '+RM+'s #'+idx;$('rst').textContent=lk?(rem<=3?'Result aa raha':'Bet band'):'Bet lagao: '+Math.ceil(rem-20)+'s';
[].forEach.call(document.querySelectorAll('#p2 .b'),function(b){b.disabled=lk});
if(rem<=3){var f=Math.floor(Math.random()*10);$('ball').textContent=f;$('ball').style.background=bgc(f)}else if(RS.hist.length){var l=RS.hist[0].result;$('ball').textContent=l;$('ball').style.background=bgc(l)}}
$('p2').addEventListener('click',function(e){var b=e.target.closest('.b');if(!b)return;api('bet',{mode:RM,type:b.dataset.t,val:b.dataset.v,amt:ramt}).then(function(r){var m=$('rmsg');if(r.error){m.style.color='var(--r)';m.textContent=r.error}else{m.textContent='';setPts(r.points);rload()}})});
setInterval(rtick,250);setInterval(function(){if(document.visibilityState==='visible')rload()},3000);
api('state',{mode:RM}).then(function(r){if(r.error)return;coff=r.now-Date.now()/1000;setPts(r.points);chist(r.chist);if(r.open)flight(r.open.id,r.open.started,r.open.amt);else cdraw()});
rload();cui();
</script></body></html>
