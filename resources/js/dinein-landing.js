// Dine In marketing landing page. Behaviour ported verbatim from the design reference
// (resources/_reference/dinein-landing.html). The hard-coded content arrays now read from
// window.LANDING (built by LandingController@index); everything else is unchanged.
//
// The project uses three ^0.169.0 (tenant themes depend on it); this page's lighting is tuned for
// r128, so it imports the pinned alias installed as three-r128 (npm i three-r128@npm:three@0.128.0).
import * as THREE from 'three-r128';

{
const $=id=>document.getElementById(id);
const RM=matchMedia('(prefers-reduced-motion: reduce)').matches;
const L=window.LANDING||{};
// Escape DB-provided text before it goes into innerHTML.
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

/* ---------- content ---------- */
const logos=(L.logos&&L.logos.length?L.logos:['Stripe','PayPal','Uber Eats','DoorDash','Google Maps','WhatsApp']);
$('track').innerHTML=[...logos,...logos,...logos,...logos].map(l=>`<span>${esc(l)}</span>`).join('');



const ico={
 cart:'<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2l2.5 11h11L21 7H6.2"/>',
 globe:'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
 screen:'<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
 qr:'<rect x="4" y="4" width="6" height="6"/><rect x="14" y="4" width="6" height="6"/><rect x="4" y="14" width="6" height="6"/><path d="M14 14h2v2M18 14h2M14 18h2v2h4v-4"/>',
 cal:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
 gift:'<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M12 9v12M3 13h18M12 9c-2-4-6-4-6-1.5S10 9 12 9c2 0 6 0 6-1.5S14 5 12 9"/>',
 box:'<path d="M3 7l9-4 9 4-9 4-9-4zM3 7v10l9 4 9-4V7M12 11v10"/>',
 chart:'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
 branch:'<path d="M3 21h18M5 21V8l7-5 7 5v13M10 21v-6h4v6"/>'};

/* Templates: real themes from the registry; colours mapped by slug (unknown slugs use the Spice & Heritage palette). */
const pal={
 heritage:['#fff4ea','#3a1608','#e8542b','radial-gradient(circle at 40% 40%,#e8a33a,#9c3a12 60%,#3a1608)','Slow-cooked recipes'],
 dessert:['#ffe4ef','#4a1d3a','#ff5c9a','radial-gradient(circle at 40% 40%,#fff,#ffb3cf 40%,#b85a8a)','Scoops & sweet moments'],
 fastfood:['#1a1a1a','#ffd23f','#e8202a','radial-gradient(circle at 40% 40%,#ffd23f,#c2410c 50%,#3b1d0b)','Smashed. Stacked. Fast.'],
 avenue:['#f4f1ea','#111','#111','radial-gradient(circle at 40% 40%,#3fa877,#0f3d2a 60%,#000)','Seasonal tasting menu'],
 'bistro-classic':['#3a2d22','#f3e3c3','#c9a24c','radial-gradient(circle at 40% 40%,#e9cf8f,#a07a3a 60%,#3a2d22)','Bistro Classic'],
 ember:['#1a0f0c','#fff','#c0362c','radial-gradient(circle at 40% 40%,#ff8a63,#7a1d12 55%,#1a0f0c)','Taste the fire'],
 sportsbar:['#0d1530','#fff','#3b82f6','radial-gradient(circle at 40% 40%,#f59e0b,#7c2d12 60%,#0d1530)','Game day. Every day.']};
const tpls=(L.templates&&L.templates.length?L.templates:[]);
$('car').innerHTML=tpls.map(t=>{const[bg,fg,ac,pl,tt]=pal[t.slug]||pal.heritage;
 const mini=t.preview?`<div class="mini" style="padding:0"><img src="${esc(t.preview)}" alt="${esc(t.name)} template preview" loading="lazy"></div>`
  :`<div class="mini" style="background:${bg};color:${fg}"><div class="mn"><i></i><i></i><i></i><i></i></div><div class="tt">${tt}</div><div class="bt" style="background:${ac}"></div><div class="pl" style="background:${pl}"></div></div>`;
 const link=t.url?`<a href="${esc(t.url)}" target="_blank" rel="noopener">View live demo ↗</a>`:'';
 return `<div class="tp"><div class="tpi tilt">${mini}<div class="in"><h3>${esc(t.name)}</h3><p>${esc(t.description)}</p>${link}</div></div></div>`}).join('');
const car=$('car'),step=()=>car.querySelector('.tp')?car.querySelector('.tp').offsetWidth+22:380;
$('prev').onclick=()=>car.scrollBy({left:-step(),behavior:'smooth'});
$('next').onclick=()=>car.scrollBy({left:step(),behavior:'smooth'});
car.addEventListener('keydown',e=>{if(e.key==='ArrowRight'){e.preventDefault();$('next').click()}if(e.key==='ArrowLeft'){e.preventDefault();$('prev').click()}});

/* Pricing: monthly USD + AUD prices come straight from the plan model. Yearly = monthly × 10, shown per month. */
const plans=(L.plans&&L.plans.length?L.plans:[]);
const signup=L.signupUrl||'#cta';
let per='m',cur='USD';
const fmt=(v,c)=>(c==='AUD'?'A$':'$')+Math.round(v).toLocaleString('en-US');
function drawPlans(){
 $('plans').innerHTML=plans.map(p=>{const m=cur==='AUD'?(p.aud||p.usd):p.usd,v=per==='y'?m*10/12:m;
 return `<div class="plan${p.popular?' pop':''}"><h3>${esc(p.name)}</h3><p class="ds">${esc(p.description)}</p><div class="price">${fmt(v,cur)} <small>/ month</small></div><p class="bl">${per==='y'?`Billed ${fmt(m*10,cur)} yearly`:'Billed monthly'}</p><ul>${(p.features||[]).map(f=>`<li>${esc(f)}</li>`).join('')}${(p.excluded||[]).map(f=>`<li class="x">${esc(f)}</li>`).join('')}</ul><a class="btn${p.popular?' pri':''}" href="${esc(signup)}">Start 14-day free trial</a></div>`}).join('');
}
function seg(id,fn){$(id).addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;$(id).querySelectorAll('button').forEach(x=>x.classList.toggle('on',x===b));fn(b.dataset.v);drawPlans()})}
seg('per',v=>per=v);seg('cur',v=>cur=v);drawPlans();

