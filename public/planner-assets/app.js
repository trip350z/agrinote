(()=>{
'use strict';
const $=id=>document.getElementById(id),core=window.NegiSchedule;
const categories=['栽培','除草','防除','収穫'];
const colors={'栽培':'var(--cult)','除草':'var(--weed)','防除':'var(--protect)','収穫':'var(--harvest)'};
const crops=window.VEGETABLE_CROPS;
if(!crops){
 $('template-load-status').textContent='栽培スケジュールをDBから読み込めません。時間をおいて再読み込みしてください。';
 for(const el of $('plan-form').querySelectorAll('input,select,button'))el.disabled=true;
 return;
}
function populateCrops(){
$('vegetable').replaceChildren();
const blankCrop=document.createElement('option');blankCrop.value='';blankCrop.textContent='選択してください';$('vegetable').append(blankCrop);
for(const [key,crop] of Object.entries(crops)){const option=document.createElement('option');option.value=key;option.textContent=crop.name;$('vegetable').append(option)}
}
populateCrops();
const originalCrops=structuredClone(window.PLANNER_LEGACY_CROPS||crops);
let activeTemplate=null;
function cleanTemplate(profile){return Object.fromEntries(['name','hint','note','milestoneLabel','months','example','tasks','milestoneId','harvestId'].map(key=>[key,structuredClone(profile[key])]))}
function resolvePlan(plan){
 const profile=plan.schemaVersion===2?plan.template:originalCrops[plan.cropKey]?.profiles[plan.profileKey];
 if(![1,2].includes(plan.schemaVersion)||!profile||!Array.isArray(plan.dates))throw new Error('この予定の形式・作型に対応していません。');
 let next=core.generate(plan.baseDate,profile.tasks);
 if(plan.dates.length!==next.length||new Set(plan.dates.map(t=>t.id)).size!==next.length)throw new Error('保存された作業数が工程と一致しません。');
 for(const t of plan.dates)next=core.update(next,t.id,t.start,t.end);
 return {profile:cleanTemplate(profile),tasks:next};
}
const collapsedCategories=new Set();
let chartYear=2027,chartMonth=0;
function focusChart(date){const d=new Date(core.parseDate(date));chartYear=d.getUTCFullYear();chartMonth=d.getUTCMonth()}
let tasks=[],sowing='',editing=null,profileKey='',cropKey='';
function selectedCrop(){return crops[$('vegetable').value]}
function profileHint(){
 const crop=selectedCrop(),profile=crop?.profiles[$('crop-type').value];
 $('example-date').disabled=!profile;
 if(!profile){$('date-label').textContent=crop?.dateLabel||'基準日';$('profile-hint').textContent='';$('example-date').textContent='日付例を入力';markPending();return}
 $('date-label').textContent=crop.dateLabel;
 $('profile-hint').textContent=profile.hint;
 $('example-date').textContent=`日付例：${profile.example.replace('-','/')}を入力`;
 markPending();
}
function populateProfiles(key){
 $('crop-type').replaceChildren();
 const blank=document.createElement('option');blank.value='';blank.textContent='選択してください';$('crop-type').append(blank);
 $('crop-type').disabled=!crops[key];
 if(!crops[key])return;
 for(const [id,profile] of Object.entries(crops[key].profiles)){
  const option=document.createElement('option');option.value=id;option.textContent=profile.name;$('crop-type').append(option);
 }
}
function markPending(){
 $('pending-note').hidden=!tasks.length||($('vegetable').value===cropKey&&$('crop-type').value===profileKey&&$('sowing').value===sowing);
}
const fmt=s=>{const d=new Date(core.parseDate(s));return `${d.getUTCFullYear()}/${d.getUTCMonth()+1}/${d.getUTCDate()}`};
function delayAnchor(){return tasks.find(t=>t.id===$('delay-anchor').value)}
function render(){
 $('plan-overview').hidden=false;$('plan-workspace').hidden=false;
 $('save-plan').disabled=false;$('save-copy').disabled=false;
 $('delay-planting').hidden=!tasks.length;
 const crop=crops[cropKey],profile=activeTemplate;
 $('seed-label').textContent='基準'+crop.dateLabel;
 $('seed-summary').textContent=fmt(sowing);
 $('milestone-label').textContent=profile.milestoneLabel;
 $('plant-summary').textContent=fmt(tasks.find(t=>t.id===profile.milestoneId).start);
 $('harvest-summary').textContent=fmt(tasks.find(t=>t.id===profile.harvestId).start);
 $('task-count').textContent=tasks.length;
 const month=Number(sowing.slice(5,7));$('season-warning').hidden=profile.months.includes(month);
 $('season-warning').textContent=`${crop.name}・${profile.name}の${crop.dateLabel}の目安（${profile.months.join('・')}月）から外れています。日数だけの移動では栽培時期が合わないことがあるため、地域・品種に応じて作業日を見直してください。`;
 $('profile-note').textContent=profile.note;
 $('sources').replaceChildren();
 const sourceLabel=document.createElement('span');sourceLabel.textContent=`${crop.name}の作型・管理の参考：`;$('sources').append(sourceLabel);
 (crop.profileInfo?.[profileKey]?.sources||crop.sources).forEach(source=>{const a=document.createElement('a');a.href=source.url;a.textContent=source.title;a.target='_blank';a.rel='noopener noreferrer';$('sources').append(a)});
 const suggestions=crop.profileInfo?.[profileKey]?.searchSuggestions;if(suggestions){const frame=document.createElement('iframe');frame.title='Google検索の関連情報';frame.setAttribute('sandbox','allow-popups allow-popups-to-escape-sandbox');frame.srcdoc="<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src https: data:; font-src https:;\">"+suggestions;$('sources').append(frame);}
 const lo=Math.min(core.parseDate(sowing),...tasks.map(t=>core.parseDate(t.start)));
 const hi=Math.max(...tasks.map(t=>core.parseDate(t.end)));
 const ld=new Date(lo),hd=new Date(hi);
 const view=$('chart-view').value;
 const start=view==='all'?Date.UTC(ld.getUTCFullYear(),ld.getUTCMonth(),1):Date.UTC(chartYear,view==='year'?0:chartMonth,1);
 const end=view==='all'?Date.UTC(hd.getUTCFullYear(),hd.getUTCMonth()+1,1):Date.UTC(chartYear,view==='year'?12:chartMonth+1,1);
 const first=new Date(start),last=new Date(end);
 const count=(last.getUTCFullYear()-first.getUTCFullYear())*12+last.getUTCMonth()-first.getUTCMonth();
 const months=Array.from({length:count},(_,i)=>new Date(Date.UTC(first.getUTCFullYear(),first.getUTCMonth()+i,1)));
 $('chart-month-label').hidden=view!=='month';$('chart-year-label').hidden=view!=='year';
 $('chart-month').value=chartYear+'-'+String(chartMonth+1).padStart(2,'0');$('chart-year').value=chartYear;
 $('chart-prev').disabled=view==='all'||(chartYear===2000&&(view==='year'||chartMonth===0));
 $('chart-next').disabled=view==='all'||(chartYear===2100&&(view==='year'||chartMonth===11));
 $('chart-period').textContent='表示期間：'+fmt(core.iso(start))+' 〜 '+fmt(core.iso(end-core.DAY))+(view==='all'?'（予定全体）':'（期間外の作業の帯は非表示）');
 const pct=n=>(n-start)/(end-start)*100;
 const daysInMonth=(end-start)/core.DAY;
 const divisions=months.flatMap(m=>(view==='month'?Array.from({length:daysInMonth},(_,i)=>i+1):[1,11,21]).map(day=>({date:Date.UTC(m.getUTCFullYear(),m.getUTCMonth(),day),minor:day!==1,daily:view==='month'&&day!==1&&day!==11&&day!==21})));
 function addGrid(target){for(const division of divisions){const line=document.createElement('i');line.className='gridline'+(division.daily?' daily-line':division.minor?' ten-day-line':'');line.style.left=pct(division.date)+'%';line.setAttribute('aria-hidden','true');target.append(line)}}
 $('plan-range').textContent=crop.name+' · '+profile.name+' · '+fmt(core.iso(lo))+' 〜 '+fmt(core.iso(hi))+' · 仮予定';
 const gantt=$('gantt');gantt.replaceChildren();gantt.style.minWidth=(view==='month'?260+daysInMonth*32:Math.max(870,260+count*50))+'px';
 const head=document.createElement('div');head.className='gantt-header';
 const title=document.createElement('div');title.className='gantt-heading';title.textContent='作業名';
 const axis=document.createElement('div');axis.className='months';addGrid(axis);
 months.forEach((m,i)=>{const label=document.createElement('span');label.className='month-label';label.style.left=pct(m.getTime())+'%';
  if(i===0||m.getUTCMonth()===0){label.classList.add('year');const year=document.createElement('b');year.textContent=m.getUTCFullYear()+'年';label.append(year)}
  label.append(document.createTextNode(m.getUTCMonth()+1+'月'));axis.append(label)});
 if(view==='month'){for(let day=1;day<=daysInMonth;day++){const label=document.createElement('span');label.className='day-label';label.style.left=pct(Date.UTC(chartYear,chartMonth,day))+'%';label.style.width=100/daysInMonth+'%';label.textContent=day;label.setAttribute('aria-label',day+'日');axis.append(label)}}
 head.append(title,axis);gantt.append(head);
 const single=$('chart-layout').value==='single';
 $('single-task-legend').hidden=!single;$('single-task-legend').replaceChildren();
 document.querySelector('.legend').hidden=single;
 if(single){
  const row=document.createElement('div');row.className='gantt-row single-row';
  const name=document.createElement('div');name.className='gantt-heading';name.textContent=`${crop.name}・全${tasks.length}作業`;
  const track=document.createElement('div');track.className='track single-track';addGrid(track);
  const laneEnds=[];
  const ordered=tasks.map((task,index)=>({task,index})).sort((a,b)=>a.task.start.localeCompare(b.task.start)||a.index-b.index);
  for(const {task:t,index} of ordered){
   const color=`hsl(${Math.round(index*137.508)%360} 58% 35%)`,number=index+1;
   const button=document.createElement('button');button.type='button';button.className='single-task-key';
   const swatch=document.createElement('span');swatch.className='single-task-number';swatch.style.backgroundColor=color;swatch.textContent=number;
   button.append(swatch,document.createTextNode(`${t.category}：${t.name}`));button.title=`${fmt(t.start)}〜${fmt(t.end)}`;button.addEventListener('click',()=>openEditor(t));$('single-task-legend').append(button);
   const left=Math.max(start,core.parseDate(t.start)),right=Math.min(end,core.parseDate(t.end)+core.DAY);if(right<=left)continue;
   let lane=laneEnds.findIndex(value=>value<=left);if(lane<0)lane=laneEnds.length;laneEnds[lane]=right;
   const bar=document.createElement('span');bar.className='single-task-bar';bar.style.backgroundColor=color;bar.style.left=pct(left)+'%';bar.style.width=(right-left)/(end-start)*100+'%';bar.style.top=(8+lane*20)+'px';bar.textContent=number;bar.title=`${t.name}：${fmt(t.start)}〜${fmt(t.end)}`;bar.setAttribute('aria-hidden','true');track.append(bar);
  }
  track.style.height=Math.max(40,16+laneEnds.length*20)+'px';row.append(name,track);gantt.append(row);
  return;
 }
 categories.forEach((cat,index)=>{
  const categoryTasks=tasks.filter(t=>t.category===cat).sort((a,b)=>a.start.localeCompare(b.start)||a.id.localeCompare(b.id));
  const section=document.createElement('section');section.className='category-section';
  const heading=document.createElement('h3');heading.className='category-title';
  const toggle=document.createElement('button');toggle.type='button';toggle.className='category-heading';toggle.id='category-toggle-'+index;
  const arrow=document.createElement('span');arrow.className='category-arrow';arrow.setAttribute('aria-hidden','true');arrow.textContent='▾';
  const label=document.createElement('span');label.textContent=cat;
  const count=document.createElement('span');count.className='category-count';count.textContent=categoryTasks.length+'作業';
  const rows=document.createElement('div');rows.className='category-rows';rows.id='category-rows-'+index;rows.hidden=collapsedCategories.has(cat);
  toggle.setAttribute('aria-expanded',String(!rows.hidden));toggle.setAttribute('aria-controls',rows.id);
  section.setAttribute('aria-labelledby',toggle.id);
  toggle.append(arrow,label,count);heading.append(toggle);section.append(heading,rows);gantt.append(section);
  toggle.addEventListener('click',()=>{
   rows.hidden=!rows.hidden;toggle.setAttribute('aria-expanded',String(!rows.hidden));
   if(rows.hidden)collapsedCategories.add(cat);else collapsedCategories.delete(cat);
  });
  categoryTasks.forEach(t=>{
   const row=document.createElement('div');row.className='gantt-row';
   const btn=document.createElement('button');btn.type='button';btn.className='task-btn';
   const dot=document.createElement('span');dot.className='task-dot';dot.style.background=colors[cat];dot.setAttribute('aria-hidden','true');
   const name=document.createElement('span');name.className='task-name';name.textContent=t.name;
   btn.append(dot,name);btn.setAttribute('aria-label',`${t.name}、${fmt(t.start)}から${fmt(t.end)}。日付を変更`);btn.addEventListener('click',()=>openEditor(t));
   const track=document.createElement('div');track.className='track';track.setAttribute('aria-hidden','true');
   addGrid(track);
   const bar=document.createElement('span');bar.className='bar'+(cat==='防除'?' conditional':'');bar.style.backgroundColor=colors[cat];const visibleStart=Math.max(start,core.parseDate(t.start)),visibleEnd=Math.min(end,core.parseDate(t.end)+core.DAY);bar.hidden=visibleEnd<=visibleStart;bar.style.left=pct(visibleStart)+'%';bar.style.width=Math.max(0,(visibleEnd-visibleStart)/(end-start)*100)+'%';
   track.append(bar);row.append(btn,track);rows.append(row);
  });
 });
}
$('chart-layout').addEventListener('change',()=>{if(tasks.length)render()});
$('chart-view').addEventListener('change',()=>{if(tasks.length)render()});
$('chart-month').addEventListener('change',()=>{const value=$('chart-month').value;if(!/^\d{4}-\d{2}$/.test(value)||value<'2000-01'||value>'2100-12'){render();return}chartYear=Number(value.slice(0,4));chartMonth=Number(value.slice(5))-1;render()});
$('chart-year').addEventListener('change',()=>{const value=Number($('chart-year').value);if(Number.isInteger(value)&&value>=2000&&value<=2100)chartYear=value;render()});
for(const [id,step] of [['chart-prev',-1],['chart-next',1]])$(id).addEventListener('click',()=>{if($('chart-view').value==='all')return;const d=new Date(Date.UTC(chartYear,chartMonth+($('chart-view').value==='year'?step*12:step),1));if(d.getUTCFullYear()<2000||d.getUTCFullYear()>2100)return;chartYear=d.getUTCFullYear();chartMonth=d.getUTCMonth();render()});
function createPlan(date,key='spring',vegetable='negi'){
 if(window.PlannerTemplatesLoading)throw new Error('参考工程を読み込み中です。少し待ってから作成してください。');
 const crop=Object.hasOwn(crops,vegetable)?crops[vegetable]:null;
 const profile=crop&&Object.hasOwn(crop.profiles,key)?crop.profiles[key]:null;if(!profile)throw new Error('野菜と対応する作型を選択してください。');
 const next=core.generate(date,profile.tasks);
 if(tasks.length && window.PlannerStorage && !window.PlannerStorage.mayReplace())throw new Error('作成をキャンセルしました。');
 activeTemplate=cleanTemplate(profile);focusChart(date);sowing=date;tasks=next;profileKey=key;cropKey=vegetable;editing=null;
 $('vegetable').value=vegetable;populateProfiles(vegetable);$('crop-type').value=key;$('sowing').value=date;profileHint();$('error').hidden=true;render();$('status').textContent=crop.name+'・'+profile.name+'：'+crop.dateLabel+' '+fmt(date)+' を基準に'+tasks.length+'作業の予定を作成しました。';
 window.PlannerStorage?.changed(true);
 return {baseDate:sowing,sowingDate:sowing,vegetable:cropKey,cropType:profileKey,tasks:tasks.map(({id,name,start,end,category})=>({id,name,start,end,category}))};
}
function delayPreview(){
 try{
  const ids=[...$('delay-tasks').querySelectorAll('input:checked')].map(e=>e.value);
  const next=core.shiftTasks(tasks,delayAnchor().id,$('delay-date').value,ids);
  const days=(core.parseDate($('delay-date').value)-core.parseDate(delayAnchor().start))/core.DAY;
  $('delay-preview').textContent=`${Math.abs(days)}日${days<0?'前倒し':'後ろへ移動'}：${delayAnchor().name}と${ids.length}作業。`;
  for(const label of $('delay-tasks').children){const t=next.find(t=>t.id===label.querySelector('input').value);label.querySelector('small').textContent=` → ${fmt(t.start)}〜${fmt(t.end)}`}
  $('delay-error').hidden=true;return next;
 }catch(e){$('delay-preview').textContent='';for(const el of $('delay-tasks').querySelectorAll('small'))el.textContent='';showError('delay-error',e);return null}
}
function prepareDelay(){
 const plant=delayAnchor();$('delay-current').textContent=`現在の作業期間：${fmt(plant.start)}〜${fmt(plant.end)}`;
 $('delay-date').value=core.iso(core.parseDate(plant.start)+7*core.DAY);$('delay-tasks').replaceChildren();
 for(const t of tasks.filter(t=>t.id!==plant.id&&t.start>=plant.start)){
  const label=document.createElement('label'),check=document.createElement('input'),text=document.createElement('span'),after=document.createElement('small');
  check.type='checkbox';check.value=t.id;check.checked=t.category!=='収穫';
  text.textContent=`${t.category}：${t.name}（${fmt(t.start)}〜${fmt(t.end)}）`;label.append(check,text,after);$('delay-tasks').append(label);
 }
 delayPreview();
}
$('delay-planting').addEventListener('click',()=>{
 $('delay-anchor').replaceChildren();
 for(const task of tasks){const option=document.createElement('option');option.value=task.id;option.textContent=`${task.category}：${task.name}`;$('delay-anchor').append(option)}
 $('delay-anchor').value=(tasks.find(t=>t.name==='定植')||tasks[0]).id;prepareDelay();$('delay-dialog').showModal();
});
$('delay-anchor').addEventListener('change',prepareDelay);
$('delay-date').addEventListener('input',delayPreview);$('delay-tasks').addEventListener('change',delayPreview);
$('close-delay').addEventListener('click',()=>$('delay-dialog').close());
$('delay-form').addEventListener('submit',e=>{e.preventDefault();const next=delayPreview();if(!next)return;tasks=next;render();window.PlannerStorage?.changed(false);$('status').textContent='基準作業と選択した作業を移動しました。必要な予定を保存してください。';$('delay-dialog').close()});
function openEditor(t){editing=t.id;$('edit-title').textContent=t.name;$('edit-category').textContent=t.category;$('edit-condition').textContent=t.condition;$('edit-note').textContent=t.note;$('edit-start').value=t.start;$('edit-end').value=t.end;$('edit-error').hidden=true;$('edit-dialog').showModal()}
function updateTask(id,start,end){tasks=core.update(tasks,id,start,end);render();window.PlannerStorage?.changed(false);$('status').textContent='作業の日付を更新しました。';return {id,start,end}}
function showError(id,e){$(id).textContent=e.message;$(id).hidden=false}
function downloadCsv(){const crop=crops[cropKey],profile=activeTemplate;const blob=new Blob([core.csv(tasks,sowing,profile.name,crop.name,crop.dateLabel)],{type:'text/csv;charset=utf-8;'});const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download=crop.name+'_'+profile.name+'_'+sowing+'.csv';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000)}
 $('vegetable').addEventListener('change',()=>{populateProfiles($('vegetable').value);profileHint()});
 $('crop-type').addEventListener('change',profileHint);
 $('sowing').addEventListener('input',markPending);
 $('example-date').addEventListener('click',()=>{
  const year=/^\d{4}-/.test($('sowing').value)?$('sowing').value.slice(0,4):String(new Date().getFullYear());
  $('sowing').value=year+'-'+selectedCrop().profiles[$('crop-type').value].example;markPending();
 });
 $('plan-form').addEventListener('submit',e=>{e.preventDefault();try{createPlan($('sowing').value,$('crop-type').value,$('vegetable').value)}catch(err){showError('error',err)}});
 $('edit-form').addEventListener('submit',e=>{e.preventDefault();try{updateTask(editing,$('edit-start').value,$('edit-end').value);$('edit-dialog').close()}catch(err){showError('edit-error',err)}});
 $('close-dialog').addEventListener('click',()=>$('edit-dialog').close());$('csv').addEventListener('click',downloadCsv);$('print').addEventListener('click',()=>window.print());
populateProfiles('');profileHint();$('save-plan').disabled=true;$('save-copy').disabled=true;
window.PlannerApp={
 hasPlan(){return tasks.length>0},
 snapshot(){return {schemaVersion:2,cropKey,profileKey,baseDate:sowing,dates:tasks.map(({id,start,end})=>({id,start,end})),template:structuredClone(activeTemplate)}},
 resolve:resolvePlan,
 refreshCrops(key,profile){populateCrops();$('vegetable').value=key;populateProfiles(key);$('crop-type').value=profile;profileHint()},
 refreshTemplates(){const selected=$('crop-type').value;populateProfiles($('vegetable').value);$('crop-type').value=selected;profileHint()},
 load(plan){
  const {profile,tasks:next}=resolvePlan(plan);activeTemplate=profile;
  focusChart(plan.baseDate);tasks=next;sowing=plan.baseDate;cropKey=plan.cropKey;profileKey=plan.profileKey;editing=null;
  $('vegetable').value=cropKey;populateProfiles(cropKey);$('crop-type').value=profileKey;$('sowing').value=sowing;profileHint();render();
 }
};
const context=document.modelContext;
if(context?.registerTool){
 const lifecycle=new AbortController();window.addEventListener('pagehide',()=>lifecycle.abort(),{once:true});
 const specs=[
  {name:'create_vegetable_plan',title:'野菜・作型・基準日から予定を作成',description:'静岡県東部の平地を想定した11品目の仮予定。トウモロコシ・ナス・ピーマンは定植日、ジャガイモは植付日、ほかは播種日をbaseDateに指定する。既存の修正を初期化する。',inputSchema:{type:'object',properties:{baseDate:{type:'string',format:'date'},vegetable:{type:'string',enum:Object.keys(crops)},cropType:{type:'string',enum:['spring','summer','autumn','early','summer_autumn']}},required:['baseDate','vegetable','cropType'],additionalProperties:false},annotations:{readOnlyHint:false,untrustedContentHint:false},execute(input){if(!input||typeof input.baseDate!=='string'||typeof input.vegetable!=='string'||typeof input.cropType!=='string')throw new Error('baseDate・vegetable・cropTypeが必要です');return createPlan(input.baseDate,input.cropType,input.vegetable)}},
  {name:'update_vegetable_task_dates',title:'作成済みの野菜の作業日を変更',description:'現在の予定の作業IDを指定して日付を更新し、ガントチャートと主要予定に反映する。',inputSchema:{type:'object',properties:{taskId:{type:'string'},startDate:{type:'string',format:'date'},endDate:{type:'string',format:'date'}},required:['taskId','startDate','endDate'],additionalProperties:false},annotations:{readOnlyHint:false,untrustedContentHint:false},execute(input){if(!input)throw new Error('入力が必要です');return updateTask(input.taskId,input.startDate,input.endDate)}},
  {name:'create_negi_plan',title:'播種日と作型から作業予定を作成',description:'播種日と春まき・夏まき翌春どり・夏まき秋冬どりを指定して白ネギの仮予定を作成する。既存の日付修正を初期化する。',inputSchema:{type:'object',properties:{sowingDate:{type:'string',format:'date'},cropType:{type:'string',enum:['spring','summer','summer_autumn']}},required:['sowingDate','cropType'],additionalProperties:false},annotations:{readOnlyHint:false,untrustedContentHint:false},execute(input){if(!input||typeof input.sowingDate!=='string'||typeof input.cropType!=='string')throw new Error('sowingDateとcropTypeが必要です');return createPlan(input.sowingDate,input.cropType)}},
  {name:'update_negi_task_dates',title:'作業の日付を変更',description:'指定した作業の開始日・終了日を更新し、ガントチャートに反映する。',inputSchema:{type:'object',properties:{taskId:{type:'string'},startDate:{type:'string',format:'date'},endDate:{type:'string',format:'date'}},required:['taskId','startDate','endDate'],additionalProperties:false},annotations:{readOnlyHint:false,untrustedContentHint:false},execute(input){if(!input)throw new Error('入力が必要です');return updateTask(input.taskId,input.startDate,input.endDate)}}
 ];
 specs.forEach(spec=>{try{Promise.resolve(context.registerTool(spec,{signal:lifecycle.signal})).catch(()=>{})}catch{}});
}
})();
