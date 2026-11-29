const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const dir=path.join(__dirname,'../public/planner-assets');
const context={window:{}};vm.createContext(context);
for(const name of ['data.js','profiles.js','crops.js'])vm.runInContext(fs.readFileSync(path.join(dir,name),'utf8'),context);
const core=require('../public/planner-assets/schedule.js');
const crops=context.window.VEGETABLE_CROPS;

test('original white-negi acceptance examples stay unchanged',()=>{
 for(const [key,date,count,plant,start,end] of [
  ['spring','2027-03-15',23,'2027-06-10','2027-12-25',null],
  ['summer','2027-07-15',24,'2027-09-08','2028-03-19','2028-04-24'],
  ['summer','2028-07-15',24,null,'2029-03-20',null]]){
  const tasks=core.generate(date,crops.negi.profiles[key].tasks);
  assert.equal(tasks.length,count);if(plant)assert.equal(tasks.find(t=>t.id==='T04').start,plant);
  assert.equal(tasks.find(t=>t.id==='T23').start,start);if(end)assert.equal(tasks.find(t=>t.id==='T23').end,end);
 }
});
test('all 11 crops and 21 profiles have usable schedules and CSV metadata',()=>{
 assert.equal(Object.keys(crops).length,11);let count=0;
 for(const crop of Object.values(crops))for(const profile of Object.values(crop.profiles)){
  count++;const date='2027-'+profile.example,tasks=core.generate(date,profile.tasks);
  assert.equal(new Set(tasks.map(t=>t.id)).size,tasks.length);
  assert.ok(tasks.every(t=>t.start<=t.end&&Number.isInteger(t.startOffset)&&Number.isInteger(t.endOffset)));
  assert.ok(tasks.some(t=>t.id===profile.milestoneId));assert.ok(tasks.some(t=>t.id===profile.harvestId));
  assert.ok(tasks.find(t=>t.id===profile.harvestId).start>date);
  assert.ok(profile.months.includes(Number(profile.example.slice(0,2))));
  const updated=core.update(tasks,profile.harvestId,'2028-02-29','2028-03-01');
  const csv=core.csv(updated,date,profile.name,crop.name,crop.dateLabel);
  assert.equal(csv.charCodeAt(0),0xfeff);assert.ok(csv.includes(crop.name));assert.ok(csv.includes(profile.name));
  assert.ok(csv.includes(crop.dateLabel));assert.ok(csv.includes('2028-02-29'));assert.ok(csv.includes('静岡県東部・平地'));
  assert.equal(Buffer.from(csv).toString('utf8'),csv);
 }
 assert.equal(count,21);
});
test('corn uses transplant date and shows nursery before it',()=>{
 const c=crops.corn,p=c.profiles.spring,t=core.generate('2027-05-10',p.tasks);
 assert.equal(c.dateLabel,'定植日');assert.equal(t.find(x=>x.id==='plant').start,'2027-05-10');
 assert.equal(t.find(x=>x.id==='sow').start,'2027-04-15');
 assert.equal(t.find(x=>x.id==='nursery').end,'2027-05-09');
 assert.equal(t.find(x=>x.id==='harvest').start,'2027-07-14');
 assert.equal(crops.potato.dateLabel,'植付日');
 assert.ok(!crops.carrot.profiles.spring.tasks.some(t=>t.name==='定植'));
});
test('invalid dates, reversed ranges and out-of-range preparation rejected',()=>{
 assert.throws(()=>core.parseDate('2027-02-29'));assert.throws(()=>core.parseDate('2028-02-30'));
 const t=core.generate('2028-03-01',crops.potato.profiles.spring.tasks);
 assert.throws(()=>core.update(t,'plant','2028-03-02','2028-03-01'));
 assert.throws(()=>core.update(t,'missing','2028-03-01','2028-03-02'));
 assert.throws(()=>core.generate('2000-01-01',crops.potato.profiles.spring.tasks));
 assert.equal(core.iso(core.parseDate('2028-03-01')-core.DAY),'2028-02-29');
});

test('planting delay is selective, preserves earlier work and handles leap days atomically',()=>{
 const original=core.generate('2027-03-15',crops.negi.profiles.spring.tasks);
 const plant=original.find(t=>t.name==='定植');
 const later=original.find(t=>t.start>plant.start&&t.category==='栽培');
 const next=core.shiftPlanting(original,plant.id,core.iso(core.parseDate(plant.start)+7*core.DAY),[later.id]);
 for(const t of original){const shifted=next.find(n=>n.id===t.id);assert.equal(shifted.start,core.iso(core.parseDate(t.start)+([plant.id,later.id].includes(t.id)?7:0)*core.DAY));}
 assert.throws(()=>core.shiftPlanting(original,plant.id,plant.start,[]));
 assert.throws(()=>core.shiftPlanting(original,plant.id,'2100-12-31',[later.id]));
 assert.throws(()=>core.shiftPlanting(original,plant.id,'2027-06-17',[original[0].id]));
 const leap=[{id:'plant',start:'2028-02-28',end:'2028-02-28'},{id:'harvest',start:'2028-03-01',end:'2028-03-02'}];
 const shifted=core.shiftPlanting(leap,'plant','2028-03-01',['harvest']);assert.equal(shifted[1].start,'2028-03-03');assert.equal(leap[0].start,'2028-02-28');
});

test('every crop task can anchor a delay without moving earlier or unselected work',()=>{
 for(const crop of Object.values(crops))for(const profile of Object.values(crop.profiles)){
  const tasks=core.generate('2027-'+profile.example,profile.tasks);
  for(const anchor of tasks){
   const selected=tasks.filter(t=>t.id!==anchor.id&&t.start>=anchor.start&&t.category!=='収穫').map(t=>t.id);
   const next=core.shiftTasks(tasks,anchor.id,core.iso(core.parseDate(anchor.start)+7*core.DAY),selected);
   for(const task of tasks){const moved=next.find(t=>t.id===task.id),days=task.id===anchor.id||selected.includes(task.id)?7:0;assert.equal(moved.start,core.iso(core.parseDate(task.start)+days*core.DAY));assert.equal(moved.end,core.iso(core.parseDate(task.end)+days*core.DAY));}
  }
 }
});

test('summer autumn negi follows requested sowing/transplant/harvest targets',()=>{
 const t=core.generate('2027-07-15',crops.negi.profiles.summer_autumn.tasks);
 assert.equal(t.find(t=>t.id==='T04').start,'2027-09-08');
 assert.equal(t.find(t=>t.id==='T23').start,'2027-11-22');assert.equal(t.find(t=>t.id==='T23').end,'2027-12-22');
});

test('advance crosses leap day, keeps durations and rejects underflow atomically',()=>{
 const tasks=[{id:'before',start:'2028-02-01',end:'2028-02-02'},{id:'base',start:'2028-03-02',end:'2028-03-04'},{id:'after',start:'2028-03-10',end:'2028-03-12'},{id:'keep',start:'2028-03-15',end:'2028-03-16'}];
 const snapshot=JSON.stringify(tasks),next=core.shiftTasks(tasks,'base','2028-02-28',['after']);
 assert.equal(next[1].end,'2028-03-01');assert.equal(next[2].start,'2028-03-07');assert.equal(next[2].end,'2028-03-09');assert.deepEqual(next[0],tasks[0]);assert.deepEqual(next[3],tasks[3]);assert.equal(JSON.stringify(tasks),snapshot);
 assert.throws(()=>core.shiftTasks(tasks,'base','1999-12-31',['after']));assert.equal(JSON.stringify(tasks),snapshot);
});