/* Calculator */
function calc(){const o=+$('o').value||0,a=+$('a').value||0,c=Math.min(100,+$('c').value||0),com=o*a*c/100,keep=com-200;
 $('r1').textContent=fmt(com,'USD');$('r2').textContent=(keep<0?'−':'')+fmt(Math.abs(keep),'USD');
 const t=Math.max(com,200);$('b1').style.width=(com/t*100)+'%';$('b2').style.width=(200/t*100)+'%';}
['o','a','c'].forEach(i=>$(i).addEventListener('input',calc));calc();

/* Restaurants on the platform: hidden unless the controller supplies showcase tenants. */
const rest=(L.restaurants&&L.restaurants.length?L.restaurants:[]);
if(rest.length){
 const sec=$('restaurants');if(sec)sec.style.display='';
 $('rs').innerHTML=rest.map((r,k)=>{const c=r.color||'#0f8a52';
  const cover=r.logo?`<img src="${esc(r.logo)}" alt="${esc(r.name)} logo">`:esc((r.name||'·')[0]);
  const link=r.url?`<a href="${esc(r.url)}" target="_blank" rel="noopener">Visit website ↗</a>`:'';
  return `<div class="rc rv tilt" style="transition-delay:${(k%3)*.08}s">${r.demo?'<span class="dm">Demo</span>':''}<div class="cv" style="background:radial-gradient(circle at 30% 20%,${c}cc,${c} 80%)">${cover}</div><div class="in"><h3>${esc(r.name)}</h3><p>${esc(r.theme||'')}</p>${link}</div></div>`}).join('');
}

const faqs=(L.faqs&&L.faqs.length?L.faqs:[]);
$('faqs').innerHTML=faqs.map((f,i)=>`<details${i?'':' open'}><summary>${esc(f.q)}</summary><p>${esc(f.a)}</p></details>`).join('');



/* ---------- reveal ---------- */
const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.15});
document.querySelectorAll('.rv').forEach(el=>io.observe(el));

/* ---------- 3D tilt + spotlight ---------- */
if(matchMedia('(pointer:fine)').matches&&!RM){
 document.querySelectorAll('.tilt').forEach(el=>{
  el.addEventListener('pointermove',e=>{const r=el.getBoundingClientRect(),x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;
   el.style.transition='transform .1s';el.style.transform=`perspective(1000px) rotateY(${x*14}deg) rotateX(${-y*12}deg) translateZ(10px)`});
  el.addEventListener('pointerleave',()=>{el.style.transition='transform .6s cubic-bezier(.2,.7,.2,1)';el.style.transform=''});
 });
 document.addEventListener('pointermove',e=>{const f=e.target.closest&&e.target.closest('.fc');if(!f)return;const r=f.getBoundingClientRect();f.style.setProperty('--x',(e.clientX-r.left)+'px');f.style.setProperty('--y',(e.clientY-r.top)+'px')});
}

