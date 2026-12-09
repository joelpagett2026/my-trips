const assert=require('node:assert/strict'),fs=require('fs'),vm=require('vm');
const source=fs.readFileSync('budget-live-redesign.js','utf8');
const ctx={window:{renderBudgetView(){}},document:{createElement:()=>({}),head:{appendChild(){}},getElementById:()=>null},setTimeout(){}};vm.createContext(ctx);vm.runInContext(source,ctx);
const hotel={name:'Four night stay',nightly:'£640',nights:4,checkin:'01/04/2026',checkout:'05/04/2026'};
const flight={type:'move',_id:'flight',title:'Flight',kicker:'Flight',booking:{price:'100 pp'}};
const attraction={type:'attraction',visitGroupId:'visit',title:'Ticket',booking:{price:'125'}};
const car={type:'move',_id:'car',transport:{mode:'Car Hire / Road Trip',hire:{company:'Rental',costs:{total:200,hire:200}}},booking:{price:200}};
const state={meta:{hotels:[hotel,{...hotel}]},days:[{date:'2026-04-01',items:[flight,attraction,car,{type:'move',title:'Train',booking:{price:'12.50'}}]},{date:'2026-04-02',items:[{...attraction}]}]};
const before=JSON.stringify(state),m=ctx.window.BudgetCosts.model(state);
assert.equal(m.carSharers,2);
assert.equal(m.total,65750);
assert.equal(m.rows.length,5);
assert.equal(m.rows.find(r=>r.category==='Hotels').display,32000);
assert.equal(m.rows.find(r=>r.category==='Flights').display,10000);
assert.equal(m.rows.find(r=>r.category==='Transport').display,1250);
assert.equal(m.rows.find(r=>r.category==='Attractions').display,12500);
assert.equal(JSON.stringify(state),before);
state.meta.trav='3';
assert.equal(ctx.window.BudgetCosts.model(state).total,62417);
state.meta.budget={carHireCost:150,fuelCost:40,carSharers:4,displayMode:'party'};
const n=ctx.window.BudgetCosts.model(state);
assert.equal(n.total,60500);
assert.equal(n.rows.find(r=>r.name==='Car hire override').display,3750);
assert.equal(n.rows.find(r=>r.name==='Fuel').display,1000);
assert.equal(ctx.window.BudgetCosts.model(JSON.parse(JSON.stringify(state))).total,n.total);
for(const travellers of [1,2,3,7]){
 state.meta.trav=travellers;
 assert.equal(ctx.window.BudgetCosts.model(state).total,n.total);
}
for(const carSharers of [1,2,3,7]){
 const adjusted={...state,meta:{...state.meta,budget:{...state.meta.budget,carSharers}}};
 const result=ctx.window.BudgetCosts.model(adjusted);
 assert.equal(result.rows.filter(x=>x.category==='Car Hire').reduce((sum,x)=>sum+x.display,0),Math.round(19000/carSharers));
}
console.log('Budget regression checks passed: hotel split, individual costs, linked duplicates, car split and override, reload and penny reconciliation.');
// Render the actual dashboard with synthetic state, including empty and shared views.
const root={children:[],innerHTML:'',querySelectorAll:()=>[],querySelector:()=>({})};
const renderCtx={STATE:JSON.parse(JSON.stringify(state)),SHARE_VIEW_ACTIVE:true,window:{renderBudgetView(){}},document:{createElement:()=>({}),head:{appendChild(){}},getElementById:()=>root},setTimeout(){}};
vm.createContext(renderCtx);vm.runInContext(source,renderCtx);
for(const mode of ['party','person']){
 renderCtx.STATE.meta.budget.displayMode=mode;
 const untouched=JSON.stringify(renderCtx.STATE);
 renderCtx.window.renderBudgetView();
 assert.ok(root.innerHTML.includes('class="bd-donut"'));
 assert.ok(!root.innerHTML.includes('class="bv-hero"'));
 assert.ok(root.innerHTML.includes('Flights & transport'));
 assert.ok(!/bd-toolbar|data-mode|bd-travellers|Whole.party/i.test(root.innerHTML));
 assert.ok(!/NaN|Infinity|undefined/.test(root.innerHTML));
 assert.equal(JSON.stringify(renderCtx.STATE),untouched);
 const itemAmounts=[...root.innerHTML.matchAll(/class="bv-row-cost">£([\d,.]+)/g)].map(m=>Math.round(Number(m[1].replace(/,/g,''))*100));
 const total=renderCtx.window.BudgetCosts.model(renderCtx.STATE).total;
 assert.equal(itemAmounts.reduce((a,b)=>a+b,0),total);
}
const grouped=renderCtx.window.BudgetCosts.chartData([100,200,300,400,500]);
assert.equal(grouped.reduce((s,g)=>s+g.value,0),1500);
assert.equal(grouped[1].value,500);
renderCtx.STATE={meta:{},days:[]};renderCtx.window.renderBudgetView();
assert.ok(root.innerHTML.includes('No costs entered yet'));
assert.ok(!/NaN|Infinity|undefined/.test(root.innerHTML));
console.log('Compact budget rendering: chart, empty state, per-person item sums regardless of the saved legacy mode and read-only state preservation passed.');
const rentedCar = (id, costs) => ({
 type:'move', _id:id, transport:{mode:'Car Hire / Road Trip',hire:{company:id,costs}}
});
const budgetRows = html => [...html.matchAll(/class="bv-row-name">([^<]+)/g)].map(match=>match[1]);
const budgetPanels = html => [...html.matchAll(/data-cost-panel="([^"]+)"/g)].map(match=>match[1]);
const categoryButtons = html => [...html.matchAll(/data-category="([^"]+)"/g)].map(match=>match[1]);
const freeAttraction = {type:'attraction',title:'Free attraction',booking:{price:'0.00'}};
renderCtx.STATE={
 meta:{hotels:[{name:'Unpriced hotel',nightly:' '},{name:'Zero hotel',nightly:0}],budget:{fuelCost:0}},
 days:[{items:[
  {...flight,booking:{price:null}}, {...attraction,title:'Paid attraction'}, freeAttraction,
  {type:'attraction',title:'Unpriced attraction'},
  {type:'move',title:'Zero train',booking:{price:'0'}},
  rentedCar('Unpriced rental',{}), rentedCar('Zero rental',{total:0}),
  rentedCar('Zero legacy rental',{total:'',insurance:'0.00'})
 ]}]
};
renderCtx.window.renderBudgetView();
assert.deepEqual(budgetPanels(root.innerHTML),['Hotels','Transport','Attractions','Car Hire']);
assert.deepEqual(categoryButtons(root.innerHTML),['All costs','Hotels','Transport','Attractions','Car Hire']);
assert.deepEqual(budgetRows(root.innerHTML),['Zero hotel','Zero train','Paid attraction','Zero rental','Zero legacy rental','Fuel']);
assert.match(root.innerHTML,/6 priced entries/);
assert.match(root.innerHTML,/class="bd-main-total">\u00a3125\.00</);
assert.equal([...root.innerHTML.matchAll(/class="bv-row-cost">\u00a30\.00</g)].length,5);
assert.doesNotMatch(root.innerHTML,/No price yet|data-cost="/);

renderCtx.STATE={meta:{},days:[{items:[freeAttraction,rentedCar('Unpriced rental',{total:''})]}]};
renderCtx.window.renderBudgetView();
assert.deepEqual(budgetPanels(root.innerHTML),[]);
assert.deepEqual(categoryButtons(root.innerHTML),[]);
assert.doesNotMatch(root.innerHTML,/Itemised costs|class="bd-legend-row"/);
assert.match(root.innerHTML,/No costs entered yet/);

renderCtx.STATE.meta.budget={carHireCost:0};
renderCtx.window.renderBudgetView();
assert.deepEqual(budgetPanels(root.innerHTML),['Car Hire']);
assert.deepEqual(budgetRows(root.innerHTML),['Car hire override']);
assert.match(root.innerHTML,/Entered costs total \u00a30\.00/);
console.log('Budget visibility checks passed: blank prices and categories, paid and free attractions, and explicitly entered zero costs.');

// Owner controls depend on the booking, even if its price has not been entered.
const inputContainers=[];
const rentalPanel={appendChild:fields=>inputContainers.push(fields)};
let saves=0;
const sharers={dataset:{cost:'carSharers'},value:'4'};
renderCtx.scheduleSave=()=>saves++;
root.appendChild=fields=>inputContainers.push(fields);
root.querySelector=selector=>selector==='#bd-travellers'?{}
 : root.innerHTML.includes('data-cost-panel="Car Hire"')?rentalPanel:null;
renderCtx.document.createElement=()=>({querySelectorAll:()=>[sharers]});
renderCtx.SHARE_VIEW_ACTIVE=false;
renderCtx.STATE={meta:{},days:[{items:[flight]}]};
renderCtx.window.renderBudgetView();
assert.equal(inputContainers.length,0);
assert.doesNotMatch(root.innerHTML,/Car hire and fuel are split/);

renderCtx.STATE.days[0].items.push(rentedCar('Unpriced rental',{total:''}));
renderCtx.window.renderBudgetView();
const carEditor=inputContainers.pop();
assert.equal(carEditor.className,'bd-car-inputs bd-car-inputs-standalone');
assert.match(carEditor.innerHTML,/aria-label="Car hire settings"/);
assert.match(carEditor.innerHTML,/data-cost="carSharers" value="2"/);
sharers.onchange();
assert.equal(saves,1);
assert.equal(renderCtx.STATE.meta.budget.carSharers,4);
assert.match(inputContainers.pop().innerHTML,/data-cost="carSharers" value="4"/);
sharers.value='0';
sharers.onchange();
assert.equal(sharers.value,4);
assert.equal(saves,1);
assert.deepEqual(budgetPanels(root.innerHTML),['Flights']);

Object.assign(renderCtx.STATE.meta.budget,{carHireCost:42,fuelCost:0});
renderCtx.window.renderBudgetView();
assert.equal(inputContainers.pop().className,'bd-car-inputs');
assert.deepEqual(budgetPanels(root.innerHTML),['Flights','Car Hire']);

renderCtx.SHARE_VIEW_ACTIVE=true;
renderCtx.window.renderBudgetView();
assert.equal(inputContainers.length,0);

renderCtx.SHARE_VIEW_ACTIVE=false;
renderCtx.STATE.days[0].items.pop();
renderCtx.window.renderBudgetView();
assert.equal(inputContainers.length,0);
assert.equal(renderCtx.window.BudgetCosts.model(renderCtx.STATE).total,11050);
console.log('Car hire controls passed: owner and share views, priced and unpriced bookings, and saved costs after booking removal.');
