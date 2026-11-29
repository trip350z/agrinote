(()=>{
'use strict';
const token=document.querySelector('meta[name="planner-csrf"]')?.content;
if(!token||!window.PlannerApp)return;
const $=id=>document.getElementById(id),app=window.PlannerApp;
let id=null,revision=0,dirty=false,busy=false,version=0,offset=0;
const comparisonSelection=new Set();
function comparisonState(){$('compare-plans').disabled=busy||comparisonSelection.size<2;$('compare-count').textContent=comparisonSelection.size+'件選択'}
const message=text=>{$('save-status').textContent=text};
function mayReplace(){return !busy&&(!dirty||confirm('保存していない変更を破棄して予定を切り替えますか？'))}
window.PlannerStorage={mayReplace,changed(fresh){version++;dirty=true;if(fresh){id=null;revision=0;$('plan-title').value=''}message('未保存の変更があります。保存した予定は全ユーザーで共有します。')}};
$('saved-plans').hidden=false;
$('plan-title').addEventListener('input',()=>window.PlannerStorage.changed(false));
function lock(value){busy=value;for(const name of ['save-plan','save-copy','browse-plans','more-plans'])$(name).disabled=value||(['save-plan','save-copy'].includes(name)&&!app.hasPlan());comparisonState()}
async function request(url,body){
 const response=await fetch(url,{method:body?'POST':'GET',credentials:'same-origin',headers:body?{'Content-Type':'application/json','X-CSRF-Token':token}:{},body:body?JSON.stringify(body):undefined});
 let data;try{data=await response.json()}catch{throw new Error('サーバーから応答を取得できません。編集は残っています。CSVで退避できます。')}
 if(!response.ok)throw new Error(data.error||'保存先を利用できません。');return data;
}
function newId(){return Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('')}
async function save(copy){
 if(busy)return;
 if(!app.hasPlan()){message('予定を作成するか保存済みの予定を開いてください。');return}
 const title=$('plan-title').value.trim();if(!title){message('予定名を入力してください。');$('plan-title').focus();return}
 // Retain the ID when a response is lost, so retrying a new save cannot duplicate it.
 if(copy||!id){id=newId();revision=0}
 const sentVersion=version,body={id,revision,title,plan:app.snapshot()};lock(true);message('保存しています…');
 try{const {saved}=await request('../planner_api.php?resource=plans',body);revision=saved.revision;dirty=version!==sentVersion;message(dirty?'保存しました。その後の変更はまだ保存されていません。':`保存しました（更新者：${saved.updatedBy} / ${new Date(saved.updatedAt).toLocaleString('ja-JP')}）。`)}
 catch(e){dirty=true;message(e.message)}finally{lock(false)}
}
async function load(savedId){
 if(!mayReplace())return;lock(true);$('list-status').textContent='読み込んでいます…';const before=version;
 try{const {saved}=await request('../planner_api.php?resource=plans&id='+encodeURIComponent(savedId));
  if(version!==before&&!confirm('読み込み中の変更を破棄して保存予定を開きますか？'))return;
  app.load(saved.plan);id=saved.id;revision=saved.revision;$('plan-title').value=saved.title;dirty=false;version++;
  message(`読み込みました（更新者：${saved.updatedBy} / ${new Date(saved.updatedAt).toLocaleString('ja-JP')}）。`);$('plans-dialog').close();
 }catch(e){$('list-status').textContent=e.message}finally{lock(false)}
}
async function list(reset){
 if(busy)return;if(reset){comparisonSelection.clear();comparisonState();offset=0;$('plans-list').replaceChildren();$('plans-dialog').showModal()}
 lock(true);$('list-status').textContent='一覧を取得しています…';
 try{const data=await request('../planner_api.php?resource=plans&offset='+offset);
  for(const plan of data.plans){const button=document.createElement('button');button.type='button';button.className='saved-plan-row';
   button.textContent=`${plan.title} — ${window.VEGETABLE_CROPS[plan.cropKey]?.name||plan.cropKey} / ${plan.baseDate} / 更新者：${plan.updatedBy}`;
   button.addEventListener('click',()=>load(plan.id));
   const entry=document.createElement('div');entry.className='saved-plan-entry';const check=document.createElement('input');check.type='checkbox';check.className='compare-select';check.setAttribute('aria-label',plan.title+'を比較に選択');check.checked=comparisonSelection.has(plan.id);
   check.addEventListener('change',()=>{if(check.checked){if(comparisonSelection.size>=10){check.checked=false;$('list-status').textContent='一度に比較できる予定は10件までです。';return}comparisonSelection.add(plan.id)}else comparisonSelection.delete(plan.id);comparisonState()});
   entry.append(check,button);$('plans-list').append(entry)}
  offset+=data.plans.length;$('more-plans').hidden=!data.hasMore;$('list-status').textContent=offset?`${offset}件を表示。全ユーザーの共有予定です。`:'保存された予定はありません。';
 }catch(e){$('list-status').textContent=e.message}finally{lock(false)}
}
function renderComparison(savedPlans){
 const core=window.NegiSchedule;
 const plans=savedPlans.map(saved=>{
  const crop=window.VEGETABLE_CROPS[saved.plan.cropKey],{profile,tasks}=app.resolve(saved.plan);
  return {saved,crop,profile,tasks};
 });
 const lo=Math.min(...plans.flatMap(p=>p.tasks.map(t=>core.parseDate(t.start)))),hi=Math.max(...plans.flatMap(p=>p.tasks.map(t=>core.parseDate(t.end))));
 const first=new Date(lo),last=new Date(hi),start=Date.UTC(first.getUTCFullYear(),first.getUTCMonth(),1),end=Date.UTC(last.getUTCFullYear(),last.getUTCMonth()+1,1);
 const count=(last.getUTCFullYear()-first.getUTCFullYear())*12+last.getUTCMonth()-first.getUTCMonth()+1;
 const pct=n=>(n-start)/(end-start)*100;
 const months=Array.from({length:count},(_,i)=>new Date(Date.UTC(first.getUTCFullYear(),first.getUTCMonth()+i,1)));
 const chart=$('compare-chart');chart.replaceChildren();chart.style.minWidth=Math.max(900,260+count*55)+'px';$('compare-details').replaceChildren();
 $('compare-period').textContent=`${plans.length}件を比較：${core.iso(start)} 〜 ${core.iso(end-core.DAY)}`;
 const header=document.createElement('div');header.className='gantt-header';const heading=document.createElement('div');heading.className='gantt-heading';heading.textContent='保存予定';const axis=document.createElement('div');axis.className='months';
 months.forEach((m,i)=>{const label=document.createElement('span');label.className='month-label';label.style.left=pct(m.getTime())+'%';if(i===0||m.getUTCMonth()===0){label.classList.add('year');const year=document.createElement('b');year.textContent=m.getUTCFullYear()+'年';label.append(year)}label.append(document.createTextNode(m.getUTCMonth()+1+'月'));axis.append(label)});header.append(heading,axis);chart.append(header);
 for(const {saved,crop,profile,tasks} of plans){
  const row=document.createElement('div');row.className='gantt-row compare-row';const name=document.createElement('div');name.className='compare-plan-name';const title=document.createElement('strong');title.textContent=saved.title;const info=document.createElement('p');info.className='small';info.textContent=`${crop.name}・${profile.name} / ${crop.dateLabel} ${saved.plan.baseDate} / 更新者 ${saved.updatedBy}`;name.append(title,info);
  const track=document.createElement('div');track.className='track';for(const m of months)for(const day of [1,11,21]){const line=document.createElement('i');line.className='gridline'+(day===1?'':' ten-day-line');line.style.left=pct(Date.UTC(m.getUTCFullYear(),m.getUTCMonth(),day))+'%';track.append(line)}
  const details=document.createElement('details'),summary=document.createElement('summary'),list=document.createElement('ul');summary.textContent=saved.title+'：作業と日付';details.append(summary,list);$('compare-details').append(details);
  const lanes=[];
  for(const t of [...tasks].sort((a,b)=>a.start.localeCompare(b.start)||a.id.localeCompare(b.id))){
   let hash=0;for(const char of t.name)hash=(hash*31+char.codePointAt(0))>>>0;const color=`hsl(${hash%360} 58% 35%)`;
   const left=core.parseDate(t.start),right=core.parseDate(t.end)+core.DAY;let lane=lanes.findIndex(v=>v<=left);if(lane<0)lane=lanes.length;lanes[lane]=right;
   const bar=document.createElement('span');bar.className='single-task-bar';bar.style.backgroundColor=color;bar.style.left=pct(left)+'%';bar.style.width=(right-left)/(end-start)*100+'%';bar.style.top=(8+lane*20)+'px';bar.title=`${t.name}：${t.start}〜${t.end}`;bar.textContent=t.name;bar.setAttribute('aria-hidden','true');track.append(bar);
   const item=document.createElement('li'),swatch=document.createElement('span');swatch.className='compare-swatch';swatch.style.backgroundColor=color;item.append(swatch,document.createTextNode(`${t.category}：${t.name} ${t.start}〜${t.end}`));list.append(item);
  }
  track.style.height=Math.max(60,16+lanes.length*20)+'px';row.append(name,track);chart.append(row);
 }
}
$('compare-plans').addEventListener('click',async()=>{
 if(busy||comparisonSelection.size<2)return;lock(true);$('list-status').textContent='比較する予定を読み込んでいます…';
 try{const results=await Promise.all([...comparisonSelection].map(id=>request('../planner_api.php?resource=plans&id='+encodeURIComponent(id))));renderComparison(results.map(r=>r.saved));$('plans-dialog').close();$('compare-dialog').showModal();document.body.classList.add('comparing');$('list-status').textContent='比較する予定を変更できます。'}catch(e){$('list-status').textContent=e.message}finally{lock(false)}
});
$('close-compare').addEventListener('click',()=>$('compare-dialog').close());
$('compare-dialog').addEventListener('close',()=>{document.body.classList.remove('comparing');$('plans-dialog').showModal()});
$('print-compare').addEventListener('click',()=>window.print());
$('send-to-schedule').addEventListener('click',()=>{if(busy||!id||dirty||revision<1){message('取り込む前に予定名を付けて保存してください。変更した場合はもう一度保存が必要です。');return;}window.open('../work_schedule.php?import='+encodeURIComponent(id),'_blank','noopener')});
$('save-plan').addEventListener('click',()=>save(false));$('save-copy').addEventListener('click',()=>save(true));
$('browse-plans').addEventListener('click',()=>list(true));$('more-plans').addEventListener('click',()=>list(false));$('close-plans').addEventListener('click',()=>$('plans-dialog').close());
window.addEventListener('beforeunload',event=>{if(dirty||busy){event.preventDefault();event.returnValue=''}});
document.querySelector('.session-controls')?.addEventListener('submit',event=>{if(!mayReplace())event.preventDefault();else dirty=false});
})();