/* ---------- live dashboard ---------- */
{
 const dishes=[['Jollof rice',15.5],['Suya skewers',18],['Egusi soup',21],['Puff puff',7.5],['Pepper soup',16],['Chapman',6.5],['Fufu & okra',19]];
 const chans=[['qr','QR · T'],['web','Online'],['pos','POS']];
 const money=v=>'$'+v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
 const bars=$('bars');bars.innerHTML='<i></i>'.repeat(12);const bi=[...bars.children];
 let base=[28,40,34,55,48,66,44,62,54,70,78],rev=0,ord=0,act=0,id=1041,now=8;
 function tw(el,a,b,f){const t0=performance.now();const st=n=>{const k=Math.min(1,(n-t0)/800),e=1-(1-k)**3;el.textContent=f(a+(b-a)*e);if(k<1)requestAnimationFrame(st)};requestAnimationFrame(st)}
 function bump(i){const k=$(i);k.classList.remove('bump');void k.offsetWidth;k.classList.add('bump')}
 function drawBars(){bi.forEach((b,i)=>b.style.height=(i<11?base[i]:Math.min(96,now))+'%')}
 function add(anim){
  const [n,p]=dishes[Math.floor(Math.random()*dishes.length)],q=1+Math.floor(Math.random()*3),c=chans[Math.floor(Math.random()*3)],amt=q*p;
  const lbl=c[0]==='qr'?c[1]+(2+Math.floor(Math.random()*12)):c[1];
  const r0=rev,o0=ord,a0=act;rev+=amt;ord++;id++;act=Math.max(1,Math.min(6,act+(Math.random()<.6?1:-1)));now+=amt/3;
  const row=document.createElement('div');row.className='orw'+(anim?' new':'');
  row.innerHTML=`<span>#${id}</span><span>${q}× ${n}</span><span class="chip ${c[0]}">${lbl}</span><b>${money(amt)}</b>`;
  const Ln=$('ordList');Ln.prepend(row);while(Ln.children.length>4)Ln.lastChild.remove();
  if(anim){tw($('kRev'),r0,rev,money);tw($('kOrd'),o0,ord,v=>Math.round(v));tw($('kAct'),a0,act,v=>Math.round(v));bump('kp1');bump('kp2');
   $('tT').textContent='New order · #'+id;$('tB').textContent=`${q}× ${n} · ${money(amt)}`;const t=$('toast');t.classList.remove('pop');void t.offsetWidth;t.classList.add('pop')}
  else{$('kRev').textContent=money(rev);$('kOrd').textContent=ord;$('kAct').textContent=act}
  $('kGoal').textContent=ord;$('dnut').style.setProperty('--p',Math.min(100,ord/40*100));drawBars();
  if(ord>=40){rev=0;ord=0;act=0;now=8;base=base.slice(1).concat(Math.round(40+Math.random()*40))}
 }
 for(let i=0;i<4;i++)add(false);
 if(!RM)setTimeout(function loop(){if(!document.hidden)add(true);setTimeout(loop,2400+Math.random()*1400)},1600);
}

