(function(){'use strict';
// All amounts are held in pence. Stored booking fields are never normalised or rewritten.
function pence(raw){const m=String(raw??'').replace(/,/g,'').match(/\d+(?:\.\d+)?/);return m?Math.round(Number(m[0])*100):null}
const validSharers=count=>Number.isInteger(count)&&count>=1&&count<=100;
// Compare calendar dates in UTC so daylight-saving changes cannot affect the night count.
function hotelDate(value){
 const match=String(value??'').trim().match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
 if(!match)return null;
 const [,day,month,year]=match.map(Number),stamp=Date.UTC(year,month-1,day);
 const date=new Date(stamp);
 return date.getUTCDate()===day&&date.getUTCMonth()===month-1&&date.getUTCFullYear()===year?stamp:null;
}
function model(state){
 const budget=state.meta?.budget||{},savedSharers=Number(budget.carSharers),tripTravellers=Number(state.meta?.trav);
 const carSharers=validSharers(savedSharers)?savedSharers:validSharers(tripTravellers)?tripTravellers:2;
 const rows=[],seen=new Set();
 let hasCarHireBooking=false;
 function add(key,category,name,raw,split,meta='',ref='',avios=0){
  if(seen.has(key))return;
  seen.add(key);
  rows.push({category,name,amount:pence(raw),split,meta,ref,avios});
 }
 for(const h of state.meta?.hotels||[]){
  if(!h?.name)continue;
  const checkin=hotelDate(h.checkin),checkout=hotelDate(h.checkout),savedNights=Number(h.nights);
  const nights=checkin!==null&&checkout!==null?(checkout-checkin)/86400000
   : (!h.checkin||!h.checkout)&&Number.isInteger(savedNights)?savedNights:0;
  const rate=pence(h.nightly);
  const total=rate===0?0:rate!==null&&nights>0?rate*nights/100:null;
  const dates=[h.checkin,h.checkout].filter(Boolean).join(' – ');
  const breakdown=nights>0?String(nights)+(nights===1?' night':' nights')+(rate!==null?' × '+cash(rate):''):'';
  add('hotel:'+JSON.stringify([h.name.trim().toLowerCase(),h.checkin,h.checkout,h.ref]),
   'Hotels',h.name,total,2,[dates,breakdown].filter(Boolean).join(' · '),h.ref);
 }
 for(const d of state.days||[])for(const it of d.items||[]){if(!it)continue;const b=it.booking||{},mode=it.transport?.mode||it.kicker||'Transport';
 const key=it.visitGroupId||it._id||JSON.stringify([it.type,it.title,d.date,it.time,b.ref]);
 if(it.type==='move'&&mode==='Car Hire / Road Trip'){
  const hire=it.transport?.hire;
  if(hire){
   hasCarHireBooking=true;
   const costs=hire.costs||{};
   let raw=costs.total;
   if(raw===undefined||raw===''){
    const amounts=['hire','insurance','driver','extras'].map(key=>pence(costs[key])).filter(amount=>amount!==null);
    raw=amounts.length?amounts.reduce((sum,amount)=>sum+amount,0)/100:null;
   }
   add('car:'+(hire.ref||key),'Car Hire',hire.company||'Car hire',raw,carSharers,d.date,hire.ref);
  }
  continue;
 }
 const category=it.type==='move'?(mode==='Flight'?'Flights':'Transport'):['act','ticket','attraction'].includes(it.type)?'Attractions':null;
 const points=Number(String(it._avios??'').replace(/[,\s]/g,''));
 const avios=category==='Flights'&&Number.isSafeInteger(points)&&points>0?points:0;
 if(category)add(category+':'+key,category,it.title,b.price,1,d.date,b.ref,avios);
 }
 if(budget.carHireCost!==undefined&&budget.carHireCost!==null&&String(budget.carHireCost)!==''){for(let i=rows.length-1;i>=0;i--)if(rows[i].category==='Car Hire')rows.splice(i,1);add('car-override','Car Hire','Car hire override',budget.carHireCost,carSharers,'Replaces rental booking costs');}
 if(pence(budget.fuelCost)!==null)add('fuel','Car Hire','Fuel',budget.fuelCost,carSharers);
 // Allocate fractional pennies within each category so displayed rows reconcile to its subtotal.
 const categoryAmounts=new Map();
 for(const row of rows){
  const previous=categoryAmounts.get(row.category)||0;
  const amount=previous+(row.amount??0);
  row.display=Math.round(amount/row.split)-Math.round(previous/row.split);
  categoryAmounts.set(row.category,amount);
 }
 return {carSharers,rows,hasCarHireBooking,total:rows.reduce((sum,row)=>sum+row.display,0)};
}
window.BudgetCosts={model,pence};
const categories=['Hotels','Flights','Transport','Attractions','Car Hire'];
const colors=['#3d7c8b','#526b82','#526b82','#648a69','#286159'];
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cash=p=>'£'+(p/100).toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2});
function categoryIcon(category){
 const hotelIcon="<svg viewBox=\"0 0 50 50\" fill=\"currentColor\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"m4.9211 27.8364v-15.6425c0-1.0828-.8778-1.9606-1.9605-1.9606-1.0828 0-1.9606.8778-1.9606 1.9606v25.612c0 1.0828.8778 1.9606 1.9606 1.9606s1.9605-.8778 1.9605-1.9606v-3.673l40.1579-.0944v3.673c0 1.0828.8778 1.9606 1.9605 1.9606s1.9605-.8779 1.9605-1.9607v-3.673-5.1285-1.168z\"/><path d=\"m49 26.1569h-29.8042v-7.3876c0-2.1401 1.7349-3.875 3.875-3.875h18.1063c4.3205 0 7.8229 3.5024 7.8229 7.8229z\"/><circle cx=\"12.219\" cy=\"20.526\" r=\"4.787\"/></svg>";
 const icons=typeof ICO==='undefined'?{}:ICO;
 return ({Hotels:hotelIcon,Flights:icons.plane,Transport:icons.bus,Attractions:icons.ticket,'Car Hire':icons.car})[category]||'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="6" width="16" height="12" rx="3"/><path d="M8 10h8M8 14h5"/></svg>';
}
function chartData(sums){return [
 {name:'Hotels',value:sums[0],color:colors[0]},
 {name:'Flights & transport',value:sums[1]+sums[2],color:colors[1]},
 {name:'Attractions',value:sums[3],color:colors[3]},
 {name:'Car Hire',value:sums[4],color:colors[4]}
];}
function donut(groups){
 const total=groups.reduce((sum,g)=>sum+g.value,0),hasCosts=groups.length>0;let offset=0;
 const segments=groups.filter(g=>g.value>0).map(g=>{const share=g.value/total*100;
 const circle=`<circle cx="100" cy="100" r="76" fill="none" stroke="${g.color}" stroke-width="22" pathLength="100" stroke-dasharray="${share} ${100-share}" stroke-dashoffset="${-offset}" transform="rotate(-90 100 100)"><title>${esc(g.name)}: ${cash(g.value)} (${Math.round(share)}%)</title></circle>`;offset+=share;return circle;
 }).join('');
 return `<div class="bd-donut"><svg viewBox="0 0 200 200" role="img" aria-label="${total?'Cost split by category; exact amounts are listed alongside.':hasCosts?'Entered costs total £0.00':'No costs entered yet'}"><circle cx="100" cy="100" r="76" fill="none" stroke="#edf0f1" stroke-width="22"/>${segments}</svg><div class="bd-donut-label"><strong>${total?'Cost split':hasCosts?cash(0):'No costs'}</strong><span>${total?'by category':hasCosts?'total entered':'entered yet'}</span></div></div>`;
}
window.BudgetCosts.chartData=chartData;
let filter='All costs';
function render(){
 const root=document.getElementById('budget-main');
 if(!root||typeof STATE==='undefined')return;
 const m=model(STATE),readOnly=typeof SHARE_VIEW_ACTIVE!=='undefined'&&SHARE_VIEW_ACTIVE;
 const settingsOpen=root.querySelector('.bd-car-settings')?.open;
 const sums=categories.map(c=>m.rows.filter(r=>r.category===c).reduce((s,r)=>s+r.display,0));
 const pricedRows=m.rows.filter(r=>r.amount!==null&&(r.category!=='Attractions'||r.amount>0));
 const shownRows=m.rows.filter(r=>r.avios||(r.amount!==null&&(r.category!=='Attractions'||r.amount>0)));
 const visibleCategories=categories.filter(category=>shownRows.some(r=>r.category===category));
 const pricedCategories=categories.filter(category=>pricedRows.some(r=>r.category===category));
 if(filter!=='All costs'&&!visibleCategories.includes(filter))filter='All costs';
 const panels=visibleCategories.filter(category=>filter==='All costs'||filter===category);
 const sharedCarCosts=m.hasCarHireBooking||visibleCategories.includes('Car Hire');
 const chartCategories=new Set(pricedCategories.map(category=>category==='Flights'||category==='Transport'?'Flights & transport':category));
 const groups=chartData(sums).filter(group=>chartCategories.has(group.name)),dayCount=(STATE.days||[]).length;
 root.innerHTML=`<section class="bd-overview" aria-label="Budget overview">
 <div class="bd-quick-totals"><div class="bd-kicker">Per-person budget</div><div class="bd-main-total">${cash(m.total)}</div><div class="bd-caption">${pricedRows.length} priced entries</div>
 <div class="bd-secondary-totals"><div><span>Daily per person</span><strong>${dayCount?cash(m.total/dayCount):'—'}</strong></div></div></div>
 <div class="bd-chart-area">${donut(groups)}<div class="bd-legend"><div class="bd-kicker">Where the money goes · per person</div>
 ${groups.map(g=>`<div class="bd-legend-row"><span class="bd-dot" style="background:${g.color}"></span><span class="bd-legend-name">${g.name}</span><span class="bd-legend-pct">${m.total?Math.round(g.value/m.total*100):0}%</span><strong>${cash(g.value)}</strong></div>`).join('')}
 <div class="bd-legend-total"><span>Total</span><strong>${cash(m.total)}</strong></div></div></div></section>
 ${panels.length?`<div class="bd-filters" role="group" aria-label="Cost categories">${['All costs',...visibleCategories].map(c=>`<button data-category="${c}" style="--pill-color:${c==='All costs'?'#555':colors[categories.indexOf(c)]}" aria-pressed="${filter===c}"><span class="bd-filter-icon">${categoryIcon(c)}</span>${c}</button>`).join('')}</div>
 <div class="bv-breakdown"><div class="bv-breakdown-title">Itemised costs · per person</div><div class="bv-grid">${panels.map(c=>{
  const i=categories.indexOf(c),rows=shownRows.filter(r=>r.category===c);
  const split=rows[0].split;
  const isShared=c==='Hotels'||c==='Car Hire';
  const cashTotal=rows.reduce((total,row)=>total+(row.amount??0),0);
  const aviosTotal=rows.reduce((total,row)=>total+row.avios,0);
  const hasCash=rows.some(row=>row.amount!==null);
  const costBasis=isShared?(split===1?'Paid by 1 person':'Shared across '+split+' people'):'Individual costs';
  const cashSummary=hasCash?cash(cashTotal)+(isShared?' total':' per person'):'';
  const aviosSummary=aviosTotal?aviosTotal.toLocaleString('en-GB')+' Avios':'';
  const summary=[cashSummary,aviosSummary].filter(Boolean).join(' · ');
  return `<section class="bv-panel" data-cost-panel="${c}" style="--accent:${colors[i]}"><div class="bv-panel-head"><span class="bv-panel-title"><span class="bd-section-icon">${categoryIcon(c)}</span>${c}<span class="bv-panel-subcount">${rows.length} entries</span></span><span class="bv-panel-total">${rows.some(r=>r.amount!==null)?cash(sums[i]):'Avios recorded'}</span></div>${summary?`<div class="bd-section-summary"><span>${costBasis}</span><strong>${summary}</strong></div>`:''}${rows.map(r=>`<div class="bv-row"><div class="bv-row-info"><div class="bv-row-name">${esc(r.name)}</div><div class="bv-row-meta">${esc(r.meta)}${r.ref?' · Ref: '+esc(r.ref):''}</div><span class="bd-basis">${c==='Hotels'?'Shared · total stay':c==='Car Hire'?'Shared total':'Per person'}</span>${r.amount!==null?`<span class="bv-row-sub">Entered: ${cash(r.amount)}${r.split>1?' ÷ '+r.split:''}</span>`:''}</div><div class="bv-row-right">${r.amount!==null?`<div class="bv-row-cost">${cash(r.display)}</div><div class="bv-row-sub">per person</div>`:''}${r.avios?`<div class="bd-avios">${r.avios.toLocaleString('en-GB')} Avios</div>`:''}</div></div>`).join('')}</section>`
 }).join('')}</div></div><div class="bv-footer">Hotel totals use the nightly rate and number of nights, split between two people.${sharedCarCosts?' Car hire and fuel are split between '+m.carSharers+' '+(m.carSharers===1?'person':'people')+'.':''} Flights, attractions and other transport are entered per person. Missing prices are excluded. </div>`:''}`;
 if(!readOnly&&m.hasCarHireBooking){
  const carPanel=root.querySelector('.bv-panel[data-cost-panel="Car Hire"]');
  if(carPanel||!visibleCategories.includes('Car Hire')){
   const fields=document.createElement('div');
   fields.className=carPanel?'bd-car-inputs':'bd-car-inputs bd-car-inputs-standalone';
   fields.innerHTML=`<details class="bd-car-settings"${settingsOpen?' open':''}>
    <summary title="Car hire settings" aria-label="Car hire settings"><span>Car hire settings</span><span aria-hidden="true">⚙</span></summary>
    <label>People sharing car hire and fuel <input type="number" min="1" max="100" step="1" data-cost="carSharers" value="${m.carSharers}"></label>
    <div class="bd-car-fields">`+
   [['carHireCost','Rental override · shared total','Leave blank to use car hire bookings.'],['fuelCost','Fuel · shared total','Added once to the shared total.']].map(([key,label,help])=>`
    <label class="bd-car-field"><span class="bd-car-field-label">${label}</span><span class="bd-money-input"><span>£</span>
    <input type="number" min="0" step="0.01" data-cost="${key}" value="${esc(STATE.meta?.budget?.[key]??'')}" placeholder="0.00"></span><span class="bd-car-help">${help}</span></label>`).join('')+'</div></details>';
   (carPanel||root).appendChild(fields);
   fields.querySelectorAll('input').forEach(input=>input.onchange=()=>{
    const key=input.dataset.cost,value=Number(input.value);
    if(key==='carSharers'&&!validSharers(value)){input.value=m.carSharers;return;}
    if(!Number.isFinite(value)||value<0)return;
    STATE.meta.budget=STATE.meta.budget||{};
    if(input.value==='')delete STATE.meta.budget[key];else STATE.meta.budget[key]=value;
    scheduleSave();
    render();
   });
  }
 }
 root.querySelectorAll('[data-category]').forEach(b=>b.onclick=()=>{filter=b.dataset.category;render()});
}
function install(){if(typeof window.renderBudgetView!=='function'){setTimeout(install,50);return;}window.renderBudgetView=render;if(document.getElementById('budget-main')?.children.length)render();}
const style=document.createElement('style');style.textContent=`
#view-budget,#budget-main{background:#e9e9e9}
#budget-main{--ink:#17252b;--muted:#75858d;--line:#e8ecee;--teal:#3d7c8b;padding:22px 24px 28px;box-sizing:border-box}
#budget-main *,#budget-main *:before,#budget-main *:after{box-sizing:border-box}
#budget-main .bd-overview{display:grid;grid-template-columns:minmax(230px,.8fr) minmax(390px,1.5fr);gap:22px;align-items:center;background:#fff;border:1px solid #e1e6e8;border-radius:14px;padding:18px 22px;box-shadow:none}
#budget-main .bd-kicker{font-size:9px;font-weight:800;letter-spacing:.065em;text-transform:uppercase;color:#71828b;line-height:1.5}
#budget-main .bd-main-total{font-size:32px;font-weight:800;line-height:1.15;letter-spacing:-.035em;color:var(--teal);margin:7px 0}
#budget-main .bd-caption{font-size:10.5px;color:#809099;line-height:1.4}
#budget-main .bd-secondary-totals{display:flex;gap:24px;margin-top:18px;padding-top:14px;border-top:1px solid var(--line)}
#budget-main .bd-secondary-totals>div{display:flex;flex-direction:column;gap:5px}
#budget-main .bd-secondary-totals span{font-size:9px;color:#7e8e96;line-height:1.3}
#budget-main .bd-secondary-totals strong{font-size:14px;color:#344b55}
#budget-main .bd-chart-area{display:grid;grid-template-columns:170px minmax(0,1fr);gap:20px;align-items:center;border-left:1px solid var(--line);padding-left:22px}
#budget-main .bd-donut{position:relative;width:170px;max-width:100%;aspect-ratio:1}
#budget-main .bd-donut svg{display:block;width:100%;height:100%}
#budget-main .bd-donut-label{position:absolute;inset:0;display:flex;flex-direction:column;gap:5px;align-items:center;justify-content:center;pointer-events:none}
#budget-main .bd-donut-label strong{font-size:13px;color:#344b55}
#budget-main .bd-donut-label span{font-size:9px;color:#8a98a0}
#budget-main .bd-legend{min-width:0}
#budget-main .bd-legend-row{display:grid;grid-template-columns:8px minmax(0,1fr) 30px auto;gap:8px;align-items:center;min-height:32px;border-bottom:1px solid #f0f2f3;font-size:11px}
#budget-main .bd-dot{display:inline-block;width:7px;height:7px;border-radius:50%}
#budget-main .bd-legend-name{color:#526772;font-weight:600}
#budget-main .bd-legend-pct{font-size:9px;color:#86959c;text-align:right;font-variant-numeric:tabular-nums}
#budget-main .bd-legend-row strong{color:#344b55;text-align:right;white-space:nowrap;font-size:11px;font-variant-numeric:tabular-nums}
#budget-main .bd-legend-total{display:flex;justify-content:space-between;gap:8px;margin-top:9px;font-size:11px;font-weight:800;color:#344b55}
#budget-main .bd-filters{display:flex;gap:8px;flex-wrap:wrap;padding:20px 0 17px}
#budget-main .bd-filters button{display:inline-flex;align-items:center;gap:7px;min-height:40px;padding:7px 13px 7px 9px;border:1px solid var(--pill-color);border-radius:999px;background:#fff;color:var(--pill-color);font-family:inherit;font-size:11px;font-weight:700;line-height:1.2;cursor:pointer}
#budget-main .bd-filters button[aria-pressed=true]{background:var(--pill-color);color:#fff}
#budget-main .bd-filter-icon{display:flex;align-items:center;justify-content:center;width:25px;height:25px;border-radius:50%;background:#edf1f2}
#budget-main .bd-filters button[aria-pressed=true] .bd-filter-icon{background:#ffffff26}
#budget-main .bd-filter-icon svg{width:14px;height:14px}
#budget-main .bv-breakdown{padding:0}
#budget-main .bv-breakdown-title{font-size:9px;font-weight:800;letter-spacing:.065em;color:#7a8a92;text-transform:uppercase;margin:0 0 10px}
#budget-main .bv-grid{display:block;column-count:2;column-gap:15px;margin-bottom:-15px}
#budget-main .bv-grid>.bv-panel{display:inline-block;width:100%;vertical-align:top;break-inside:avoid;margin:0 0 15px}
#budget-main .bv-panel{min-width:0;overflow:hidden;background:#fff;border:1px solid #e1e6e8;border-radius:13px;box-shadow:none}
#budget-main .bv-panel:before{display:none}
#budget-main .bv-panel-head{display:flex;justify-content:space-between;gap:12px;align-items:center;border-bottom:1px solid var(--line);padding:12px 14px;min-height:53px;background:#fff}
#budget-main .bv-panel-title{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0;font-size:12px;font-weight:800;color:#263f49;letter-spacing:0;text-transform:none}
#budget-main .bd-section-icon{display:flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:8px;background:#f0f4f5;color:var(--accent)}
#budget-main .bd-section-icon svg{width:16px;height:16px}
#budget-main .bv-panel-subcount{font-size:9px;font-weight:500;color:#91a0a7;margin:0}
#budget-main .bv-panel-total{color:var(--accent);font-size:13px;font-weight:800;white-space:nowrap;background:#f0f4f5;border-radius:999px;padding:5px 8px}
#budget-main .bv-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:center;min-height:66px;padding:11px 14px;border-bottom:1px solid var(--line)}
#budget-main .bv-row:last-child{border-bottom:0}
#budget-main .bv-row-info{min-width:0}
#budget-main .bv-row-name{font-size:12px;line-height:1.4;font-weight:700;color:#233a44;overflow-wrap:anywhere}
#budget-main .bv-row-meta{margin-top:3px;font-size:10px;line-height:1.4;color:#8c9ba2;overflow-wrap:anywhere}
#budget-main .bd-basis{display:inline-block;padding:3px 6px;background:#eef3f4;color:#55717e;font-size:8px;line-height:1.3;border-radius:5px;margin:5px 5px 0 0;font-weight:600}
#budget-main .bv-row-sub{font-size:9px;color:#8e9da5;line-height:1.4;margin-top:3px}
#budget-main .bv-row-right{text-align:right;min-width:70px}
#budget-main .bv-row-cost{font-size:12px;font-weight:800;color:#344b55;white-space:nowrap}
#budget-main .bd-car-inputs{padding:10px 14px;border-top:1px solid var(--line)}
#budget-main .bd-car-inputs-standalone{--accent:#286159;margin-top:15px;background:#fff;border:1px solid #e1e6e8;border-radius:13px}
#budget-main .bd-car-settings{grid-column:1/-1;min-width:0}
#budget-main .bd-car-settings summary{display:flex;justify-content:space-between;align-items:center;gap:8px;min-height:32px;list-style:none;cursor:pointer;color:var(--accent);font-size:11px;font-weight:800}
#budget-main .bd-car-settings summary::-webkit-details-marker{display:none}
#budget-main .bd-car-settings label{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;font-size:11px;color:#6d818c;font-weight:700}
#budget-main .bd-car-settings input{width:64px;min-height:36px;padding:6px 8px;border:1px solid #dce3e6;border-radius:8px;color:#344b55;font:inherit}
#budget-main [data-cost-panel="Car Hire"] .bd-section-icon,#budget-main [data-cost-panel="Car Hire"] .bv-panel-total{background:#e6f1ed}
#budget-main .bd-car-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:9px}
#budget-main .bd-section-summary{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:4px 12px;background:color-mix(in srgb,var(--accent) 12%,white);color:var(--accent);font-size:11px;padding:9px 14px}
#budget-main .bd-avios{font-weight:750;font-size:10px;color:var(--accent);margin-top:5px}
#budget-main .bd-car-field{min-width:0}
#budget-main .bd-car-field-label{display:block;font-size:9px;color:#6d818c;margin-bottom:6px;font-weight:700}
#budget-main .bd-money-input{display:flex;align-items:center;gap:5px;border:1px solid #dce3e6;border-radius:8px;padding-left:10px;color:var(--accent);font-size:12px}
#budget-main .bd-money-input input{min-width:0;width:100%;padding:9px 5px 9px 0;background:transparent;border:0;color:#344b55;font:inherit}
#budget-main .bd-car-help{display:block;font-size:9px;line-height:1.5;color:#93a1a8;margin-top:5px}
#budget-main .bv-footer{margin:14px 0 0;background:transparent;padding:0;border:0;font-size:10px;color:#85959e;line-height:1.6}
#budget-main button:focus-visible,#budget-main input:focus-visible,#budget-main summary:focus-visible{outline:2px solid #3d7c8b;outline-offset:3px}
@media(max-width:1100px){#budget-main .bd-overview{gap:16px;grid-template-columns:minmax(195px,.75fr) minmax(320px,1.5fr);padding:16px}#budget-main .bd-chart-area{grid-template-columns:140px minmax(0,1fr);gap:12px;padding-left:16px}#budget-main .bd-donut{width:140px}}
@media(max-width:820px){#budget-main{padding:18px 14px 24px}#budget-main .bv-grid{column-count:1}#budget-main .bd-overview{grid-template-columns:1fr;gap:16px}#budget-main .bd-quick-totals{display:grid;grid-template-columns:1fr 1fr;column-gap:20px}#budget-main .bd-quick-totals>.bd-kicker,#budget-main .bd-main-total,#budget-main .bd-caption{grid-column:1}#budget-main .bd-secondary-totals{grid-column:2;grid-row:1/4;border:0;padding:0;margin:0;justify-content:flex-end;align-items:center;gap:16px}#budget-main .bd-chart-area{border-left:0;border-top:1px solid var(--line);padding:14px 0 0;grid-template-columns:145px minmax(0,1fr)}#budget-main .bd-donut{width:145px}}
@media(max-width:480px){#budget-main{padding:15px 10px 24px}#budget-main .bd-overview{padding:14px;gap:12px}#budget-main .bd-main-total{font-size:27px}#budget-main .bd-secondary-totals{flex-direction:column;align-items:flex-end;justify-content:center;gap:10px;text-align:right}#budget-main .bd-secondary-totals>div{gap:3px}#budget-main .bd-secondary-totals strong{font-size:12px}#budget-main .bd-chart-area{grid-template-columns:105px minmax(0,1fr);gap:12px}#budget-main .bd-donut{width:105px}#budget-main .bd-donut-label strong{font-size:10px}#budget-main .bd-donut-label span{font-size:8px}#budget-main .bd-legend-row{grid-template-columns:6px minmax(0,1fr) auto;gap:6px;font-size:10px;min-height:31px}#budget-main .bd-legend-pct{display:none}#budget-main .bd-legend-row strong{font-size:10px}#budget-main .bd-kicker{font-size:8px}#budget-main .bd-legend-name{font-size:9px}#budget-main .bd-filters{flex-wrap:nowrap;overflow-x:auto;padding:16px 0 12px;scrollbar-width:thin}#budget-main .bd-filters button{flex-shrink:0;white-space:nowrap}#budget-main .bv-panel-title{font-size:11px}#budget-main .bv-row{padding:10px 12px;gap:8px}#budget-main .bv-row-name{font-size:11px}#budget-main .bd-car-fields{grid-template-columns:1fr}}
@media(max-width:360px){#budget-main .bd-chart-area{grid-template-columns:1fr}#budget-main .bd-donut{width:115px;justify-self:center}#budget-main .bd-legend-name{font-size:10px}}
@media print{#budget-main .bd-car-settings,#budget-main .bd-filters{display:none}#budget-main .bd-overview{break-inside:avoid}#budget-main .bv-panel{break-inside:avoid}}
`;
document.head.appendChild(style);install();})();
