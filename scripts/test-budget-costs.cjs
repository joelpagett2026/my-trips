const assert=require('node:assert/strict'),fs=require('fs'),vm=require('vm');\r
const source=fs.readFileSync('budget-live-redesign.js','utf8');\r
const ctx={window:{renderBudgetView(){}},document:{createElement:()=>({}),head:{appendChild(){}},getElementById:()=>null},setTimeout(){}};vm.createContext(ctx);vm.runInContext(source,ctx);\r
const hotel={name:'Four night stay',nightly:'£640',nights:4,checkin:'01/04/2026',checkout:'05/04/2026'};\r
const flight={type:'move',_id:'flight',title:'Flight',kicker:'Flight',booking:{price:'100 pp'}};\r
const attraction={type:'attraction',visitGroupId:'visit',title:'Ticket',booking:{price:'125'}};\r
const car={type:'move',_id:'car',transport:{mode:'Car Hire / Road Trip',hire:{company:'Rental',costs:{total:200,hire:200}}},booking:{price:200}};\r
const state={meta:{hotels:[hotel,{...hotel}]},days:[{date:'2026-04-01',items:[flight,attraction,car,{type:'move',title:'Train',booking:{price:'12.50'}}]},{date:'2026-04-02',items:[{...attraction}]}]};\r
const before=JSON.stringify(state),m=ctx.window.BudgetCosts.model(state);assert.equal(m.travellers,2);assert.equal(m.total,131500);assert.equal(m.rows.length,5);assert.equal(m.rows.find(r=>r.category==='Hotels').party,64000);assert.equal(JSON.stringify(state),before);\r
state.meta.trav='3';assert.equal(ctx.window.BudgetCosts.model(state).total,155250);\r
state.meta.budget={carHireCost:150,fuelCost:40,displayMode:'person'};const n=ctx.window.BudgetCosts.model(state);assert.equal(n.total,154250);assert.equal(n.rows.filter(r=>r.category==='Car Hire').reduce((s,r)=>s+r.party,0),19000);\r
assert.equal(ctx.window.BudgetCosts.model(JSON.parse(JSON.stringify(state))).total,n.total);\r
for(const travellers of [1,2,3,7]){state.meta.trav=travellers;const r=ctx.window.BudgetCosts.model(state);let sum=0,prev=0;const rows=r.rows.map(x=>{sum+=x.party;const next=Math.round(sum/travellers),v=next-prev;prev=next;return v});assert.equal(rows.reduce((a,b)=>a+b,0),Math.round(r.total/travellers));}\r
console.log('Budget regression checks passed: stay totals, per-person costs, linked duplicates, car override, travellers, data immutability, reload and penny reconciliation.');\r
// Render the actual dashboard with synthetic state, including empty and shared views.\r
const root={children:[],innerHTML:'',querySelectorAll:()=>[],querySelector:()=>({})};\r
const renderCtx={STATE:JSON.parse(JSON.stringify(state)),SHARE_VIEW_ACTIVE:true,window:{renderBudgetView(){}},document:{createElement:()=>({}),head:{appendChild(){}},getElementById:()=>root},setTimeout(){}};\r
vm.createContext(renderCtx);vm.runInContext(source,renderCtx);\r
for(const mode of ['party','person']){\r
 renderCtx.STATE.meta.budget.displayMode=mode;\r
 const untouched=JSON.stringify(renderCtx.STATE);\r
 renderCtx.window.renderBudgetView();\r
 assert.ok(root.innerHTML.includes('class="bd-donut"'));\r
 assert.ok(!root.innerHTML.includes('class="bv-hero"'));\r
 assert.ok(root.innerHTML.includes('Flights & transport'));\r
 assert.ok(!/NaN|Infinity|undefined/.test(root.innerHTML));\r
 assert.equal(JSON.stringify(renderCtx.STATE),untouched);\r
 const itemAmounts=[...root.innerHTML.matchAll(/class="bv-row-cost">£([\d,.]+)/g)].map(m=>Math.round(Number(m[1].replace(/,/g,''))*100));\r
 const total=renderCtx.window.BudgetCosts.model(renderCtx.STATE).total;\r
 assert.equal(itemAmounts.reduce((a,b)=>a+b,0),Math.round(total/(mode==='person'?Number(renderCtx.STATE.meta.trav):1)));\r
}\r
const grouped=renderCtx.window.BudgetCosts.chartData([100,200,300,400,500]);\r
assert.equal(grouped.reduce((s,g)=>s+g.value,0),1500);\r
assert.equal(grouped[1].value,500);\r
renderCtx.STATE={meta:{},days:[]};renderCtx.window.renderBudgetView();\r
assert.ok(root.innerHTML.includes('No costs entered yet'));\r
assert.ok(!/NaN|Infinity|undefined/.test(root.innerHTML));\r
console.log('Compact budget rendering: chart, empty state, per-person/party item sums and read-only state preservation passed.');\r
const rentedCar = (id, costs) => ({\r
 type:'move', _id:id, transport:{mode:'Car Hire / Road Trip',hire:{company:id,costs}}\r
});\r
const budgetRows = html => [...html.matchAll(/class="bv-row-name">([^<]+)/g)].map(match=>match[1]);\r
const budgetPanels = html => [...html.matchAll(/data-cost-panel="([^"]+)"/g)].map(match=>match[1]);\r
const categoryButtons = html => [...html.matchAll(/data-category="([^"]+)"/g)].map(match=>match[1]);\r
const freeAttraction = {type:'attraction',title:'Free attraction',booking:{price:'0.00'}};\r
renderCtx.STATE={\r
 meta:{hotels:[{name:'Unpriced hotel',nightly:' '},{name:'Zero hotel',nightly:0}],budget:{fuelCost:0}},\r
 days:[{items:[\r
  {...flight,booking:{price:null}}, {...attraction,title:'Paid attraction'}, freeAttraction,\r
  {type:'attraction',title:'Unpriced attraction'},\r
  {type:'move',title:'Zero train',booking:{price:'0'}},\r
  rentedCar('Unpriced rental',{}), rentedCar('Zero rental',{total:0}),\r
  rentedCar('Zero legacy rental',{total:'',insurance:'0.00'})\r
 ]}]\r
};\r
renderCtx.window.renderBudgetView();\r
assert.deepEqual(budgetPanels(root.innerHTML),['Hotels','Transport','Attractions','Car Hire']);\r
assert.deepEqual(categoryButtons(root.innerHTML),['All costs','Hotels','Transport','Attractions','Car Hire']);\r
assert.deepEqual(budgetRows(root.innerHTML),['Zero hotel','Zero train','Paid attraction','Zero rental','Zero legacy rental','Fuel']);\r
assert.match(root.innerHTML,/6 priced entries/);\r
assert.match(root.innerHTML,/class="bd-main-total">\u00a3250\.00</);\r
assert.equal([...root.innerHTML.matchAll(/class="bv-row-cost">\u00a30\.00</g)].length,5);\r
assert.doesNotMatch(root.innerHTML,/No price yet|data-cost="/);\r
\r
renderCtx.STATE={meta:{},days:[{items:[freeAttraction,rentedCar('Unpriced rental',{total:''})]}]};\r
renderCtx.window.renderBudgetView();\r
assert.deepEqual(budgetPanels(root.innerHTML),[]);\r
assert.deepEqual(categoryButtons(root.innerHTML),[]);\r
assert.doesNotMatch(root.innerHTML,/Itemised costs|class="bd-legend-row"/);\r
assert.match(root.innerHTML,/No costs entered yet/);\r
\r
renderCtx.STATE.meta.budget={carHireCost:0};\r
renderCtx.window.renderBudgetView();\r
assert.deepEqual(budgetPanels(root.innerHTML),['Car Hire']);\r
assert.deepEqual(budgetRows(root.innerHTML),['Car hire override']);\r
assert.match(root.innerHTML,/Entered costs total \u00a30\.00/);\r
console.log('Budget visibility checks passed: blank prices and categories, paid and free attractions, and explicitly entered zero costs.');\r
