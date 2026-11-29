const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/work_log.php', 'utf8');
assert.equal((source.match(/function openEditModal\(/g) || []).length, 1);
const code = source.slice(source.indexOf('function openEditModal(id)'), source.indexOf('function closeEditModal()', source.indexOf('function openEditModal(id)')));
async function run(response, ok = true) {
  const elements = Object.fromEntries(['edit_log_id','edit_form_fields','edit-modal-overlay'].map(id => [id, {value:'',innerHTML:'',style:{}}]));
  const errors = [], details = [];
  const context = {document:{getElementById:id=>elements[id],querySelectorAll:()=>[]},
    fetch:async url=>{assert.equal(url,'work_log_api.php?id=42');return {ok,json:async()=>response};},
    alert:msg=>errors.push(msg),loadEditFertilizer:v=>details.push(v),loadEditPesticide:v=>details.push(v),loadEditWeed:v=>details.push(v),updateEditWorkBlocks:()=>{}};
  vm.createContext(context);
  vm.runInContext(source.slice(source.indexOf('function updateAutomaticPlanStatus('), source.indexOf('function openNewModal(', source.indexOf('function updateAutomaticPlanStatus('))), context);
  vm.runInContext(code,context);await context.openEditModal(42);
  return {elements,errors,details};
}
(async()=>{
const payload={log:{LOG_ID:42,PLAN_ID:3,WORK_DATE:'2026-09-21',TEMP:0,WEATHER:'曇り',MEMO:'記録',WORK_SEED:'0',WORK_PLANT:'1'},plans:[{PLAN_ID:3,FIELD_NAME:'畑',ITEM_NAME:'人参',VARIETY_NAME:'品種'}],fertilizers:[],pesticides:[],weeds:[]};
let result=await run(payload);
assert.equal(result.elements['edit-modal-overlay'].style.display,'flex');
assert.equal(result.elements.edit_log_id.value,42);
assert.match(result.elements.edit_form_fields.innerHTML,/name="temp" value="0"/);
assert.match(result.elements.edit_form_fields.innerHTML,/name="work_seed" value="1" >/);
assert.match(result.elements.edit_form_fields.innerHTML,/name="work_plant" value="1" checked/);
assert.equal(result.errors.length,0);assert.equal(result.details.length,3);
for(const [response,ok] of [[[],true],[{error:'見つかりません'},false]]){
result=await run(response,ok);assert.equal(result.errors.length,1);assert.notEqual(result.elements['edit-modal-overlay'].style.display,'flex');}
console.log('PASS: edit modal opens, values/details load, string flags and zero temperature preserved, malformed/HTTP error responses reported.');
})().catch(e=>{console.error(e);process.exitCode=1;});
