'use strict';
{
const FRUITS=[
 {id:'strawberry',n:'فراولة',f:1},{id:'raspberry',n:'توت أحمر',f:.72},{id:'blackberry',n:'توت أسود',f:.78},{id:'blueberry',n:'توت أزرق',f:.62},
 {id:'cherry',n:'كرز',f:.8},{id:'gGrape',n:'عنب أخضر',f:.74},{id:'rGrape',n:'عنب أحمر',f:.74},{id:'bGrape',n:'عنب أسود',f:.74},
 {id:'kiwi',n:'كيوي',f:1,d:1},{id:'mango',n:'مانجو',f:1.15,d:1},{id:'pineapple',n:'أناناس',f:1.1,d:1},{id:'watermelon',n:'بطيخ',f:.92},
 {id:'melon',n:'شمام',f:.92},{id:'dragon',n:'فاكهة التنين',f:1.12,d:1},{id:'papaya',n:'بابايا',f:1.1,d:1},{id:'orange',n:'برتقال',f:1.05,d:1},
 {id:'grapefruit',n:'جريب فروت',f:1.1,d:1},{id:'pomegranate',n:'رمان',f:1.1,d:1},{id:'rApple',n:'تفاح أحمر',f:1.02,d:1},{id:'gApple',n:'تفاح أخضر',f:1.02,d:1},
 {id:'sApple',n:'تفاح سكري',f:1.02,d:1},{id:'coconut',n:'جوز هند',f:1.08,d:1}
].filter(x=>x.متوفر!==false);
// photos: صور الباقة الحقيقية. أضف {src,n,mix} لكل تشكيلة جديدة: الصورة واسمها وفواكهها من تحت لفوق
const SHAPES=[
 {id:'layers',c:'#dcecb6',n:'هرم طبقات',t:'كل صنف طبقة لحاله',fit:'contain',photos:[{src:'',n:'الأساسية',mix:'blackberry gGrape kiwi strawberry'}]},
 {id:'spiral',c:'#f8e2a6',n:'هرم حلزوني',t:'صفوف رفيعة تلف على الهرم',fit:'contain',photos:[{src:'',n:'الأساسية',mix:'watermelon gGrape melon strawberry cherry kiwi dragon'}]},
 {id:'tower',c:'#f5cfc8',n:'برج مشكّل',t:'قطع كبيرة وصغيرة متداخلة',fit:'cover',photos:[{src:'',n:'الأساسية',mix:'mango strawberry dragon kiwi blackberry rGrape gGrape raspberry blueberry'}]},
 {id:'box',c:'#f7d3b2',n:'بوكس',t:'تشكيلة مرتبة في صندوق خشب',fit:'cover',photos:[{src:'',n:'الأساسية',mix:'mango strawberry kiwi gGrape dragon raspberry blackberry blueberry melon'}]}];
const COMBOS=[{n:'شايفة نفسها',f:'strawberry raspberry cherry gGrape'},{n:'خضرا يا بعدي',f:'gGrape kiwi dragon strawberry'},{n:'ليلة الملكة',f:'strawberry dragon cherry gGrape',top:'rings'},{n:'وصل الدلع',f:'mango melon strawberry kiwi'},{n:'سهرة توت',f:'blackberry blueberry raspberry strawberry'},{n:'عز الصيف',f:'watermelon melon gGrape mango'}];
const LINES={strawberry:'أنا الأساس هنا',raspberry:'صغير بس مغرور',blackberry:'الأسود يليق بي',blueberry:'الأزرق جاي بثقله',cherry:'الكرزة وصلت، وقّفوا',gGrape:'حبة تجر حبة',rGrape:'الأحمر له هيبته',bGrape:'غامض شوي',kiwi:'لا تقشرني بعينك',mango:'وصل الدلع',pineapple:'التاج عليّ',watermelon:'برّد على قلبك',melon:'حلاوتي هادية',dragon:'اسمي يكفي',papaya:'من يومي استوائية',orange:'عصرة وتفوق',grapefruit:'فيني نكهة وعناد',pomegranate:'كل حبة بحسابها',rApple:'الكلاسيك ما يغيب',gApple:'حامض ومعجب بنفسي',sApple:'سكّر بدون سكّر',coconut:'أبيض من جوّا'};
const TINT={red:[255,226,222],green:[232,244,208],gold:[255,239,203],plum:[232,224,243],pink:[253,223,234]};
const HUE={strawberry:'red',raspberry:'red',cherry:'red',watermelon:'red',rGrape:'red',pomegranate:'red',rApple:'red',grapefruit:'red',gGrape:'green',kiwi:'green',gApple:'green',mango:'gold',melon:'gold',orange:'gold',pineapple:'gold',papaya:'gold',sApple:'gold',coconut:'gold',blackberry:'plum',blueberry:'plum',bGrape:'plum',dragon:'pink'};
const SIZES=[{id:'s',n:'صغير',max:4,k:.74},{id:'m',n:'وسط',max:6,k:.9},{id:'l',n:'كبير',max:9,k:1}];
const TOPS=[{id:'cherry',n:'كرزة',t:'وهذي كرزتها'},{id:'rings',n:'خواتم',t:'للملكة والزواج'},{id:'card',n:'كرت',t:'اكتب عليه عبارتك'},{id:'none',n:'بدون',t:'الفواكه تكفي'}];
/* =================================== */
const $=i=>document.getElementById(i), byId=Object.fromEntries(FRUITS.map(x=>[x.id,x])), T=Math.PI*2;
const rng=s=>()=>{s|=0;s=s+0x6D2B79F5|0;let t=Math.imul(s^s>>>15,1|s);t=t+Math.imul(t^t>>>7,61|t)^t;return((t^t>>>14)>>>0)/4294967296};

/* ---------- رسم الفواكه ---------- */
const P=160;
function ball(c,x,y,r,a,b,d,sy=1){
  c.save();c.translate(x,y);c.scale(1,sy);
  const g=c.createRadialGradient(-r*.35,-r*.4,r*.08,0,0,r);g.addColorStop(0,a);g.addColorStop(.5,b);g.addColorStop(1,d);
  c.fillStyle=g;c.beginPath();c.arc(0,0,r,0,T);c.fill();
  c.fillStyle='rgba(255,255,255,.55)';c.beginPath();c.ellipse(-r*.38,-r*.45,r*.2,r*.12,-.7,0,T);c.fill();c.restore();
}
function disc(c,r,fill,sx=1){c.beginPath();c.ellipse(0,0,r*sx,r,0,0,T);c.fillStyle=fill;c.fill()}
function rad(c,r,...s){const g=c.createRadialGradient(0,0,0,0,0,r);s.forEach(([o,k])=>g.addColorStop(o,k));return g}
function berry(c,a,b,d){
  const pts=[];for(let y=-3;y<=3;y++)for(let x=-3;x<=3;x++){const px=(x+(y&1?.5:0))*21,py=y*19;if((px/58)**2+(py/66)**2<=1)pts.push([px,py])}
  c.fillStyle=d;c.beginPath();c.ellipse(0,0,62,68,0,0,T);c.fill();
  pts.sort((p,q)=>Math.hypot(...q)-Math.hypot(...p)).forEach(([x,y])=>ball(c,x,y,15,a,b,d));
}
function citrus(c,rind,pith,flesh,edge){
  disc(c,70,rind);disc(c,64,pith);
  for(let i=0;i<10;i++){c.save();c.rotate(i*T/10);c.beginPath();c.moveTo(0,-7);c.lineTo(15,-50);c.quadraticCurveTo(0,-64,-15,-50);c.closePath();
    const g=c.createLinearGradient(0,-7,0,-60);g.addColorStop(0,edge);g.addColorStop(1,flesh);c.fillStyle=g;c.fill();
    c.strokeStyle='rgba(255,255,255,.35)';c.lineWidth=1.5;c.beginPath();c.moveTo(-3,-24);c.lineTo(-6,-48);c.moveTo(4,-28);c.lineTo(5,-50);c.stroke();c.restore()}
}
function apple(c,a,d){
  const sh=k=>{c.beginPath();c.moveTo(0,-46*k);c.bezierCurveTo(30*k,-74*k,72*k,-50*k,68*k,-4*k);c.bezierCurveTo(64*k,46*k,28*k,74*k,0,60*k);c.bezierCurveTo(-28*k,74*k,-64*k,46*k,-68*k,-4*k);c.bezierCurveTo(-72*k,-50*k,-30*k,-74*k,0,-46*k);c.closePath()};
  const g=c.createLinearGradient(-60,-60,60,60);g.addColorStop(0,a);g.addColorStop(1,d);sh(1);c.fillStyle=g;c.fill();
  sh(.85);c.fillStyle=rad(c,64,[0,'#fff3cf'],[1,'#fffbea']);c.fill();
  c.strokeStyle='#e6d49a';c.lineWidth=3;c.beginPath();c.ellipse(0,4,20,25,0,0,T);c.stroke();
  c.fillStyle='#5a2c12';for(const s of[-1,1]){c.beginPath();c.ellipse(s*8,5,4.5,10,s*.25,0,T);c.fill()}
  c.strokeStyle='#6b4423';c.lineWidth=5;c.lineCap='round';c.beginPath();c.moveTo(0,-42);c.lineTo(5,-70);c.stroke();
}
function leaves(c,y,n,r){c.fillStyle='#3f9a35';for(let i=0;i<n;i++){c.save();c.translate(0,y);c.rotate((i/(n-1)-.5)*2.9);c.beginPath();c.moveTo(-7,0);c.quadraticCurveTo(-9,-r*.6,0,-r);c.quadraticCurveTo(9,-r*.6,7,0);c.fill();c.restore()}}
const DRAW={
 strawberry(c){const g=c.createRadialGradient(-20,-20,6,0,5,78);g.addColorStop(0,'#ff6a55');g.addColorStop(.45,'#e8202a');g.addColorStop(1,'#a40a1c');
  c.fillStyle=g;c.beginPath();c.moveTo(0,-48);c.bezierCurveTo(44,-62,68,-26,56,8);c.bezierCurveTo(46,42,20,70,0,72);c.bezierCurveTo(-20,70,-46,42,-56,8);c.bezierCurveTo(-68,-26,-44,-62,0,-48);c.fill();
  for(let y=-3;y<4;y++)for(let x=-3;x<=3;x++){const px=(x+(y&1?.5:0))*19,py=y*16+8;if(Math.abs(px)<48-Math.max(0,py)*.62&&py>-32){c.fillStyle='#8e0716';c.beginPath();c.ellipse(px,py+1,3.6,5,0,0,T);c.fill();c.fillStyle='#ffd86b';c.beginPath();c.ellipse(px,py,2.2,3.6,0,0,T);c.fill()}}
  c.fillStyle='rgba(255,255,255,.35)';c.beginPath();c.ellipse(-28,-24,11,6,-.7,0,T);c.fill();leaves(c,-44,7,33)},
 raspberry(c){berry(c,'#ff93a2','#e02848','#9c0c2b')},
 blackberry(c){berry(c,'#8d7a9c','#33203f','#120a18')},
 blueberry(c){ball(c,0,0,66,'#9db4ea','#44599f','#1d2656');c.fillStyle='#161d45';c.save();c.translate(8,-6);for(let i=0;i<5;i++){c.rotate(T/5);c.beginPath();c.moveTo(-9,0);c.lineTo(0,-24);c.lineTo(9,0);c.fill()}c.fillStyle='#33427f';c.beginPath();c.arc(0,0,9,0,T);c.fill();c.restore()},
 cherry(c){ball(c,0,14,58,'#ff6b78','#a80d26','#4a0211',.95);c.fillStyle='rgba(50,0,10,.5)';c.beginPath();c.ellipse(2,-30,14,5,0,0,T);c.fill()},
 gGrape(c){ball(c,0,0,64,'#f2f9b0','#b4d146','#6e9420',1.1)},
 rGrape(c){ball(c,0,0,64,'#efa0b4','#a3304f','#571029',1.1)},
 bGrape(c){ball(c,0,0,64,'#a99acb','#453063','#1a1030',1.1)},
 kiwi(c){disc(c,70,'#7a5a2c');disc(c,65,rad(c,65,[0,'#f4f7d0'],[.24,'#eef3b8'],[.34,'#a6d12f'],[.8,'#78b51f'],[1,'#a9d644']));
  c.strokeStyle='rgba(240,250,190,.55)';c.lineWidth=2;for(let i=0;i<26;i++){c.save();c.rotate(i*T/26);c.beginPath();c.moveTo(0,-20);c.lineTo(0,-58);c.stroke();c.fillStyle='#1c1a10';c.beginPath();c.ellipse(4,-29-(i%2)*7,2.3,5,0,0,T);c.fill();c.restore()}},
 mango(c){disc(c,72,'#e58a12',.86);c.save();c.beginPath();c.ellipse(0,0,56,66,0,0,T);c.clip();c.fillStyle='#e08a08';c.fillRect(-80,-80,160,160);c.rotate(.7);
  for(let y=-4;y<4;y++)for(let x=-4;x<4;x++){const g=c.createLinearGradient(x*25,y*25,x*25+24,y*25+24);g.addColorStop(0,'#ffe676');g.addColorStop(1,'#ffb81c');c.fillStyle=g;c.beginPath();c.roundRect(x*25+1.5,y*25+1.5,22,22,5);c.fill()}c.restore()},
 pineapple(c){c.fillStyle='#c98a14';c.beginPath();for(let i=0;i<=120;i++){const a=i/120*T,r=67+4*Math.cos(a*14);c.lineTo(Math.cos(a)*r,Math.sin(a)*r)}c.fill();disc(c,63,rad(c,63,[0,'#fff3a0'],[.4,'#ffe25a'],[1,'#ffc928']));
  c.strokeStyle='rgba(214,140,10,.55)';c.lineWidth=2;for(let i=0;i<22;i++){c.save();c.rotate(i*T/22);c.beginPath();c.moveTo(0,-26);c.lineTo(i%2?3:-3,-57);c.stroke();c.restore()}disc(c,20,'#e3a11c');disc(c,16,'#a86d10')},
 watermelon(c){ball(c,0,0,66,'#ff9a8c','#f0384a','#b5142c');c.fillStyle='#33100f';for(const[x,y,a]of[[-22,14,.4],[12,-20,-.3],[26,20,.6],[-4,38,0],[-34,-16,.2]]){c.save();c.translate(x,y);c.rotate(a);c.beginPath();c.ellipse(0,0,4,7,0,0,T);c.fill();c.restore()}},
 melon(c){ball(c,0,0,66,'#ffe0a6','#ffad4f','#dd7a1d')},
 dragon(c){disc(c,72,'#d6176f',.92);disc(c,72,'#f0428f',.88);disc(c,63,rad(c,63,[0,'#fff'],[1,'#ece9ee']),.88);const r=rng(5);c.fillStyle='#1d1a20';for(let i=0;i<75;i++){const a=r()*T,q=Math.sqrt(r())*56;c.beginPath();c.ellipse(Math.cos(a)*q*.88,Math.sin(a)*q,2.2,3,a,0,T);c.fill()}},
 papaya(c){disc(c,74,'#e0a02a',.76);disc(c,69,rad(c,69,[0,'#ff7a35'],[.6,'#ff8a3c'],[1,'#ffb04f']),.75);disc(c,40,'#c9501a',.52);const r=rng(9);for(let i=0;i<22;i++){const a=r()*T,q=Math.sqrt(r())*32;ball(c,Math.cos(a)*q*.5,Math.sin(a)*q,6,'#7d8577','#2a2d28','#0e0f0d')}},
 orange(c){citrus(c,'#f08a12','#fff0cd','#ffa21f','#ffc55a')},
 grapefruit(c){citrus(c,'#f2a13a','#ffe9da','#ee4c50','#ff8f83')},
 pomegranate(c){leaves(c,-58,3,0);disc(c,72,'#9b1226');disc(c,64,'#ffe6bd');for(let i=0;i<5;i++){c.save();c.rotate(i*T/5);for(const[x,y]of[[0,-20],[-10,-35],[10,-35],[-17,-50],[0,-51],[17,-50]])ball(c,x,y,8.6,'#ff8a96','#d3132f','#7c0419');c.restore()}},
 rApple(c){apple(c,'#ef3b3b','#a30d1d')},gApple(c){apple(c,'#b6dc4c','#6fa31c')},sApple(c){apple(c,'#ffe07a','#e59a3c')},
 coconut(c){disc(c,73,'#4f2f18');disc(c,67,'#8a5a32');disc(c,63,'#fffdf7');disc(c,41,rad(c,41,[0,'#d9d6cc'],[.7,'#ece9df'],[1,'#fbf8ef']));c.strokeStyle='#c7c2b4';c.lineWidth=3;c.beginPath();c.arc(0,0,41,Math.PI*.95,Math.PI*1.75);c.stroke()}
};
// أيقونات القائمة تختلف عن القطعة لبعض الأصناف
const cluster=(a,b,d)=>c=>{c.strokeStyle='#6b7a2a';c.lineWidth=6;c.lineCap='round';c.beginPath();c.moveTo(0,-44);c.lineTo(8,-72);c.stroke();for(const[y,n]of[[-36,3],[-12,4],[14,3],[37,2],[56,1]])for(let i=0;i<n;i++)ball(c,(i-(n-1)/2)*30,y,19,a,b,d)};
const wedge=(rind,rind2,fl,seed)=>c=>{const w=(r,k)=>{c.beginPath();c.moveTo(0,-62);c.arc(0,-62,r,Math.PI*.2,Math.PI*.8);c.closePath();c.fillStyle=k;c.fill()};w(134,rind);w(122,rind2);w(113,fl);if(seed){c.fillStyle='#2c0d0c';for(const[x,y]of[[-22,8],[2,-14],[22,10],[0,26],[-44,28],[44,28]]){c.beginPath();c.ellipse(x,y,3.6,6.5,0,0,T);c.fill()}}};
const ICON={gGrape:cluster('#f2f9b0','#b4d146','#6e9420'),rGrape:cluster('#efa0b4','#a3304f','#571029'),bGrape:cluster('#a99acb','#453063','#1a1030'),watermelon:wedge('#2f7d32','#eaf3c8','#ee3547',1),melon:wedge('#c9a867','#dfe39a','#ffab4d',0)};
const mk=(w,h)=>{const e=document.createElement('canvas');e.width=w;e.height=h;return e};
function leaf(c,s){c.fillStyle='#37822f';c.beginPath();c.moveTo(0,s*.5);c.quadraticCurveTo(s*.42,0,0,-s*.6);c.quadraticCurveTo(-s*.42,0,0,s*.5);c.fill();c.strokeStyle='#8fc46b';c.lineWidth=2;c.beginPath();c.moveTo(0,s*.4);c.lineTo(0,-s*.4);c.stroke()}
function rings(c){
  const g=c.createLinearGradient(-90,-180,90,0);g.addColorStop(0,'#f6d47a');g.addColorStop(.5,'#c98f1d');g.addColorStop(1,'#efc65a');c.strokeStyle=g;c.lineWidth=11;
  c.beginPath();c.moveTo(0,20);c.lineTo(0,-32);c.stroke();c.beginPath();c.arc(36,-82,50,0,T);c.stroke();c.beginPath();c.arc(-36,-76,50,0,T);c.stroke();
  c.lineWidth=6;c.lineJoin='round';c.fillStyle='#fff6d8';c.beginPath();c.moveTo(-36,-128);c.lineTo(-64,-158);c.lineTo(-52,-176);c.lineTo(-20,-176);c.lineTo(-8,-158);c.closePath();c.fill();c.stroke();c.beginPath();c.moveTo(-64,-158);c.lineTo(-8,-158);c.moveTo(-48,-158);c.lineTo(-36,-130);c.lineTo(-24,-158);c.stroke();
}
function card(c,s){
  const g=c.createLinearGradient(-110,-130,110,0);g.addColorStop(0,'#f6d47a');g.addColorStop(.5,'#c98f1d');g.addColorStop(1,'#f3d27a');
  c.strokeStyle=g;c.lineWidth=8;c.beginPath();c.moveTo(0,24);c.lineTo(0,-24);c.stroke();
  c.save();c.translate(0,-84);c.rotate(-.04);c.fillStyle='rgba(0,0,0,.28)';c.beginPath();c.roundRect(-122,-60,252,130,14);c.fill();
  c.fillStyle='#fffdf6';c.beginPath();c.roundRect(-126,-66,252,130,14);c.fill();c.strokeStyle=g;c.lineWidth=5;c.beginPath();c.roundRect(-117,-57,234,112,9);c.stroke();
  const w=(s||'عبارتك هنا').split(/\s+/),L=[''];let z=38;c.textAlign='center';c.textBaseline='middle';c.direction='rtl';const F=()=>c.font=`800 ${z}px Cairo,"Readex Pro",Tahoma,sans-serif`;F();
  for(const x of w){const t=(L[L.length-1]+' '+x).trim();if(L[L.length-1]&&c.measureText(t).width>200)L.push(x);else L[L.length-1]=t}
  while(z>13&&(L.some(x=>c.measureText(x).width>206)||L.length*z*1.3>104)){z-=2;F()}
  c.fillStyle='#741435';L.forEach((x,i)=>c.fillText(x,0,(i-(L.length-1)/2)*z*1.3));c.restore();
}
const topOf=s=>s.top==='card'?'card:'+(s.card||''):s.top;
const ease=x=>x<=0?0:x>=1?1:1+2.2*(x-1)**3+1.2*(x-1)**2;


const params=new URLSearchParams(document.querySelector('meta[name="bouquet-options"]')?.content || location.search);
if (parent === window) location.replace('/?section=cuts');
window.addEventListener('message',event=>{
  if(event.origin===window.origin && event.source===parent && event.data==='bk-retry')sync();
});
const PRICES={};
for(const shape of SHAPES){
  PRICES[shape.id]={};
  for(const size of SIZES){
    const value=Number(params.get('BK-BOUQUET-'+shape.id+'-'+size.id));
    PRICES[shape.id][size.id]=value>0 && Number.isFinite(value)?value:null;
  }
}
const send=(action,extra={})=>parent.postMessage(JSON.stringify({type:'bk-bouquet',action,...extra}),window.origin);
const calm=matchMedia('(prefers-reduced-motion: reduce)').matches;
const sprites={};
for(const [id,draw] of Object.entries(DRAW)){
  const tile=mk(160,160),pen=tile.getContext('2d');
  pen.translate(80,80);draw(pen);sprites[id]=tile;
}
// The source export contains the fruit illustration functions but no photo masks.
// Compose the selected fruit in depth order for each arrangement.
function render(canvas,s){
  const c=canvas.getContext('2d'),w=canvas.width,h=canvas.height;
  c.setTransform(1,0,0,1,0,0);c.clearRect(0,0,w,h);
  if(!s.sel.length)return;
  const z=Math.min(w/610,h/670)*({s:.8,m:.91,l:1}[s.size]);
  c.translate(w/2,h/2);c.scale(z,z);
  const r=rng(s.seed||1),box=s.shape==='box',tower=s.shape==='tower',spiral=s.shape==='spiral';
  const accent=s.top!=='none',base=235,high=box?292:tower?368:456;
  if(accent)c.translate(0,34);
  if(box)c.translate(0,-42);
  const shadow=c.createRadialGradient(0,0,5,0,0,270);
  shadow.addColorStop(0,'#2b100b70');shadow.addColorStop(1,'#2b100b00');
  c.save();c.translate(0,base+48);c.scale(1,.2);c.fillStyle=shadow;c.fillRect(-280,-280,560,560);c.restore();
  function oval(x,y,a,b,color){c.fillStyle=color;c.beginPath();c.ellipse(x,y,a,b,0,0,T);c.fill()}
  function piece(id,x,y,d){
    c.save();c.translate(x,y);c.rotate((r()-.5)*.65);
    c.shadowColor='#27081075';c.shadowBlur=4*z;c.shadowOffsetY=5*z;
    c.drawImage(sprites[id],-d/2,-d/2,d,d);c.restore()
  }
  function wood(y,h){
    const g=c.createLinearGradient(-246,y,246,y);['#9d572a','#efbf81','#cc864c','#f5cd92','#9a562e'].forEach((a,i)=>g.addColorStop(i/4,a));
    c.fillStyle=g;c.beginPath();c.roundRect(-246,y,492,h,16);c.fill();
  }
  if(box){
    wood(-140,425);c.fillStyle='#5a3428';c.fillRect(-234,-128,468,383);
    for(let j=0;j<6;j++)for(let k=0;k<7;k++){
      piece(s.sel[(j*7+k)%s.sel.length],(k-3)*65+(r()-.5)*12,-96+j*62,86+r()*10);
    }
    wood(215,70);c.fillStyle='#741435';c.fillRect(-36,215,72,70);
    c.fillStyle='#fff5dc';c.textAlign='center';c.font='bold 22px Cairo';c.fillText('كرز',0,258);
  }else{
    oval(0,base+20,247,43,'#b48c50');oval(0,base+10,250,42,'#fff9e7');oval(0,base+6,230,34,'#bf9a60');
    for(let k=0;k<23;k++){c.save();c.translate((k-11)*19,base-2);c.rotate((k-11)*.16);leaf(c,83);c.restore()}
    const n=spiral?14:tower?9:Math.max(s.sel.length,9);
    let pos=0;
    for(let j=n-1;j>=0;j--){
      const t=j/(n-1),radius=tower?126+t*53:12+177*t,y=base-high+t*(high-52);
      const count=Math.max(1,Math.round(radius/(spiral?19:26))+1);
      oval(0,y,radius+20,35,'#473520');
      for(let k=0;k<count;k++){
        const u=count===1?0:k/(count-1)*2-1;
        const index=tower?pos++:spiral?Math.floor((u+1)*2+j*.68):Math.floor((n-1-j)*s.sel.length/n);
        const f=s.sel[index%s.sel.length];
        piece(f,u*radius,y+18*(1-u*u)+r()*6,(spiral?63:tower?89:84)*(1+r()*.13));
      }
    }
    if(tower)for(let k=0;k<5;k++)piece(s.sel[k%s.sel.length],(k-2)*42,base-high-24+4*Math.abs(k-2),77);
  }
  if(accent){
    c.save();c.translate(0,box?-104:base-high-12);c.scale(.72,.72);
    if(s.top==='cherry')piece('cherry',0,-48,125);
    else if(s.top==='rings')rings(c);else card(c,s.card);c.restore();
  }
}
for(const shape of SHAPES){
  shape.photos[0].src='/cuts/photos/'+shape.id+'.jpg';
}
const arrangementPhotos=new Map();
$('heroArt').src=SHAPES[1].photos[0].src;
const cv=$('view'),sg=$('stage');
let dirty=false,tTop=0;
const compare=document.createElement('button');
compare.id='compare';
compare.type='button';
compare.hidden=true;
sg.append(compare);
compare.onclick=()=>{remake(compare.getAttribute('aria-pressed')!=='true');sync()};
function remake(showOriginal=false){
  const r=cv.getBoundingClientRect(),scale=Math.min(devicePixelRatio||1,2);
  if(!r.width)return;
  cv.width=Math.round(r.width*scale);cv.height=Math.round(r.height*scale);
  const photo=arrangementPhotos.get(st.shape);
  const standard=st.top===topDef(st.shape)&&st.sel.join()===mixFor(st).join()&&st.seed===1;
  const comparing=showOriginal===true&&!standard&&!!photo;
  if(comparing)$('say1').hidden=true;
  compare.hidden=!photo||standard||!st.sel.length;
  compare.setAttribute('aria-pressed',String(comparing));
  compare.textContent=comparing?'عرض تصميمك':'صورة الباقة';
  if(photo&&(standard||comparing)){
    sg.style.background='#fff';
    const factor=Math.min(cv.width*.93/photo.naturalWidth,cv.height*.96/photo.naturalHeight);
    const w=photo.naturalWidth*factor,h=photo.naturalHeight*factor;
    cv.getContext('2d').drawImage(photo,(cv.width-w)/2,(cv.height-h)/2,w,h);
  }else{
    sg.style.background=shapeOf(st.shape).c+'55';
    render(cv,st);
  }
  if(!calm)cv.animate([{opacity:.76,transform:'scale(.97)'},{opacity:1,transform:'scale(1)'}],{duration:210});
}
new ResizeObserver(remake).observe(cv);
const max=()=>SIZES.find(x=>x.id===st.size).max;
const mixFor=s=>shapeOf(s.shape).photos[0].mix.split(' ');

let st={shape:'layers',size:'m',sel:[],top:'none',seed:1,qty:1,auto:true,edit:null,ph:0,card:''},view='store';
const has=(a,i)=>a.some(x=>x.id===i);
let tt,ttAt=0;const toast=(m,label,fn)=>{const e=$('toast');e.textContent='';const s=document.createElement('span');s.textContent=m;e.append(s);if(label){const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=()=>{e.hidden=true;fn()};e.append(b)}e.hidden=false;ttAt=performance.now();clearTimeout(tt);tt=setTimeout(()=>e.hidden=true,label?6000:3200)};
const past=[];const keep=()=>{past.push(JSON.stringify({st}));if(past.length>40)past.shift()};
const cost=x=>PRICES[x.shape][x.size]*(x.qty||1),sar=n=>n==null?'غير متاح':`${n.toLocaleString('en-US')} ريال`,coin=(n,z)=>n==null?'<mark class="coin">غير متاح</mark>':`<mark class="coin"><small>${z}</small><strong>${n}</strong><small>ريال</small></mark>`;
const undo=()=>{const p=past.pop();if(!p)return;({st}=JSON.parse(p));if(view==='design')remake();sync()};
const nm=(a,i)=>a.find(x=>x.id===i).n, names=l=>l.map(i=>byId[i].n).join('، ');
const opt=(id,html,c='opt')=>`<button type="button" class="${c}" data-id="${id}">${html}</button>`;
const LEAF='<svg viewBox="0 0 135 272" aria-hidden="true"><path d="M66 0C20 48-6 104 1 158c6 46 44 86 104 112 40-46 38-100 22-152C115 78 92 36 66 0Z"/></svg>',ARROW='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
$('goods').innerHTML=SHAPES.map(s=>`<button type="button" class="good" data-id="${s.id}" style="--t:${s.c}">${LEAF}<img src="${s.photos[0].src}" alt="" style="object-fit:${s.fit}"><div><b>${s.n}</b><em>${ARROW}</em><span>${s.t}</span><ul class="tag">${SIZES.map(z=>`<li>${z.n}<strong>${sar(PRICES[s.id][z.id])}</strong></li>`).join('')}</ul></div></button>`).join('');
const pics=SHAPES.map(s=>opt(s.id,`<img src="${s.photos[0].src}" alt="" loading="lazy" style="object-fit:${s.fit}">${s.n}<strong class="cost"></strong>`)).join('');
$('shapes').innerHTML=pics;$('askShapes').innerHTML=pics;
$('sizes').innerHTML=SIZES.map(s=>opt(s.id,`${s.n}<small>${s.serves?s.serves+'<br>':''}لين ${s.max} أصناف</small><strong class="cost"></strong>`)).join('');
$('tops').innerHTML=TOPS.filter(t=>t.id!=='cherry'||byId.cherry).map(s=>opt(s.id,`${s.n}<small>${s.t}</small>`)).join('');
$('fruits').innerHTML=FRUITS.map(f=>opt(f.id,`<canvas width="120" height="120"></canvas>${f.n}<i hidden></i>`)).join('');
$('items').innerHTML=FRUITS.map(f=>opt(f.id,`<canvas width="160" height="160"></canvas>${f.n}<i>+</i>`,'item')).join('');
COMBOS.forEach(c=>c.l=c.f.split(' ').filter(i=>byId[i]));
$('combos').innerHTML=COMBOS.map((c,i)=>`<button type="button" class="combo" data-i="${i}"><span>${c.l.slice(0,3).map(f=>`<canvas width="80" height="80" data-id="${f}"></canvas>`).join('')}</span>${c.n}</button>`).join('');
const FRUIT_PATHS={"pineapple": "/images/catalog/odoo/bk-70.jpg", "orange": "/images/catalog/odoo/bk-74.jpg", "watermelon": "/images/catalog/odoo/bk-77.jpg", "pomegranate": "/images/catalog/odoo/bk-92.jpg", "melon": "/images/catalog/odoo/bk-95.jpg", "rGrape": "/images/catalog/odoo/bk-98.jpg", "kiwi": "/images/catalog/odoo/bk-109.jpg", "rApple": "/app/releases/20261231193501/catalog/apples-520.jpg", "mango": "/app/releases/20261231193501/catalog/mango-520.jpg", "strawberry": "/app/releases/20261231193501/catalog/strawberries-520.jpg", "cherry": "/app/releases/20261231193501/catalog/cherries-520.jpg"};
// Square details from the original photographs, in source pixels.
const fruitDetails={
  blackberry:['layers',374,741,144],
  gGrape:['layers',333,467,120],
  dragon:['box',404,369,128],
  raspberry:['tower',501,862,52],
  blueberry:['tower',537,388,44],
};
const catalogPhotos=new Map();
function fetchPhoto(src,ready){
  const image=new Image();
  image.decoding='async';
  image.onload=()=>{if(image.naturalWidth>0)ready(image)};
  image.src=src;
}
function drawListPhoto(ctx,size,id){
  const detail=fruitDetails[id];
  const image=detail?arrangementPhotos.get(detail[0]):catalogPhotos.get(id);
  if(!image)return false;
  const dim=detail?detail[3]:Math.min(image.naturalWidth,image.naturalHeight);
  const x=detail?detail[1]:(image.naturalWidth-dim)/2;
  const y=detail?detail[2]:(image.naturalHeight-dim)/2;
  ctx.save();ctx.beginPath();ctx.arc(size/2,size/2,size*.49,0,T);ctx.clip();
  ctx.drawImage(image,x,y,dim,dim,0,0,size,size);
  ctx.restore();
  return true;
}
function loadArtwork(){
  for(const [id,file] of Object.entries(FRUIT_PATHS)){
    fetchPhoto(file, image=>{
      catalogPhotos.set(id,image);
      icons();
    });
  }
  for(const shape of SHAPES){
    fetchPhoto(shape.photos[0].src, image=>{
      arrangementPhotos.set(shape.id,image);
      icons();
      if(view==='design'&&st.shape===shape.id)remake();
    });
  }
}

const icon1=(e,k)=>{const c=e.getContext('2d'),w=e.width;c.clearRect(0,0,w,w);if(drawListPhoto(c,w,k))return;{c.save();c.translate(w/2,w/2);c.scale(w/158,w/158);(ICON[k]||DRAW[k])(c);c.restore()}};
const icons=()=>{document.querySelectorAll('#fruits .opt,#items .item').forEach(b=>icon1(b.querySelector('canvas'),b.dataset.id));document.querySelectorAll('.combo canvas').forEach(e=>icon1(e,e.dataset.id));document.querySelectorAll('.ph canvas').forEach(e=>icon1(e,'cherry'))};
icons();
const shapeOf=i=>SHAPES.find(x=>x.id===i),mixOf=()=>(shapeOf(st.shape).photos[st.ph]||shapeOf(st.shape).photos[0]).mix.split(' ').filter(i=>byId[i]);
const topDef=i=>i==='spiral'?'rings':'none',sizeDef=n=>(SIZES.find(z=>z.max>=Math.max(5,n))||SIZES[SIZES.length-1]).id;
const useMix=()=>{st.sel=mixOf();st.size=sizeDef(st.sel.length);st.sel=st.sel.slice(0,max())};
// الصورة الأصلية تبقى لين يتغير صنف أو حجم أو زينة
const pure=x=>{const m=mixFor(x);return x.seed===1&&x.top===topDef(x.shape)&&x.size===sizeDef(m.length)&&x.sel.length===m.length&&m.every(i=>x.sel.includes(i))};
const orig=()=>{st.seed=1;st.top=topDef(st.shape);st.auto=true;useMix()};

function sync(){

  const S=shapeOf(st.shape),ph=S.photos[0];
  $('orig').disabled=pure(st);$('undo').disabled=!past.length;$('mix').disabled=st.sel.length<2;
  $('view').setAttribute('aria-label',compare.getAttribute('aria-pressed')==='true'?'صورة الباقة الأصلية '+S.n:`${S.n}، ${nm(SIZES,st.size)}، ${st.sel.length?names(st.sel):'بدون فواكه'}`);
  $('mixes').hidden=S.photos.length<2;$('mixes').innerHTML=S.photos.length<2?'':S.photos.map((p,i)=>`<button type="button" class="opt" data-p="${i}" aria-pressed="${p===ph}"><img src="${p.src}" alt="" style="object-fit:${S.fit}">${p.n}</button>`).join('');
  for(const[box,k]of[['shapes','shape'],['sizes','size'],['tops','top']])$(box).querySelectorAll('.opt').forEach(b=>b.setAttribute('aria-pressed',b.dataset.id===st[k]));
  $('fruits').querySelectorAll('.opt').forEach(b=>{const i=st.sel.indexOf(b.dataset.id),e=b.querySelector('i');b.setAttribute('aria-pressed',i>=0);e.hidden=i<0;e.textContent='✓'});
  $('sizes').querySelectorAll('.opt').forEach(b=>b.querySelector('.cost').textContent=sar(PRICES[st.shape][b.dataset.id]));
  document.querySelectorAll('#shapes .opt,#askShapes .opt').forEach(b=>b.querySelector('.cost').textContent=sar(PRICES[b.dataset.id][st.size]));
  $('tagNow').innerHTML=coin(PRICES[st.shape][st.size],nm(SIZES,st.size));
  $('say').hidden=st.top!=='card';if($('card').value!==st.card)$('card').value=st.card;
  const mine=st.auto?[]:st.sel,n=st.sel.length;
  $('items').querySelectorAll('.item').forEach(b=>{const y=mine.includes(b.dataset.id);b.setAttribute('aria-pressed',y);b.querySelector('i').textContent=y?'✓':'+'});

  $('count').textContent=n+'/'+max();$('empty').hidden=n>0;
  $('badge').textContent=Number(params.get('count'))||0;$('qn').textContent=st.qty;
  $('bar').hidden=view==='store'&&!mine.length;
  $('qty').hidden=view!=='design';$('barText').hidden=view==='design';
  $('barText').textContent='اخترت '+mine.length;
  for(const b of $('sizes').querySelectorAll('.opt'))b.disabled=!PRICES[st.shape][b.dataset.id];
  $('act').disabled=view==='design'&&!PRICES[st.shape][st.size];
  $('act').textContent=view==='store'?'اختر الشكل':'أضف للسلة · '+sar(cost(st));
  if(dirty){dirty=false;remake()}
}
let storeY=0;addEventListener('scroll',()=>{if(view==='store')storeY=scrollY},{passive:true});
const tab=t=>{$('toast').hidden=true;document.querySelectorAll('#tabs button').forEach(b=>b.setAttribute('aria-selected',b.dataset.t===t));for(const k of['fruit','size','top','shape'])$('t-'+k).hidden=k!==t;if(innerWidth<860&&scrollY)scrollTo(0,0)};

let occasion='';
function nav2(v){
  const y=storeY;view=v;$('toast').hidden=true;
  $('v-store').hidden=v!=='store';$('v-design').hidden=v!=='design';
  $('back').textContent=v==='design'?'الباقات':'المتجر';
  if(v==='design'){tab('fruit');remake()}
  scrollTo(0,v==='store'?y:0);sync();
}
const on=(box,sel,fn)=>$(box).addEventListener('click',e=>{const b=e.target.closest(sel);if(b&&$(box).contains(b))fn(b)});
const setShape=i=>{st.shape=i;st.ph=0;if(st.auto)useMix()};
const blank=()=>{st={shape:'layers',size:'m',sel:[],top:'none',seed:1,qty:1,auto:true,edit:null,ph:0,card:''}};
$('go1').onclick=()=>$('secGoods').scrollIntoView({behavior:calm?'auto':'smooth'});
// الضغط على باقة يفتح نفس الباقة اللي في صورتها دايماً
on('goods','.good',b=>{const had=!st.auto&&st.sel.length&&st.edit===null;if(had)keep();blank();setShape(b.dataset.id);orig();if(occasion==='ملكة'&&st.top==='none')st.top='rings';nav2('design');if(had)toast('فتحنا لك باقة جديدة','ارجع لتصميمي',undo)});
on('items','.item',b=>{const i=b.dataset.id;if(st.edit!==null)blank();if(st.auto){st.sel=[];st.auto=false}
  if(st.sel.includes(i)){st.sel=st.sel.filter(x=>x!==i);if(!st.sel.length)st.auto=true}
  else{if(st.sel.length>=max()&&!grow())return;st.sel=[...st.sel,i]}sync()});
// إذا امتلى الحجم نكبّره مع خيار التراجع
function grow(){const g=SIZES.find(z=>z.max>st.sel.length);if(!g){toast(`أكبر باقة تاخذ ${max()} أصناف. شيل صنف وأضف غيره.`);return false}st.size=g.id;toast(`كبّرناها للحجم ال${g.n} عشان تكفي أصنافك`,'تراجع',undo);return true}
on('shapes','.opt',b=>{keep();setShape(b.dataset.id);if(st.auto)orig();remake();sync()});
on('mixes','.opt',b=>{keep();st.ph=+b.dataset.p;orig();remake();sync()});
on('sizes','.opt',b=>{const s=SIZES.find(x=>x.id===b.dataset.id);$('toast').hidden=true;if(st.size===s.id)return;keep();const more=st.sel.length-s.max;st.size=s.id;
  if(more>0){const cutd=st.sel.slice(s.max);st.sel=st.sel.slice(0,s.max);st.auto=false;toast(`ال${s.n} ياخذ ${s.max} أصناف. شلنا: ${names(cutd)}`,'تراجع',undo)}remake();sync()});
$('card').addEventListener('input',e=>{st.card=e.target.value;dirty=true;sync()});
on('tops','.opt',b=>{if(st.top===b.dataset.id)return;keep();st.top=b.dataset.id;tTop=performance.now();remake();sync();if(st.top==='card')$('card').focus({preventScroll:true})});
// الفاكهة تطير لمكانها، وتقول كلمتها أول مرة
const said=new Set();let sayT;
function hello(b,i){if(!calm){const a=b.querySelector('canvas'),r=a.getBoundingClientRect(),g=sg.getBoundingClientRect(),e=mk(120,120);e.className='fly';icon1(e,i);e.style.left=r.left+'px';e.style.top=r.top+'px';document.body.append(e);const dx=g.left+g.width/2-r.left-29,dy=g.top+g.height*.55-r.top-29;
    e.animate([{transform:'none'},{transform:`translate(${dx*.4}px,${Math.min(dy,-120)*.75}px) scale(1.35) rotate(-20deg)`,offset:.45},{transform:`translate(${dx}px,${dy}px) scale(.5) rotate(25deg)`,opacity:.9}],{duration:520,easing:'cubic-bezier(.4,0,.5,1)'}).onfinish=()=>e.remove()}
  if(LINES[i]&&!said.has(i)){said.add(i);const s=$('say1');s.textContent=`${byId[i].n}: «${LINES[i]}»`;s.hidden=false;clearTimeout(sayT);sayT=setTimeout(()=>s.hidden=true,2200)}}
on('fruits','.opt',b=>{const i=b.dataset.id;
  if(st.sel.includes(i)){keep();st.sel=st.sel.filter(x=>x!==i)}
  else{if(st.sel.length>=max()&&st.size===SIZES[SIZES.length-1].id)return grow();keep();if(st.sel.length>=max())grow();st.sel=[...st.sel,i];hello(b,i)}
  st.auto=false;remake();sync()});
$('clear').onclick=()=>{if(!st.sel.length)return;keep();st.sel=[];st.auto=false;remake();sync();toast('انمسحت الفواكه','تراجع',undo)};
$('undo').onclick=undo;$('orig').onclick=()=>{keep();orig();remake();sync();toast('رجعت الباقة الأصلية','تراجع',undo)};
const shuffle=a=>{for(let i=a.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[a[i],a[j]]=[a[j],a[i]]}return a};
$('mix').onclick=()=>{if(st.sel.length<2)return;keep();const b=st.sel.join();for(let i=0;i<6&&st.sel.join()===b;i++)st.sel=shuffle([...st.sel]);st.auto=false;st.seed++;remake();sync()};
on('combos','.combo',b=>{const c=COMBOS[b.dataset.i];keep();st.sel=c.l.slice(0,SIZES[SIZES.length-1].max);if(st.sel.length>max())st.size=sizeDef(st.sel.length);st.top=c.top||(st.top==='rings'?'none':st.top);st.seed=1;st.auto=false;tTop=performance.now();remake();sync();const s=$('say1');s.textContent=c.n;s.hidden=false;clearTimeout(sayT);sayT=setTimeout(()=>s.hidden=true,2000)});
on('tabs','button',b=>tab(b.dataset.t));
$('tabs').addEventListener('keydown',e=>{const d={ArrowLeft:1,ArrowRight:-1}[e.key];if(d){const l=[...$('tabs').children],n=l[(l.indexOf(document.activeElement)+d+l.length)%l.length];n.focus();tab(n.dataset.t)}});
$('qty').onclick=e=>{const d=+e.target.dataset.d;if(d){st.qty=Math.min(99,Math.max(1,st.qty+d));sync()}};
on('askShapes','.opt',b=>{$('ask').close();st.shape=b.dataset.id;st.ph=0;nav2('design')});$('askX').onclick=()=>$('ask').close();

$('back').onclick=()=>view==='design'?nav2('store'):send('close');
document.querySelector('.logo').onclick=e=>{e.preventDefault();nav2('store')};
$('basket').onclick=()=>send('cart');
document.addEventListener('keydown', e=>{
  if(e.key==='Escape'&&!$('ask').open)$('back').click();
});
const pills=document.querySelectorAll('.pills button');
pills.forEach(b=>b.onclick=()=>{
  occasion=occasion===b.dataset.v?'':b.dataset.v;
  pills.forEach(el=>el.setAttribute('aria-pressed',el.dataset.v===occasion));
});
$('act').onclick=()=>{
  if(view==='store')return $('ask').showModal();
  if(!st.sel.length){tab('fruit');return toast('أضف فاكهة وحدة على الأقل')}
  if(st.top==='card'&&!st.card.trim()){tab('top');$('card').focus();return toast('اكتب عبارة الكرت')}
  if(!PRICES[st.shape][st.size])return toast('اختر حجمًا متاحًا');
  $('act').disabled=true;
  send('add',{quantity:st.qty, bouquet:{shape:st.shape,size:st.size,fruits:st.sel,top:st.top,
      card:st.top==='card'?st.card.trim():null,occasion:occasion||null}});
};
nav2('store');
loadArtwork();
}
{ // السلايدر: أوراق الهوية تتطاير فوق الشرائح
const SPRIG='M 48.2 54.1 C 48.0 54.6 47.8 55.2 47.5 55.8 C 47.5 56.0 47.4 56.2 47.3 56.4 C 47.2 56.7 47.2 56.9 47.1 57.2 C 46.9 57.9 46.7 58.6 46.4 59.3 C 45.3 63.1 44.1 66.8 42.4 70.3 C 42.0 71.1 41.6 71.9 41.2 72.7 C 41.1 73.0 40.9 73.4 40.7 73.7 C 40.5 74.1 40.4 74.4 40.2 74.7 C 39.6 75.0 39.4 75.4 39.6 76.1 C 39.4 76.6 39.2 77.2 39.0 77.7 C 38.1 78.3 38.0 79.3 37.6 80.2 C 37.3 80.7 37.0 81.3 36.7 81.8 C 35.9 82.4 35.0 83.0 34.2 83.5 C 34.1 83.6 34.1 83.7 34.0 83.8 C 33.7 84.0 33.4 84.2 33.2 84.4 C 31.0 85.5 28.9 85.1 27.1 83.7 C 25.8 82.8 25.8 81.2 25.4 79.9 C 25.4 79.7 25.4 79.5 25.5 79.3 C 26.1 75.8 26.6 72.2 27.4 68.6 C 28.1 65.6 29.1 62.5 30.0 59.5 C 30.2 59.0 30.4 58.6 30.6 58.1 C 31.8 55.0 33.0 52.0 34.1 48.9 C 35.1 46.1 36.0 43.4 37.0 40.2 C 36.5 40.6 36.2 40.7 36.0 41.0 C 34.5 42.9 33.3 45.0 31.7 46.8 C 29.5 49.2 27.0 51.4 24.7 53.6 C 23.1 55.2 21.5 56.8 19.6 58.0 C 17.2 59.5 15.0 61.5 12.2 62.4 C 10.9 62.9 9.5 63.0 8.0 62.6 C 5.1 61.8 3.5 59.5 3.9 56.0 C 4.3 52.5 5.8 49.4 8.0 46.6 C 9.7 44.4 11.6 42.4 13.5 40.3 C 14.8 38.8 16.1 37.3 17.4 35.8 C 20.1 33.0 22.8 30.3 25.3 27.4 C 26.8 25.8 28.0 24.0 29.4 22.4 C 30.6 21.1 31.9 19.9 33.1 18.7 C 35.1 16.7 37.3 14.8 39.0 12.6 C 40.9 10.1 43.1 8.0 45.5 6.0 C 46.0 5.5 46.9 5.3 47.5 5.3 C 48.6 5.4 49.6 5.8 50.6 6.2 C 51.6 6.6 52.5 6.8 53.6 7.0 C 54.7 7.1 55.7 8.0 56.6 8.7 C 59.8 11.2 62.1 14.5 64.4 17.7 C 67.4 21.8 70.5 25.8 73.6 29.8 C 75.1 31.6 76.8 33.2 78.2 35.0 C 80.5 38.0 82.7 41.0 84.8 44.1 C 87.5 48.0 89.9 52.1 91.7 56.6 C 92.1 57.8 92.7 59.1 92.6 60.3 C 92.6 61.9 92.3 63.5 91.2 64.9 C 90.4 65.9 89.3 66.0 88.2 66.3 C 86.6 66.8 84.9 66.5 83.5 65.8 C 82.3 65.2 81.3 64.1 80.4 63.0 C 78.3 60.6 76.0 58.3 74.8 55.3 C 73.0 51.2 70.2 47.7 67.8 44.0 C 66.9 42.6 65.8 41.3 64.7 39.9 C 64.6 39.9 64.4 39.9 64.3 40.0 C 64.2 40.4 64.0 40.9 64.1 41.3 C 64.7 45.3 65.4 49.4 65.9 53.4 C 66.5 57.3 67.0 61.2 67.3 65.2 C 67.5 67.1 67.3 69.0 67.3 70.9 C 67.3 72.0 67.4 73.1 67.3 74.2 C 67.1 77.4 66.3 80.4 65.4 83.5 C 65.2 84.1 64.8 85.0 63.7 84.9 C 63.4 84.9 63.0 85.2 62.7 85.4 C 60.4 87.1 58.0 86.5 55.7 85.4 C 53.3 84.3 52.6 82.0 52.2 79.8 C 50.9 72.5 49.1 65.3 49.4 57.7 C 49.5 56.2 49.3 54.6 49.2 53.1 C 49.5 52.3 49.4 51.6 48.9 50.9 C 48.7 52.0 47.4 52.8 48.2 54.1', LEAF='M66 0C20 48-6 104 1 158c6 46 44 86 104 112 40-46 38-100 22-152C115 78 92 36 66 0Z';
const C=['#8ec04f','#d8531e','#d5a037','#367c3c','#e7b330','#8ec04f'];
const leaf=(i,left,big)=>{const s=i%3===2,w=(s?13+i%4*3:20+i*7%19)*big,T=10+i*5%8,d=3+i%4*.7;
  return `<i style="left:${left}%;--t:${(i*37)%80}%;animation-duration:${T/big}s;animation-delay:-${(i*2.7)%T}s"><svg width="${w}" viewBox="${s?'0 0 135 272':'0 0 96 90'}" style="animation-duration:${d}s;animation-delay:-${i*.6}s"><path fill="${C[i%6]}" d="${s?LEAF:SPRIG}"/></svg></i>`};
document.getElementById('leaves').innerHTML=Array.from({length:14},(_,i)=>leaf(i,(i*61+4)%97,1)).join('');
document.getElementById('leaves2').innerHTML=[2,13,27].map((x,i)=>leaf(i+1,x,1.5)).join('');
const tr=document.getElementById('track'),S=[...tr.children],nav=document.getElementById('nav');
nav.innerHTML=S.map((_,i)=>`<button type="button" aria-label="الشريحة ${i+1}"><b></b></button>`).join('')+'<button type="button" id="play"></button>';
const play=document.getElementById('play'),dots=[...nav.children].slice(0,S.length);
let at=0,on=!matchMedia('(prefers-reduced-motion:reduce)').matches,next=Date.now()+5500;
const go=i=>{if(!tr.clientWidth)return;at=(i+S.length)%S.length;tr.scrollTo({left:S[at].offsetLeft,behavior:'smooth'});next=Date.now()+5500};
const icon=()=>{play.setAttribute('aria-label',on?'إيقاف الحركة':'تشغيل الحركة');play.innerHTML=on?'<svg viewBox="0 0 20 20"><path d="M4 3h4v14H4zM12 3h4v14h-4z"/></svg>':'<svg viewBox="0 0 20 20"><path d="M5 2l12 8-12 8z"/></svg>';document.getElementById('hero').style.setProperty('--run',on?'running':'paused')};
const mark=()=>{at=S.reduce((b,s,i)=>Math.abs(s.offsetLeft-tr.scrollLeft)<Math.abs(S[b].offsetLeft-tr.scrollLeft)?i:b,0);dots.forEach((d,i)=>d.setAttribute('aria-current',i===at));document.getElementById('hero').style.backgroundColor=S[at].dataset.c};
tr.addEventListener('scroll',mark,{passive:true});tr.addEventListener('pointerdown',()=>next=Date.now()+9000);
tr.addEventListener('keydown',e=>{if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();go(at+(e.key==='ArrowLeft'?1:-1))}});
dots.forEach((d,i)=>d.onclick=()=>go(i));play.onclick=()=>{on=!on;next=Date.now()+1500;icon()};
setInterval(()=>{if(on&&!document.hidden&&!document.getElementById("v-store").hidden&&Date.now()>next)go(at+1)},400);icon();mark();
}