/* ---------- Three.js hero ---------- */
{
 const cv=$('scene'),stage=$('stage');
 const R=new THREE.WebGLRenderer({canvas:cv,antialias:true,alpha:true});
 R.setPixelRatio(Math.min(devicePixelRatio,2));R.toneMapping=THREE.NoToneMapping;
 const S=new THREE.Scene(),C=new THREE.PerspectiveCamera(34,1,.1,100);C.position.set(0,3.4,8.2);C.lookAt(0,.5,0);
 S.add(new THREE.HemisphereLight(0xffffff,0xd6eadf,.75));
 const key=new THREE.DirectionalLight(0xfff6ea,1.25);key.position.set(4,7,4);S.add(key);
 const rim=new THREE.PointLight(0x7ee2a8,1.6,14);rim.position.set(-3.5,2,-2.5);S.add(rim);
 const fill=new THREE.PointLight(0xffd9a0,.8,12);fill.position.set(3,-.5,3.5);S.add(fill);

 const G=new THREE.Group();S.add(G);
 const V=(a)=>a.map(([x,y])=>new THREE.Vector2(x,y));
 const std=(c,o={})=>new THREE.MeshPhysicalMaterial(Object.assign({color:c,roughness:.45,metalness:0,clearcoat:.6,clearcoatRoughness:.3},o));

 // plate + gold rim
 const plate=new THREE.Mesh(new THREE.LatheGeometry(V([[0,0],[1.9,0],[2.15,.08],[2.35,.24],[2.3,.28],[2.05,.16],[0,.13]]),96),std(0xe9efeb,{roughness:.25,clearcoat:1}));G.add(plate);
 const ring=new THREE.Mesh(new THREE.TorusGeometry(2.33,.03,16,160),new THREE.MeshStandardMaterial({color:0xd8a650,metalness:1,roughness:.22}));ring.rotation.x=Math.PI/2;ring.position.y=.26;G.add(ring);
 // bowl
 const bowl=new THREE.Mesh(new THREE.LatheGeometry(V([[0,.13],[.55,.13],[1.15,.45],[1.42,.98],[1.36,1.02],[1.1,.52],[.5,.22],[0,.22]]),96),std(0x0b6e43,{roughness:.28,clearcoat:1,side:THREE.DoubleSide}));G.add(bowl);
 const bring=new THREE.Mesh(new THREE.TorusGeometry(1.39,.025,12,120),new THREE.MeshStandardMaterial({color:0xd8a650,metalness:1,roughness:.22}));bring.rotation.x=Math.PI/2;bring.position.y=1.0;G.add(bring);
 // jollof mound with grains
 const mound=new THREE.Mesh(new THREE.SphereGeometry(1.22,64,32,0,Math.PI*2,0,Math.PI/2),std(0xb8481a,{roughness:.85,clearcoat:0}));mound.scale.y=.42;mound.position.y=.78;G.add(mound);
 const grainG=THREE.CapsuleGeometry?new THREE.CapsuleGeometry(.025,.07,3,6):new THREE.SphereGeometry(.04,6,4);
 const grains=new THREE.InstancedMesh(grainG,std(0xc9662a,{roughness:.6}),420),d=new THREE.Object3D();
 for(let i=0;i<420;i++){const t=Math.random()*Math.PI*2,u=Math.random()*.95,rr=1.2*Math.sqrt(u);const h=Math.sqrt(Math.max(0,1-(rr/1.22)**2))*1.22*.42;
  d.position.set(Math.cos(t)*rr,.78+h,Math.sin(t)*rr);d.rotation.set(Math.random()*3,Math.random()*3,Math.random()*3);d.scale.setScalar(.8+Math.random()*.5);d.updateMatrix();grains.setMatrixAt(i,d.matrix)}
 G.add(grains);
 // garnish on top
 const leafG=new THREE.SphereGeometry(1,16,8),leafM=std(0x3f8f3a,{roughness:.5});
 for(let i=0;i<5;i++){const l=new THREE.Mesh(leafG,leafM);l.scale.set(.22,.025,.1);const t=i*1.25;l.position.set(Math.cos(t)*.35,1.32,Math.sin(t)*.35);l.rotation.set(.3,t,.2);G.add(l)}
 const chiliCurve=new THREE.CatmullRomCurve3([new THREE.Vector3(-.5,1.2,.2),new THREE.Vector3(-.1,1.33,.05),new THREE.Vector3(.35,1.28,-.2),new THREE.Vector3(.6,1.15,-.3)]);
 const chili=new THREE.Mesh(new THREE.TubeGeometry(chiliCurve,40,.07,12),std(0xc4161c,{roughness:.2,clearcoat:1}));G.add(chili);

 // orbiting ingredients
 const kinds=[
  ()=>new THREE.Mesh(new THREE.SphereGeometry(.2,32,16),std(0xd62828,{roughness:.2,clearcoat:1})), // tomato
  ()=>{const m=new THREE.Mesh(leafG,leafM);m.scale.set(.28,.03,.13);return m}, // leaf
  ()=>new THREE.Mesh(new THREE.TorusGeometry(.17,.055,12,32),std(0xf3e3c3,{roughness:.5})), // onion ring
  ()=>new THREE.Mesh(new THREE.CylinderGeometry(.22,.22,.05,32),std(0xa8d34a,{roughness:.35,clearcoat:1})), // lime
  ()=>new THREE.Mesh(new THREE.SphereGeometry(.07,12,8),std(0x2a1a12,{roughness:.6})), // pepper corn
  ()=>new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3([new THREE.Vector3(-.25,0,0),new THREE.Vector3(0,.08,0),new THREE.Vector3(.25,-.05,0)]),16,.05,8),std(0xe8202a,{roughness:.2,clearcoat:1}))]; // chili
 const orb=[];
 for(let i=0;i<16;i++){const m=kinds[i%kinds.length]();const o={m,r:2.6+Math.random()*1.3,a:i/16*Math.PI*2,y:.6+Math.random()*2.2,s:.12+Math.random()*.18,sp:(Math.random()-.5)*.02,ph:Math.random()*6};
  m.rotation.set(Math.random()*3,Math.random()*3,0);G.add(m);orb.push(o)}

 // warm dust
 const N=160,pos=new Float32Array(N*3);for(let i=0;i<N;i++){pos[i*3]=(Math.random()-.5)*9;pos[i*3+1]=Math.random()*5-.5;pos[i*3+2]=(Math.random()-.5)*6}
 const pg=new THREE.BufferGeometry();pg.setAttribute('position',new THREE.BufferAttribute(pos,3));
 const dust=new THREE.Points(pg,new THREE.PointsMaterial({color:0x12a35d,size:.04,transparent:true,opacity:.45,depthWrite:false}));S.add(dust);

 // shadow disc
 const sh=document.createElement('canvas');sh.width=sh.height=128;const sx=sh.getContext('2d'),gr=sx.createRadialGradient(64,64,0,64,64,64);gr.addColorStop(0,'rgba(11,59,39,.35)');gr.addColorStop(1,'rgba(0,0,0,0)');sx.fillStyle=gr;sx.fillRect(0,0,128,128);
 const shadow=new THREE.Mesh(new THREE.PlaneGeometry(5.6,5.6),new THREE.MeshBasicMaterial({map:new THREE.CanvasTexture(sh),transparent:true,depthWrite:false,premultipliedAlpha:true}));shadow.rotation.x=-Math.PI/2;shadow.position.y=-.02;G.add(shadow);

 G.rotation.x=.08;
 let bx=0,by=-.2;
 let mx=0,my=0,tx=0,ty=0,sc=0,vis=true;
 addEventListener('pointermove',e=>{tx=e.clientX/innerWidth-.5;ty=e.clientY/innerHeight-.5},{passive:true});
 addEventListener('scroll',()=>{sc=Math.min(1,scrollY/innerHeight)},{passive:true});
 const ro=new ResizeObserver(()=>{const w=cv.clientWidth,h=cv.clientHeight;R.setSize(w,h,false);C.aspect=w/h;C.position.z=w<520?10.5:8.2;const mob=innerWidth<=900;bx=mob?-.6:-1.05;by=mob?-2.1:-1.55;G.position.x=bx;G.scale.setScalar(mob?.6:.6);C.updateProjectionMatrix();if(RM)frame(0)});ro.observe(stage);
 const vo=new IntersectionObserver(([e])=>{vis=e.isIntersecting});vo.observe(stage);
 const clock=new THREE.Clock();
 function frame(t){
  mx+=(tx-mx)*.05;my+=(ty-my)*.05;
  G.rotation.y=t*.18+mx*.6+sc*1.4;G.rotation.x=.08+my*.25+sc*.25;G.position.y=by-sc*.6+Math.sin(t*.8)*.06;
  orb.forEach(o=>{o.a+=RM?0:.0025+o.sp*.1;o.m.position.set(Math.cos(o.a)*o.r,o.y+Math.sin(t*1.2+o.ph)*.18,Math.sin(o.a)*o.r);o.m.rotation.x+=o.s*.05;o.m.rotation.y+=o.s*.04});
  dust.rotation.y=t*.03;const p=pg.attributes.position.array;for(let i=1;i<p.length;i+=3){p[i]+=.004;if(p[i]>4.5)p[i]=-.5}pg.attributes.position.needsUpdate=true;
  rim.intensity=1.6+Math.sin(t*1.5)*.4;
  R.render(S,C);
 }
 if(RM)frame(0);else R.setAnimationLoop(()=>{if(vis)frame(clock.getElapsedTime())});
}

