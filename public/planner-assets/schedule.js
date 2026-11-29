(function(root){
'use strict';
const DAY=86400000;
function parseDate(s){
 if(typeof s!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(s))throw new Error('日付を入力してください。');
 const n=Date.parse(s+'T00:00:00Z');
 if(!Number.isFinite(n)||new Date(n).toISOString().slice(0,10)!==s)throw new Error('正しい日付を入力してください。');
 return n;
}
function iso(n){return new Date(n).toISOString().slice(0,10)}
function generate(sowing,template){
 const n=parseDate(sowing);
 if(sowing<'2000-01-01'||sowing>'2095-12-31')throw new Error('基準日は2000年〜2095年の範囲で入力してください。');
 const tasks=template.map(t=>({...t,start:iso(n+t.startOffset*DAY),end:iso(n+t.endOffset*DAY)}));
 if(tasks.some(t=>t.start<'2000-01-01'||t.end>'2100-12-31'))throw new Error('準備作業を含めた予定が2000年〜2100年に収まる基準日を入力してください。');
 return tasks;
}
function update(tasks,id,start,end){
 parseDate(start);parseDate(end);
 if(start>end)throw new Error('終了日は開始日以降にしてください。');
 if(start<'2000-01-01'||end>'2100-12-31')throw new Error('日付は2000年〜2100年の範囲で入力してください。');
 if(!tasks.some(t=>t.id===id))throw new Error('作業が見つかりません。');
 return tasks.map(t=>t.id===id?{...t,start,end}:t);
}
function shiftTasks(tasks,plantId,date,selected){
 const plant=tasks.find(t=>t.id===plantId);if(!plant)throw new Error('基準作業がありません。');
 const delta=parseDate(date)-parseDate(plant.start);
 if(delta===0)throw new Error('現在の作業開始日と異なる日付を入力してください。');
 const ids=new Set(selected);
 for(const id of ids){const t=tasks.find(t=>t.id===id);if(!t||t.start<plant.start)throw new Error('基準作業より前に始まる作業は移動できません。');}
 ids.add(plantId);
 const next=tasks.map(t=>ids.has(t.id)?{...t,start:iso(parseDate(t.start)+delta),end:iso(parseDate(t.end)+delta)}:{...t});
 if(next.some(t=>t.start<'2000-01-01'||t.end>'2100-12-31'))throw new Error('移動後の日付が2000〜2100年の範囲を超えます。');
 return next;
}
function csv(tasks,sowing,profileName='春まき・秋冬どり',cropName='白ネギ',dateLabel='播種日'){
 const quote=v=>'"'+String(v).replaceAll('"','""')+'"';
 const rows=[['ID','区分','作業名','開始日','終了日','日数','実施条件・頻度','備考','基準日','作型','予定区分','品目','基準日種別','想定地域'],...tasks.map(t=>[t.id,t.category,t.name,t.start,t.end,(parseDate(t.end)-parseDate(t.start))/DAY+1,t.condition,t.note,sowing,profileName,'日数ベースの仮予定',cropName,dateLabel,'静岡県東部・平地'])];
 return '\uFEFF'+rows.map(r=>r.map(quote).join(',')).join('\r\n');
}
const api={DAY,parseDate,iso,generate,update,shiftTasks,shiftPlanting:shiftTasks,csv};
if(typeof module!=='undefined'&&module.exports)module.exports=api;
else root.NegiSchedule=api;
})(typeof window!=='undefined'?window:globalThis);
