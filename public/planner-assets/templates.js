(()=>{
'use strict';
const token=document.querySelector('meta[name="planner-csrf"]')?.content;if(!token||!window.PlannerApp)return;
const $=id=>document.getElementById(id),crops=window.VEGETABLE_CROPS,versions=new Map();
let draft=null,selectedCrop='',selectedProfile='',revision=0,dirty=false,busy=false,draftContext=null;
const status=text=>{$('template-status').textContent=text};
async function api(body){const r=await fetch('../planner_api.php?resource=templates',{method:body?'POST':'GET',credentials:'same-origin',headers:body?{'Content-Type':'application/json','X-CSRF-Token':token}:{},body:body?JSON.stringify(body):undefined});let data;try{data=await r.json()}catch{throw Error('工程DBの応答を取得できません。ログイン・サーバー設定を確認してください。')}if(!r.ok)throw Error(data.error||'工程を取得できません。');return data}
function apply(entry){crops[entry.cropKey].profiles[entry.profileKey]=structuredClone(entry.template);versions.set(entry.cropKey+'/'+entry.profileKey,entry.revision)}
async function refresh(){const data=await api();for(const entry of data.templates)if(crops[entry.cropKey]?.profiles[entry.profileKey])apply(entry);window.PlannerApp.refreshTemplates();$('template-load-status').textContent='すべての栽培スケジュールをDBから読み込みました。'}
function updateButton(){$('edit-template').disabled=busy||!crops[$('vegetable').value]?.profiles[$('crop-type').value]}
$('edit-template').hidden=false;updateButton();$('vegetable').addEventListener('change',updateButton);$('crop-type').addEventListener('change',updateButton);
window.PlannerTemplatesLoading=true;
const createButton=$('plan-form').querySelector('button[type=submit]');createButton.disabled=true;
refresh().then(()=>{window.PlannerTemplatesLoading=false;createButton.disabled=false}).catch(e=>{$('template-load-status').textContent=e.message+' 再読み込みしてください。'});
function choices(){for(const [id,value,harvest] of [['tpl-milestone',draft.milestoneId,false],['tpl-harvest',draft.harvestId,true]]){const select=$(id);select.replaceChildren();for(const t of draft.tasks){if(harvest&&t.category!=='収穫')continue;const option=document.createElement('option');option.value=t.id;option.textContent=t.name;select.append(option)}select.value=value}}
function tasksUI(){
 const list=$('template-task-list');list.replaceChildren();
 for(const task of draft.tasks){const box=document.createElement('fieldset');box.className='template-task';box.dataset.taskId=task.id;const legend=document.createElement('legend');legend.textContent='工程 '+(draft.tasks.indexOf(task)+1);box.append(legend);
  for(const [key,label,type,max] of [['name','作業名','text',120],['category','区分','select'],['startOffset','開始（日後）','number'],['endOffset','終了（日後）','number'],['condition','実施条件','text',500],['note','注意事項','textarea',2000]]){
   const wrapper=document.createElement('label');wrapper.textContent=label;const input=document.createElement(type==='select'?'select':type==='textarea'?'textarea':'input');input.dataset.field=key;
   if(type==='select')for(const category of ['栽培','除草','防除','収穫']){const option=document.createElement('option');option.value=category;option.textContent=category;input.append(option)}
   if(type==='text'||type==='number')input.type=type;if(max)input.maxLength=max;if(type==='number'){input.min=-1825;input.max=1825;input.step=1;input.required=true}if(key==='name')input.required=true;
   input.value=task[key];input.addEventListener('input',()=>{task[key]=type==='number'?(input.value===''?null:Number(input.value)):input.value;dirty=true;if(key==='name'||key==='category')choices()});wrapper.append(input);box.append(wrapper);
  }
  const remove=document.createElement('button');remove.type='button';remove.textContent='この工程を削除';remove.addEventListener('click',()=>{if(draft.tasks.length===1){status('最低1件の工程が必要です。');return}draft.tasks=draft.tasks.filter(t=>t!==task);dirty=true;tasksUI();choices()});box.append(remove);list.append(box);
 }
}
function fill(){for(const [id,key] of [['tpl-name','name'],['tpl-example','example'],['tpl-hint','hint'],['tpl-note','note'],['tpl-milestone-label','milestoneLabel']])$(id).value=draft[key];$('tpl-months').value=draft.months.join(',');tasksUI();choices();status(revision?'保存版 '+revision+' を編集しています。':'標準工程です。保存するとDBに登録されます。');$('template-context').textContent=(draftContext?draftContext.input.cropName:crops[selectedCrop].name)+' / '+draft.name;
$('template-heading').textContent=draftContext?'AI作成案の確認・編集':'参考工程の編集';$('ai-review-label').hidden=!draftContext;$('ai-reviewed').required=!!draftContext;$('ai-reviewed').checked=false;$('template-sources').replaceChildren();
if(draftContext){$('ai-review-text').textContent=draftContext.unverifiedSources?'出典が未確認であることと工程内容を確認しました':'出典と工程の内容を確認しました';for(const source of draftContext.sources){const a=document.createElement('a');a.href=source.url;a.textContent=source.title;a.target='_blank';a.rel='noopener noreferrer';$('template-sources').append(a,document.createElement('br'))}status(draftContext.unverifiedSources?'ウェブ検索を使わずAIの知識から作成した参考案です。出典は未確認です。地域・品種に合うか確認してください。':'AIが作成した案です。出典と工程を確認し、必要な修正をしてから保存してください。');if(draftContext.searchSuggestions){const frame=document.createElement('iframe');frame.title='Google検索の関連情報';frame.setAttribute('sandbox','allow-popups allow-popups-to-escape-sandbox');frame.srcdoc="<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src https: data:; font-src https:;\">"+draftContext.searchSuggestions;$('template-sources').append(frame);}}
dirty=false}
$('edit-template').addEventListener('click',async()=>{draftContext=null;selectedCrop=$('vegetable').value;selectedProfile=$('crop-type').value;busy=true;updateButton();try{await refresh();draft=structuredClone(crops[selectedCrop].profiles[selectedProfile]);revision=versions.get(selectedCrop+'/'+selectedProfile)||0;fill();$('template-dialog').showModal()}catch(e){$('template-load-status').textContent=e.message}finally{busy=false;updateButton()}});
$('template-form').addEventListener('input',()=>dirty=true);
$('tpl-milestone').addEventListener('change',()=>{draft.milestoneId=$('tpl-milestone').value;dirty=true});$('tpl-harvest').addEventListener('change',()=>{draft.harvestId=$('tpl-harvest').value;dirty=true});
$('add-template-task').addEventListener('click',()=>{if(draft.tasks.length>=100){status('工程は100件までです。');return}draft.tasks.push({id:'u_'+crypto.randomUUID().replaceAll('-',''),name:'新しい作業',category:'栽培',startOffset:0,endOffset:0,condition:'',note:''});dirty=true;tasksUI();choices()});
function canClose(){return !busy&&(!dirty||confirm('保存していない参考工程の編集を破棄しますか？'))}
$('close-template').addEventListener('click',()=>{if(canClose()){$('template-dialog').close();dirty=false}});$('template-dialog').addEventListener('cancel',e=>{if(!canClose())e.preventDefault();else dirty=false});
window.addEventListener('beforeunload',e=>{if(dirty||busy){e.preventDefault();e.returnValue=''}});
$('template-form').addEventListener('submit',async e=>{
 e.preventDefault();if(busy)return;
 for(const [id,key] of [['tpl-name','name'],['tpl-example','example'],['tpl-hint','hint'],['tpl-note','note'],['tpl-milestone-label','milestoneLabel']])draft[key]=$(id).value;
 draft.months=$('tpl-months').value.split(/[,、\s]+/).filter(Boolean).map(Number);draft.milestoneId=$('tpl-milestone').value;draft.harvestId=$('tpl-harvest').value;
 busy=true;const controls=[...$('template-form').querySelectorAll('input,select,textarea,button')];controls.forEach(el=>el.disabled=true);status('参考工程を保存しています…');
 try{if(draftContext){if(!$('ai-reviewed').checked)throw Error('内容と出典の確認にチェックを入れてください。');await window.PlannerAI.register(draftContext,draft);dirty=false;draftContext=null;$('template-dialog').close();$('template-load-status').textContent='新しい栽培スケジュールをDBに登録しました。選択した作型で予定を作成できます。';return;}const {saved}=await api({cropKey:selectedCrop,profileKey:selectedProfile,revision,template:draft});apply(saved);revision=saved.revision;draft=structuredClone(saved.template);dirty=false;window.PlannerApp.refreshTemplates();status('保存しました（版 '+revision+'）。新しく作成する予定に反映します。');$('template-load-status').textContent='参考工程を更新しました。作成済みの予定は維持しています。'}catch(e){status(e.message)}finally{busy=false;controls.forEach(el=>el.disabled=false);updateButton()}
});
window.PlannerTemplates={openDraft(context,template){draftContext=context;selectedCrop=context.input.cropKey;selectedProfile='';revision=0;draft=structuredClone(template);fill();dirty=true;$('template-dialog').showModal()}};
})();