/* ---------- explore every part (tabbed; no autoplay; content from window.LANDING.explore else defaults) ---------- */
{
 const host=$('ex-tabs');
 if(host){
  const L=window.LANDING||{};
  const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const IC={
   globe:'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
   qr:'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v3M14 21h3M21 21v-3"/>',
   monitor:'<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
   bag:'<path d="M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0"/>',
   users:'<circle cx="9" cy="8" r="3"/><path d="M3.5 20a5.5 5.5 0 0 1 11 0"/><path d="M16 5.5a3 3 0 0 1 0 5.4"/><path d="M16.5 14A5.5 5.5 0 0 1 21 20"/>',
   chart:'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
   check:'<path d="m5 12 5 5L20 7"/>',down:'<path d="M12 5v14M6 13l6 6 6-6"/>',arrow:'<path d="M5 12h14M13 6l6 6-6 6"/>',
   checkc:'<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 5-5"/>',
   burger:'<path d="M4 10a8 8 0 0 1 16 0zM3 14h18M5 18h14"/>',
   flame:'<path d="M12 3c3 4 5 6 5 9a5 5 0 0 1-10 0c0-1 .5-2 1.5-3C10 11 11 8 12 3z"/>',
   cup:'<path d="M6 8h12l-1 11H7zM9 8V5h6v3"/>',
   drumstick:'<path d="M14 4a5 5 0 0 0-6.5 6.9l-2 2a2.5 2.5 0 1 0 1.6 1.6l2-2A5 5 0 0 0 14 4z"/>',
   salad:'<path d="M4 11h16a8 8 0 0 1-16 0zM8 11c0-2 1-4 4-4M14 11c1-2 3-3 4-2"/>',
   clock:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
   scooter:'<circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/><path d="M8 18h8M18 18l-3-9h-3M5 7h3l2 7"/>',
   star:'<path d="M12 4l2.4 4.9 5.4.8-3.9 3.8.9 5.4L12 16.9 7.2 19l.9-5.4L4.2 9.7l5.4-.8z"/>',
   gift:'<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M12 9v12M3 13h18M12 9c-2-4-6-4-6-1.5S10 9 12 9c2 0 6 0 6-1.5S14 5 12 9"/>',
   dollar:'<path d="M12 3v18M16 7a4 3 0 0 0-4-2c-2 0-4 1-4 3s2 2.5 4 3 4 1 4 3-2 3-4 3a4 3 0 0 1-4-2"/>',
   receipt:'<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM8 7h8M8 11h8M8 15h5"/>',
   piggy:'<path d="M4 12a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v3h-2l-1 2h-3v-2H9l-1 2a6 6 0 0 1-4-5zM16 11h.5M3 11v3"/>'};
  const DEF=[
   {ic:'globe',name:'Ordering website',h:'Your menu,<br>your website',p:'A branded ordering site on your own domain, with pickup, delivery and table orders, and no marketplace in between.',c:['Templates that match your brand','Your own domain','Pickup, delivery & dine-in'],card:{title:"Dudley's Grill",rows:[['burger','Classic burger','$12.50'],['flame','Loaded fries','$6.00'],['cup','Lemonade','$3.50']]},pill:{t:'Order #1046 placed',s:'Paid online · 0% commission'}},
   {ic:'qr',name:'QR, tables & reservations',h:'Scan, order,<br>done',p:'Each table gets a QR code that opens your live menu, and orders go straight to the kitchen with the table number.',c:['Per-table QR codes','Live menu & sold-out items','Orders tagged by table','Table reservations'],card:{title:'Table 07 · QR menu',rows:[['drumstick','Wings (6 pc)','×1'],['salad','Caesar salad','×2'],['cup','Iced tea','×2']]},pill:{t:'Sent to kitchen',s:'Table 07 · 3 items'}},
   {ic:'monitor',name:'POS & kitchen',h:'Counter and kitchen,<br>in sync',p:'Online and walk-in orders share one POS, and tickets reach the kitchen screen or printer instantly.',c:['One POS for every channel','Kitchen screen or printer','Prep timers & status','Stock & recipe tracking'],card:{title:'Kitchen ticket #1046',rows:[['clock','Classic burger','4 min'],['clock','Loaded fries','2 min'],['check','Lemonade','ready']]},pill:{t:'Order ready',s:'Customer notified'}},
   {ic:'bag',name:'Pickup & delivery',h:'Every order, tracked<br>to the door',p:'Set pickup times, delivery zones and fees. Customers can follow their order from accepted to ready or on the way.',c:['Delivery zones & fees','Scheduled pickup','Live order status'],card:{title:'Order #1046',rows:[['check','Accepted','6:02 PM'],['flame','Preparing','6:04 PM'],['scooter','Out for delivery','6:21 PM']]},pill:{t:'Delivered',s:'6:34 PM · Zone 2'}},
   {ic:'users',name:'Customers & loyalty',h:'Turn first orders<br>into regulars',p:'Every customer gets a profile and order history, and earns points on every order automatically.',c:['Customer profiles','Automatic points','Rewards at checkout','Gift cards & promotions'],card:{title:'Sarah M.',rows:[['bag','Orders','14'],['star','Points','420'],['gift','Next reward','80 pts']]},pill:{t:'Reward unlocked',s:'Free dessert on the next order'}},
   {ic:'chart',name:'Reports',h:'Know your numbers<br>every night',p:"Sales, best-selling items and the commission you didn't pay, all ready at the end of the shift.",c:['Daily & weekly sales','Best-selling items','Commission saved','Multiple branches & staff roles'],card:{title:'Today',rows:[['dollar','Revenue','$1,284'],['receipt','Orders','63'],['piggy','Commission saved','$321']]},pill:{t:'Day closed',s:'Report ready to download'}}];
  const src=(L.explore&&L.explore.length)?L.explore:null;
  const TABS=src?src.map((t,i)=>{const d=DEF[i]||DEF[0];return {ic:t.ic||d.ic,name:t.name||d.name,h:t.h||d.h,p:t.p||d.p,c:(t.c&&t.c.length?t.c:d.c),card:t.card||d.card,pill:t.pill||d.pill};}):DEF;
  const ri=ic=>IC[ic]||IC.check;
  const panel=$('ex-panel'),h3=$('ex-h3'),pEl=$('ex-p'),checks=$('ex-checks'),link=$('ex-link'),stage=$('ex-stage'),left=panel.querySelector('.ex-left');
  const tabs=TABS.map((t,i)=>{const b=document.createElement('button');
   b.className='ex-tab';b.type='button';b.setAttribute('role','tab');b.id='ex-tab-'+i;
   b.setAttribute('aria-controls','ex-panel');b.setAttribute('aria-selected','false');b.tabIndex=-1;
   b.innerHTML=`<span class="ex-top"><span class="ex-n">${String(i+1).padStart(2,'0')}</span><svg class="ex-ti" viewBox="0 0 24 24" aria-hidden="true">${ri(t.ic)}</svg></span><span class="ex-lbl">${esc(t.name)}</span>`;
   b.addEventListener('click',()=>select(i));host.appendChild(b);return b;});
  let idx=0;
  function render(){const t=TABS[idx];
   tabs.forEach((b,i)=>{const on=i===idx;b.setAttribute('aria-selected',on);b.tabIndex=on?0:-1});
   panel.setAttribute('aria-labelledby','ex-tab-'+idx);
   h3.innerHTML=esc(t.h).replace(/&lt;br\s*\/?&gt;/gi,'<br>');
   pEl.textContent=t.p;
   checks.innerHTML=(t.c||[]).map(c=>`<div class="ex-chk"><i><svg viewBox="0 0 24 24">${IC.check}</svg></i><span>${esc(c)}</span></div>`).join('');
   link.innerHTML=`Explore ${esc(t.name)} <svg viewBox="0 0 24 24" aria-hidden="true">${IC.arrow}</svg>`;
   const rows=(t.card.rows||[]).map((r,k)=>`<div class="ex-crow" style="animation-delay:${k*60}ms"><span class="tile"><svg viewBox="0 0 24 24">${ri(r[0])}</svg></span><span class="lab">${esc(r[1])}</span><span class="val">${esc(r[2])}</span></div>`).join('');
   stage.innerHTML=`<div class="ex-cardwrap"><div class="ex-card behind" aria-hidden="true"></div><div class="ex-card"><div class="ex-ch"><svg viewBox="0 0 24 24">${ri(t.ic)}</svg>${esc(t.card.title)}</div>${rows}</div></div><div class="ex-conn"></div><div class="ex-arrow"><svg viewBox="0 0 24 24">${IC.down}</svg></div><div class="ex-pill"><svg viewBox="0 0 24 24">${IC.checkc}</svg><span class="ex-pt"><b>${esc(t.pill.t)}</b><small>${esc(t.pill.s)}</small></span></div>`;
   if(!RM){left.classList.remove('ex-textin');void left.offsetWidth;left.classList.add('ex-textin');
    stage.classList.remove('ex-anim');void stage.offsetWidth;stage.classList.add('ex-anim');}
  }
  function select(i){idx=(i+TABS.length)%TABS.length;render();}
  host.addEventListener('keydown',e=>{let n=idx;
   if(e.key==='ArrowRight')n=idx+1;else if(e.key==='ArrowLeft')n=idx-1;
   else if(e.key==='Home')n=0;else if(e.key==='End')n=TABS.length-1;else return;
   e.preventDefault();n=(n+TABS.length)%TABS.length;select(n);
   tabs[n].focus();tabs[n].scrollIntoView({block:'nearest',inline:'center'});});
  select(0);
 }
}

