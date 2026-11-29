(()=>{
'use strict';
let current=null;
const content=document.getElementById('detail-modal-content'),overlay=document.getElementById('detail-modal-overlay');
const modes={planned:'予定',done:'完了',cancelled:'中止'};
function append(parent,tag,text,className){const element=document.createElement(tag);element.textContent=text;if(className)element.className=className;parent.append(element);return element}
async function json(url,signal){const response=await fetch(url,{signal,credentials:'same-origin',cache:'no-store'});const data=await response.json();if(!response.ok)throw Error(data.error||'読み込めませんでした。');return data}
window.openDetailModal=async function(date){
 current?.abort();const request=current=new AbortController();content.replaceChildren();content.textContent='読み込み中…';document.getElementById('home-calendar-detail-title').textContent=date+' の予定・実績';overlay.style.display='flex';
 const view=document.getElementById('home-calendar-view').value,status=document.getElementById('home-calendar-status').value;
 const query=new URLSearchParams({from:date,to:date,status});
 const jobs=[view==='schedule'?Promise.resolve(null):json('work_log_api.php?date='+encodeURIComponent(date),request.signal),view==='log'?Promise.resolve(null):json('work_schedule_api.php?'+query,request.signal)];
 const [logs,planned]=await Promise.allSettled(jobs);if(request.signal.aborted)return;content.replaceChildren();
 const actions=append(content,'div','','home-detail-actions');const calendar=append(actions,'a','作業予定を編集する','btn-secondary');calendar.href='work_schedule.php?date='+encodeURIComponent(date);const journal=append(actions,'a','作業日報を開く','btn-secondary');journal.href='work_log.php';
 if(view!=='log'){
  const section=append(content,'section','','home-detail-section');append(section,'h3','作業予定');
  if(planned.status==='rejected')append(section,'p','予定を読み込めませんでした。時間をおいて再実行してください。');
  else{const events=planned.value.events;if(!events.length)append(section,'p','この日に該当する予定はありません。');for(const event of events){const card=append(section,'article','','home-detail-event');append(card,'h4',event.title+'（'+modes[event.task_status]+'）');append(card,'p','作付け：'+(event.plan_name||''));append(card,'p',event.start_date+' 〜 '+event.end_date+' ／ '+event.category);if(event.task_condition)append(card,'p','実施条件：'+event.task_condition);if(event.note)append(card,'p',event.note);}}
 }
 if(view!=='schedule'){
  const section=append(content,'section','','home-detail-section');append(section,'h3','日報の実績');
  if(logs.status==='rejected')append(section,'p','実績を読み込めませんでした。時間をおいて再実行してください。');
  else{if(!logs.value.length)append(section,'p','この日の実績はまだ記録されていません。');for(const log of logs.value){const card=append(section,'article','','home-detail-log');append(card,'h4',log.PLAN_NAME||'作業記録');append(card,'p','作業項目：'+(log.WORK_NAME||''));append(card,'p','天気：'+(log.WEATHER||'未記録')+' ／ 気温：'+(log.TEMP??'未記録'));if(log.MEMO)append(card,'p',log.MEMO);
   for(const [key,label]of [['FERTILIZER','施肥'],['PESTICIDE','農薬散布'],['WEED','除草']]){const rows=log[key]||[];if(!rows.length)continue;append(card,'h5',label);for(const row of rows)append(card,'p',key==='FERTILIZER'?`${row.NAME} ${row.AMOUNT??''}${row.UNIT||''}`:`${row.NAME} ／ 散布量：${row.SPRAY_AMOUNT??''}L ／ 使用量：${row.USED_AMOUNT??''}${row.UNIT||''}`);}
  }}
 }
};
window.closeDetailModal=function(){current?.abort();overlay.style.display='none'};
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&overlay.style.display==='flex')window.closeDetailModal()});
})();
