const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');
const read = path => readFileSync(join(__dirname,'../..',path),'utf8');
function button(dataset) {
    return {dataset, setAttribute(name,value){this[name]=value},addEventListener(name,listener){this[name]=listener}};
}
function setup() {
    const system={matches:true, addEventListener(name,cb){this.update=cb}};
    const buttons=['dark','auto','light'].map(themeChoice=>button({themeChoice}));
    const root={dataset:{}};
    const saved=new Map();
    const storage={setItem:(k,v)=>saved.set(k,v), getItem:k=>saved.get(k)};
    const context={window:{},localStorage:storage,sessionStorage:storage,matchMedia:()=>system,document:{documentElement:root,querySelectorAll:s=>{assert.equal(s,"button[data-theme-choice]");return buttons}}};
    const boot=read('resources/views/partials/appearance-head.blade.php').match(/<script>([\s\S]+?)<\/script>/)[1];
    runInNewContext(boot,context);runInNewContext(read('public/appearance.js'),context);
    return {system,buttons,root,saved,context,boot};
}
test('first paint, explicit theme persistence and live auto updates',()=>{
    const {root,buttons,system,saved,context,boot}=setup();
    assert.equal(root.dataset.theme,'dark');buttons[2].click();
    assert.equal(saved.get('medcare-theme'),'light');runInNewContext(boot,context);
    assert.equal(root.dataset.theme,'light');system.update();assert.equal(root.dataset.theme,'light');
    buttons[1].click();assert.equal(root.dataset.theme,'dark');system.matches=false;system.update();
    assert.equal(root.dataset.theme,'light');assert.equal(buttons[1]['aria-pressed'],'true');
});
test('view buttons update the CSS visibility state and persist across pages',()=>{
    const {context}=setup();const main={dataset:{}};
    const buttons=['table','charts'].map(chartView=>button({chartView}));
    context.window.medcareView(buttons,main);assert.equal(main.dataset.chartView,'charts');
    buttons[0].click();assert.equal(main.dataset.chartView,'table');assert.equal(buttons[0]['aria-pressed'],'true');
    const next={dataset:{}};context.window.medcareView(buttons,next);assert.equal(next.dataset.chartView,'table');
    buttons[1].click();assert.equal(next.dataset.chartView,'charts');
});
test('report movements render grouped SVG bars without external libraries',()=>{
    function element(){return {children:[],attrs:{},setAttribute(k,v){this.attrs[k]=v},append(child){this.children.push(child)},querySelector(){return null}}}
    const host=element();const plot={dataset:{inventoryChart:'movements',series:JSON.stringify([{label:'Mon',received:5,issued:2}])},querySelector:()=>host};
    const document={querySelectorAll:s=>s==='[data-inventory-chart]'?[plot]:[],createElementNS:(ns,name)=>Object.assign(element(),{name})};
    runInNewContext(read('public/dashboard.js'),{document,window:{}});
    const bars=host.children[0].children.filter(n=>n.name==='rect');
    assert.equal(bars.length,2);assert.ok(bars[0].attrs.height>bars[1].attrs.height);
    assert.equal(bars[0].attrs.fill,'var(--aqua)');
});