/* ---------- connected flow + POS rush (own block; placed last so a failure here can't stop reveal/hero) ---------- */
{
 const IC={
  qr:'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v3M14 21h3M21 21v-3"/>',
  card:'<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
  screen:'<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
  chef:'<path d="M6 13a4 4 0 0 1-.5-7.96A4 4 0 0 1 13 4.1 3.5 3.5 0 1 1 18 11v6H6z"/><path d="M6 17h12v3H6z"/>',
  bag:'<path d="M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0"/>',
  gift:'<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M12 9v12M3 13h18M12 9c-2-4-6-4-6-1.5S10 9 12 9c2 0 6 0 6-1.5S14 5 12 9"/>',
  chart:'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'};
 const DEFAULT_FLOW=[
  {ic:'qr',  t:'Order placed',       sub:'Website \u00b7 QR \u00b7 phone', h:'From guest to order.', d:'Guests order from your own website, a table QR code or by phone \u2014 items, options and notes stay together.', c:['Website & QR ordering','Modifiers & notes','Pickup, delivery, dine-in']},
  {ic:'card',t:'Payment',            sub:'Online or at counter', h:"Paid before it's cooked.", d:'Online card payments or cash on pickup, recorded with the order automatically.', c:['Online card payments','Cash / pay at counter','No commission per order']},
  {ic:'screen',t:'POS & order inbox',sub:'The counter',          h:'Every order in one place.', d:'New orders alert the counter instantly. Accept, set prep time and mix with walk-ins.', c:['Sound + visual alerts','Accept / set prep time','Walk-in orders in the same POS']},
  {ic:'chef',t:'Kitchen',            sub:'Display or printer',    h:'The kitchen knows first.', d:'Tickets go straight to the kitchen screen or printer with clear prep status.', c:['Kitchen display / printer','Prep status','Ready notification']},
  {ic:'bag', t:'Pickup & delivery',  sub:'On its way',            h:'Customers always know where it is.', d:"Status updates reach the customer from 'accepted' to 'ready' or 'on the way'.", c:['Live order status','SMS / email updates','Delivery zones & fees']},
  {ic:'gift',t:'Loyalty',            sub:'They come back',        h:'Every order brings them back.', d:'Points are credited automatically and redeemed on the next order.', c:['Auto points','Rewards at checkout','Repeat-customer insights']},
  {ic:'chart',t:'Reports',           sub:'End of shift',          h:'Close the day with a clear picture.', d:'Sales, top items and the commission you saved \u2014 ready at end of shift.', c:['Daily sales','Best-selling items','Commission saved']}];
 const STEPS=(window.LANDING&&window.LANDING.flow&&window.LANDING.flow.length)?window.LANDING.flow:DEFAULT_FLOW;
 const steps=$('fw-steps');
 if(steps){
  const N=STEPS.length,DUR=6000,pad=n=>String(n+1).padStart(2,'0');
  const chk='<svg viewBox="0 0 24 24"><path d="m5 12 5 5L20 7"/></svg>';
  const shot=$('fw-shot'),line=$('fw-line');
  const tabs=STEPS.map((st,i)=>{const b=document.createElement('button');
   b.className='fw-tab';b.type='button';b.setAttribute('role','tab');b.id='fw-tab-'+i;
   b.setAttribute('aria-controls','fw-panel');b.setAttribute('aria-selected','false');b.tabIndex=-1;
   b.innerHTML=`<span class="fw-dot" aria-hidden="true"></span><svg class="fw-ico" viewBox="0 0 24 24" aria-hidden="true">${IC[st.ic]}</svg><span class="fw-tt"><span class="fw-num">${pad(i)}</span><span class="fw-lbl">${esc(st.t)}</span><span class="fw-sub">${esc(st.sub)}</span></span>`;
   b.addEventListener('click',()=>select(i,true));steps.appendChild(b);return b;});
  const slides=STEPS.map((st,i)=>{const d=document.createElement('div');d.className='fw-slide';
   d.innerHTML=`<div class="fw-ph"><svg viewBox="0 0 24 24">${IC[st.ic]}</svg><span>${esc(st.t)}</span></div>`;
   const img=new Image();img.src=`/images/flow/${pad(i)}.webp`;img.alt=st.h;img.loading='lazy';
   d.appendChild(img);img.addEventListener('error',()=>img.remove());
   shot.insertBefore(d,shot.firstChild);return d;});
  const bartitle=$('fw-bartitle'),cur=$('fw-cur'),h3=$('fw-h3'),desc=$('fw-desc'),
        checks=$('fw-checks'),swap=$('fw-swap'),fill=$('fw-fill'),prog=$('fw-progfill'),
        pauseBtn=$('fw-pause'),nextBtn=$('fw-next'),panel=$('fw-panel');
  const PAUSE='<svg viewBox="0 0 24 24"><path d="M8 5v14M16 5v14"/></svg>';
  const PLAY='<svg viewBox="0 0 24 24"><path d="M7 5l12 7-12 7z"/></svg>';
  let idx=0,userPaused=RM,hovering=false,focused=false,inView=false,elapsed=0,lastT=0;
  pauseBtn.innerHTML=userPaused?PLAY:PAUSE;
  function render(){
   tabs.forEach((b,i)=>{const on=i===idx;b.setAttribute('aria-selected',on);b.tabIndex=on?0:-1});
   slides.forEach((d,i)=>d.classList.toggle('on',i===idx));
   const st=STEPS[idx];bartitle.textContent=st.t;cur.textContent=pad(idx);
   panel.setAttribute('aria-labelledby','fw-tab-'+idx);
   checks.innerHTML=st.c.map(c=>`<div class="fw-chk"><i>${chk}</i><span>${esc(c)}</span></div>`).join('');
   if(RM){h3.textContent=st.h;desc.textContent=st.d;}
   else{swap.classList.add('out');setTimeout(()=>{h3.textContent=st.h;desc.textContent=st.d;swap.classList.remove('out');},180);}
   if(line.offsetParent&&tabs[0]){const r0=tabs[0].querySelector('.fw-dot').getBoundingClientRect(),
     ra=tabs[idx].querySelector('.fw-dot').getBoundingClientRect(),
     rl=tabs[N-1].querySelector('.fw-dot').getBoundingClientRect(),lr=line.parentNode.getBoundingClientRect();
    line.style.top=(r0.top-lr.top+r0.height/2)+'px';line.style.height=(rl.top-r0.top)+'px';
    fill.style.height=(ra.top-r0.top)+'px';}
   const nx=new Image();nx.src=`/images/flow/${pad((idx+1)%N)}.webp`;
  }
  function select(i,user){idx=(i+N)%N;elapsed=0;prog.style.width='0';render();if(user&&!RM){userPaused=false;pauseBtn.innerHTML=PAUSE;}}
  function activeNow(){return !userPaused&&!hovering&&!focused&&inView&&!RM;}
  function loop(t){if(!lastT)lastT=t;const dt=t-lastT;lastT=t;
   if(activeNow()){elapsed+=dt;const p=Math.min(1,elapsed/DUR);prog.style.width=(p*100)+'%';if(p>=1)select(idx+1,false);}
   requestAnimationFrame(loop);}
  pauseBtn.addEventListener('click',()=>{userPaused=!userPaused;pauseBtn.innerHTML=userPaused?PLAY:PAUSE;
   pauseBtn.setAttribute('aria-label',userPaused?'Play autoplay':'Pause autoplay');lastT=0;});
  nextBtn.addEventListener('click',()=>select(idx+1,true));
  panel.addEventListener('pointerenter',()=>{hovering=true;lastT=0;});
  panel.addEventListener('pointerleave',()=>{hovering=false;lastT=0;});
  const sec=$('features');
  sec.addEventListener('focusin',()=>{focused=true;lastT=0;});
  sec.addEventListener('focusout',e=>{if(!sec.contains(e.relatedTarget)){focused=false;lastT=0;}});
  steps.addEventListener('keydown',e=>{let n=idx;
   if(e.key==='ArrowDown'||e.key==='ArrowRight')n=(idx+1)%N;
   else if(e.key==='ArrowUp'||e.key==='ArrowLeft')n=(idx-1+N)%N;
   else if(e.key==='Home')n=0;else if(e.key==='End')n=N-1;else return;
   e.preventDefault();select(n,true);tabs[n].focus();});
  // shared lightbox
  const lb=$('fw-lb'),lbbody=$('fw-lbbody');let lbReturn=null;
  function openLb(node,ret){lbbody.innerHTML='';lbbody.appendChild(node);lbReturn=ret||null;lb.hidden=false;$('fw-lbclose').focus();}
  function closeLb(){lb.hidden=true;if(lbReturn)lbReturn.focus();}
  $('fw-expand').addEventListener('click',()=>{const img=slides[idx].querySelector('img');let node;
   if(img){node=img.cloneNode();node.loading='eager';}
   else{node=document.createElement('div');node.className='fw-ph';node.innerHTML=`<svg viewBox="0 0 24 24">${IC[STEPS[idx].ic]}</svg><span>${esc(STEPS[idx].t)}</span>`;}
   openLb(node,$('fw-expand'));});
  $('fw-lbclose').addEventListener('click',closeLb);
  lb.addEventListener('click',e=>{if(e.target===lb)closeLb();});
  addEventListener('keydown',e=>{if(e.key==='Escape'&&!lb.hidden)closeLb();});
  new IntersectionObserver(([e])=>{inView=e.isIntersecting;lastT=0;},{threshold:.4}).observe(sec);
  addEventListener('resize',()=>{if(line.offsetParent)render();});
  select(0,false);
  if(!RM)requestAnimationFrame(loop);
  // Built for the rush: reuse the same lightbox
  const rscr=document.querySelector('.br-screen');
  if(rscr){const rimg=rscr.querySelector('img'),rexp=$('br-exp');
   const rfail=()=>{if(rimg&&rimg.parentNode)rimg.remove();};
   if(rimg){rimg.addEventListener('error',rfail);if(rimg.complete&&rimg.naturalWidth===0)rfail();}
   const rph='<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg><span>POS &amp; order inbox</span>';
   rexp.addEventListener('click',()=>{const cur=rscr.querySelector('img');let node;
    if(cur){node=cur.cloneNode();node.loading='eager';}
    else{node=document.createElement('div');node.className='fw-ph';node.innerHTML=rph;}
    openLb(node,rexp);});
  }
 }
}
}