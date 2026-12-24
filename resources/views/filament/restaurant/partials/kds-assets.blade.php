<style>
[x-cloak]{display:none!important}
.kds-bar{display:flex;flex-wrap:wrap;align-items:center;gap:5px;min-height:56px;padding:8px 12px;border-bottom:1px solid var(--color-line,#e2eee7);background:#fff}
.kds-brand{display:inline-flex;align-items:center;gap:8px;font-weight:800;color:inherit;text-decoration:none;flex:none}
.kds-brand-name{font-size:15px;white-space:nowrap}
.kds-back{font-size:13px;color:var(--color-ink-soft,#56685e);text-decoration:none;white-space:nowrap;flex:none;margin-inline-end:4px}
.kds-back:hover{color:var(--em,#0f8a52)}
.kds-bar-r{display:inline-flex;align-items:center;gap:8px;margin-inline-start:auto;flex:none}
.kds-badge{position:absolute;top:-4px;inset-inline-end:-4px;min-width:18px;height:18px;display:grid;place-items:center;border-radius:999px;background:#dc2626;color:#fff;font-size:11px;font-weight:700;padding:0 4px}
.kds-avatar{display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:var(--color-primary-soft,#e3f4ea);color:var(--em,#0f8a52);font-weight:800;font-size:13px;flex:none}
button.kds-avatar{border:0;cursor:pointer;font-family:inherit}
[x-cloak]{display:none!important}
.kds-account{position:relative;flex:none}
.kds-account-menu{position:absolute;inset-inline-end:0;top:46px;z-index:50;width:224px;background:#fff;border:1px solid var(--color-line,#e2eee7);border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.16);padding:8px}
.kds-account-who{padding:8px 10px;border-bottom:1px solid var(--color-line,#e2eee7);margin-bottom:4px}
.kds-account-name{font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.kds-account-email{font-size:12px;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.kds-account-logout{display:flex;align-items:center;gap:8px;width:100%;padding:9px 10px;border:0;background:transparent;border-radius:8px;cursor:pointer;font-weight:600;color:inherit;text-align:start}
.kds-account-logout:hover{background:var(--color-primary-soft,#e3f4ea)}
.kds-root.kds-dark .kds-account-menu{background:#1b2742;border-color:#2a3550;color:#e5edff}
.kds-root.kds-dark .kds-account-who{border-color:#2a3550}
.kds-root.kds-dark .kds-account-email{color:#94a3b8}
.kds-root.kds-dark .kds-account-logout:hover{background:#2a3550}
.kds-body{flex:1;min-height:0;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:16px}
.kds-root .input{min-height:40px;border:1px solid var(--color-line,#e2eee7);border-radius:10px;padding:0 10px;background:#fff;color:inherit}
/* Size the station / sort selects to their content so "All stations" and "Priority first" aren't cut off. */
.kds-bar .input{width:auto;flex:0 0 auto;min-width:fit-content;max-width:220px}
.kds-bar .kds-search{flex:1 1 130px;min-width:110px;max-width:280px}
.kds-bar .kds-live{flex:none;white-space:nowrap}
.kds-bar .kds-iconbtn{min-width:40px;min-height:40px;font-size:16px}
@media(max-width:1200px){.kds-brand-name{display:none}}
.kds-root select.input{appearance:none;-webkit-appearance:none;padding-right:30px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2356685e' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 9px center;background-size:16px}
.kds-root.kds-dark select.input{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%239fb0d0' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E")}
.kds-iconbtn{position:relative;min-width:44px;min-height:44px;display:grid;place-items:center;border:1px solid var(--color-line,#e2eee7);border-radius:10px;background:#fff;font-size:18px;cursor:pointer}
.kds-iconbtn[aria-pressed=true]{background:var(--em,#0f8a52);color:#fff;border-color:transparent}
.kds-live{display:inline-flex;align-items:center;gap:8px;font-size:13px;color:var(--color-ink-soft,#56685e)}
.kds-live .kds-dot{width:10px;height:10px;border-radius:50%;background:#0f8a52;box-shadow:0 0 0 3px #0f8a5222}
.kds-live.is-down .kds-dot{background:#f59e0b;box-shadow:0 0 0 3px #f59e0b22}
.kds-banner{background:#fff7e6;border:1px solid #f2a51655;color:#7a4a00;border-radius:10px;padding:10px 14px;font-weight:600;cursor:pointer}
.kds-tabs{display:flex;flex-wrap:wrap;gap:6px;border-bottom:1px solid var(--color-line,#e2eee7)}
.kds-tab{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:8px 14px;border:0;background:transparent;border-bottom:3px solid transparent;cursor:pointer;font-weight:600;color:var(--color-ink-soft,#56685e)}
.kds-tab.is-active{color:var(--color-ink,#0d2318);border-bottom-color:var(--em,#0f8a52)}
.kds-tab .kds-dot{width:9px;height:9px;border-radius:50%}
.kds-count{font-variant-numeric:tabular-nums;background:#0d23180d;border-radius:999px;padding:1px 8px;font-size:12px}
.kds-stale{font-size:13px;color:var(--color-ink-soft,#56685e)}
.kds-link{color:var(--em,#0f8a52);font-weight:700;background:none;border:0;cursor:pointer;text-decoration:underline}
.kds-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;align-items:start}
.kds-card{position:relative;background:#fff;border:1px solid var(--color-line,#e2eee7);border-top:4px solid var(--st);border-radius:12px;padding:14px;display:grid;gap:10px;align-content:start}
.kds-pulse{animation:kds-pulse 2s ease}
@keyframes kds-pulse{0%,100%{box-shadow:0 0 0 0 transparent}15%{box-shadow:0 0 0 4px color-mix(in srgb,var(--st) 45%,transparent)}}
.kds-card-h{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}
.kds-no{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.kds-num{font-size:28px;font-weight:800;line-height:1}
.kds-type{display:inline-flex;align-items:center;gap:4px;font-size:12px;font-weight:700;color:var(--tc);background:color-mix(in srgb,var(--tc) 14%,#fff);border-radius:999px;padding:3px 9px}
.kds-timer{text-align:right;border:1px solid var(--color-line,#e2eee7);border-radius:10px;padding:4px 10px;min-width:84px}
.kds-timer.is-late{background:#fee2e2;border-color:#dc262655;color:#b91c1c}
.kds-elapsed{display:block;font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:var(--color-ink-soft,#56685e)}
.kds-timer.is-late .kds-elapsed{color:#b91c1c}
.kds-clock{font-size:20px;font-weight:800;font-variant-numeric:tabular-nums}
.kds-meta{display:flex;align-items:center;gap:10px;flex-wrap:wrap;color:var(--color-ink,#0d2318)}
.kds-cust{display:inline-flex;align-items:center;gap:6px;font-weight:600}
.kds-chip{background:#0d23180d;border-radius:8px;padding:2px 8px;font-weight:700;font-size:13px}
.kds-badges{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.kds-state{font-size:12px;font-weight:700;color:#fff;background:var(--st);border-radius:999px;padding:3px 10px}
.kds-prep{font-size:13px;color:var(--color-ink-soft,#56685e)}
.kds-items{display:grid;gap:8px;margin:0;padding:0;list-style:none}
.kds-item{display:flex;align-items:flex-start;gap:10px;border-bottom:1px solid var(--color-line,#e2eee7);padding-bottom:8px}
.kds-item:last-child{border-bottom:0;padding-bottom:0}
.kds-item.is-done{opacity:.55}
.kds-item.is-done .kds-item-name{text-decoration:line-through}
.kds-qty{flex:none;width:30px;height:30px;display:grid;place-items:center;border:1.5px solid var(--color-line,#e2eee7);border-radius:8px;font-weight:800}
.kds-item-body{flex:1;min-width:0}
.kds-item-name{font-size:16px;font-weight:700}
.kds-mod{font-size:13px;color:var(--color-ink-soft,#56685e)}
.kds-station{display:inline-block;margin-top:2px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--color-ink-soft,#56685e);background:#0d23180d;border-radius:6px;padding:1px 7px}
.kds-station.is-none{color:#b45309;background:#f2a51622}
.kds-note{font-size:13px;background:#fff7e6;border:1px solid #f2a51655;color:#7a4a00;border-radius:8px;padding:4px 8px;margin-top:4px;display:inline-block}
.kds-item-act{display:flex;flex-direction:column;align-items:flex-end;gap:6px}
.kds-ichip{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;border-radius:999px;padding:2px 8px}
.kds-ichip-new{background:#2563eb18;color:#1d4ed8}.kds-ichip-preparing{background:#7c3aed18;color:#6d28d9}.kds-ichip-ready{background:#0f8a5218;color:#0a6a3e}
.kds-ibtn{min-height:36px;min-width:60px;padding:6px 12px;border-radius:8px;border:1px solid var(--color-line,#e2eee7);background:#fff;font-weight:700;cursor:pointer}
.kds-ibtn.is-primary{background:var(--em,#0f8a52);color:#fff;border-color:transparent}
.kds-ibtn.is-done{background:#0f8a5218;color:#0a6a3e;border-color:transparent}
.kds-ibtn[disabled]{opacity:.5;pointer-events:none}
.kds-foot{display:grid;gap:8px}
.kds-ref{font-size:12px;color:var(--color-ink-soft,#56685e)}
.kds-action{min-height:48px;width:100%;border-radius:10px;border:1px solid var(--color-line,#e2eee7);background:#fff;font-weight:800;cursor:pointer}
.kds-action.is-primary{background:var(--em,#0f8a52);color:#fff;border-color:transparent}
.kds-action.is-recall{background:#fff;color:#64748b}
.kds-action[disabled]{opacity:.5;pointer-events:none}
.kds-empty{color:var(--color-ink-soft,#56685e);grid-column:1/-1;padding:40px 0;text-align:center}
.kds-root.kds-dark{background:#0b1220;color:#e5edff}
.kds-root.kds-dark .kds-bar{background:#0f1830;border-color:#2a3550}
.kds-root.kds-dark .kds-back{color:#9fb0d0}
.kds-root.kds-dark .kds-avatar{background:#1b2742;color:#e5edff}
.kds-root.kds-dark .kds-card{background:#131c31;border-color:#2a3550;color:#e5edff}
.kds-root.kds-dark .kds-num,.kds-root.kds-dark .kds-item-name{color:#fff}
.kds-root.kds-dark .input,.kds-root.kds-dark .kds-iconbtn{background:#1b2742;color:#e5edff;border-color:#2a3550}
.kds-root.kds-dark .kds-qty{border-color:#2a3550}
.kds-root.kds-dark .kds-chip,.kds-root.kds-dark .kds-count{background:#ffffff14}
.kds-root.kds-dark .kds-prep,.kds-root.kds-dark .kds-mod,.kds-root.kds-dark .kds-ref,.kds-root.kds-dark .kds-live{color:#9fb0d0}
.kds-root.kds-dark .kds-ibtn,.kds-root.kds-dark .kds-action{background:#1b2742;color:#e5edff;border-color:#2a3550}
.kds-root.kds-dark .kds-ibtn.is-primary,.kds-root.kds-dark .kds-action.is-primary{background:var(--em,#0f8a52);color:#fff}
@media (max-width:640px){.kds-grid{grid-template-columns:1fr}.kds-back{display:none}}
@media (prefers-reduced-motion:reduce){.kds-pulse{animation:none}}
</style>
<script>
function kds(tz){
 return {
  dark:false, sound:true, audioReady:false, reconnecting:false,
  tz:tz||undefined, now:Date.now(), clock:'', ids:new Set(), audioCtx:null,
  init(){
   try{ this.dark = localStorage.getItem('kds.dark')==='1'; }catch(e){}
   try{ const s=localStorage.getItem('kds.sound'); this.sound = s===null?true:s==='1'; }catch(e){}
   this.tickClock();
   setInterval(()=>{ this.now=Date.now(); this.tickClock(); },1000);
   window.addEventListener('pointerdown',()=>this.unlockAudio());
   window.addEventListener('order-new',()=>{ if(this.sound) this.chime(); });
   if(window.Livewire && Livewire.hook){
    Livewire.hook('commit',({succeed,fail})=>{
     succeed(()=>{ this.reconnecting=false; this.$nextTick(()=>this.scanNew()); });
     fail(()=>{ this.reconnecting=true; });
    });
   }
   this.$nextTick(()=>this.rememberIds());
  },
  tickClock(){
   // Show the restaurant's own timezone, not the device's, so a remote screen still reads the branch clock.
   try{ this.clock=new Intl.DateTimeFormat('en-GB',{hour:'2-digit',minute:'2-digit',hour12:false,timeZone:this.tz}).format(new Date()); }
   catch(e){ const d=new Date(),p=n=>String(n).padStart(2,'0'); this.clock=p(d.getHours())+':'+p(d.getMinutes()); }
  },
  el(node){ if(!node) return 0; return Math.max(0, Math.floor((this.now - Date.parse(node.dataset.created))/1000)); },
  fmt(node){ const s=this.el(node),h=Math.floor(s/3600),m=Math.floor(s%3600/60),ss=s%60,p=n=>String(n).padStart(2,'0'); return h>0?h+':'+p(m)+':'+p(ss):p(m)+':'+p(ss); },
  isLate(node){ return !!node && this.el(node) >= (parseInt(node.dataset.late)||1e9); },
  cards(){ return Array.from(this.$root.querySelectorAll('.kds-card')); },
  rememberIds(){ this.ids = new Set(this.cards().map(c=>c.dataset.id)); },
  scanNew(){
   const cur=this.cards(), fresh=cur.filter(c=>!this.ids.has(c.dataset.id));
   if(fresh.length && this.ids.size){ fresh.forEach(c=>{ c.classList.add('kds-pulse'); setTimeout(()=>c.classList.remove('kds-pulse'),2000); }); if(this.sound) this.chime(); }
   this.rememberIds();
  },
  toggleSound(){ this.sound=!this.sound; try{localStorage.setItem('kds.sound',this.sound?'1':'0');}catch(e){} if(this.sound) this.unlockAudio(); },
  toggleDark(){ this.dark=!this.dark; try{localStorage.setItem('kds.dark',this.dark?'1':'0');}catch(e){} },
  toggleFullscreen(){
   // Browser Fullscreen API only (hides the browser's own UI); the page is already chrome-free.
   try{ if(document.fullscreenElement){ document.exitFullscreen?.(); } else { document.documentElement.requestFullscreen?.().catch(()=>{}); } }catch(e){}
  },
  unlockAudio(){ if(this.audioReady) return; try{ this.audioCtx=new (window.AudioContext||window.webkitAudioContext)(); this.audioReady=true; }catch(e){} },
  chime(){ if(!this.audioReady||!this.audioCtx) return; try{ const c=this.audioCtx,o=c.createOscillator(),g=c.createGain(); o.connect(g); g.connect(c.destination); o.type='sine'; o.frequency.value=880; g.gain.setValueAtTime(0.0001,c.currentTime); g.gain.exponentialRampToValueAtTime(0.25,c.currentTime+0.02); g.gain.exponentialRampToValueAtTime(0.0001,c.currentTime+0.4); o.start(); o.stop(c.currentTime+0.42); }catch(e){} },
 };
}
</script>
