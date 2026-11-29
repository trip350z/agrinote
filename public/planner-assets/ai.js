(()=>{
'use strict';
if(!window.PlannerApp)return;
const $=id=>document.getElementById(id),token=document.querySelector('meta[name="planner-csrf"]').content;
let generating=false,settingsBusy=false,providerSettings={};
async function api(body){
 const response=await fetch('../planner_ai.php',{method:body?'POST':'GET',credentials:'same-origin',headers:body?{'Content-Type':'application/json','X-CSRF-Token':token}:{},body:body?JSON.stringify(body):undefined});
 let data;try{data=await response.json()}catch{throw Error('応答を受け取れませんでした。時間をおいて再実行してください。')}
 if(!response.ok)throw Error(data.error||'AI機能を利用できません。');return data;
}
function providerFields(){const provider=$('ai-provider').value,item=providerSettings[provider]||{model:provider==='gemini'?'gemini-3.5-flash-lite':'gpt-5-mini',searchProvider:provider==='openai'?'openai':'tavily'};$('ai-model').value=item.model;for(const option of $('ai-search-provider').options)option.hidden=provider==='openai'?option.value!=='openai':option.value==='openai';$('ai-search-provider').value=provider==='openai'?'openai':item.searchProvider;$('ai-search-provider').disabled=provider==='openai';$('ai-api-key').value=''}
async function settings(){const data=await api();providerSettings=data.providers;const name=data.provider==='gemini'?'Gemini':'OpenAI',mode={none:'検索なし・出典未確認の参考案',tavily:'Tavily検索',google:'Google検索',openai:'OpenAI検索'}[data.searchProvider];$('ai-connection-status').textContent=data.configured?`${name}設定済み / ${data.model} / ${mode}`:'APIキーが未設定です。管理者が「AI設定」から登録してください。';$('open-ai-settings').hidden=!data.admin;$('ai-provider').value=data.provider;providerFields();$('ai-tavily-status').textContent=data.tavilyConfigured?'Tavily APIキーは登録済みです。':'Tavily APIキーは未登録です。';$('ai-generate').disabled=!data.configured||(data.searchProvider==='tavily'&&!data.tavilyConfigured);$('ai-generate').textContent=data.webSearch?'情報を検索して工程案を作成':'工程の参考案を作成';$('ai-generation-notice').textContent=`入力内容を${name}${data.searchProvider==='tavily'?'とTavily':''}に送信します。${data.webSearch?(data.searchProvider==='tavily'?'Tavilyの基本検索を1回使い、その結果をGeminiで工程案にまとめます。':'検索機能を使用します。')+'両サービスの利用枠・課金設定を確認してください。':'ウェブ検索は行いません。AIの知識から作る出典未確認の参考案です。'}地域・品種・生育に合わせて内容を確認してください。`;return data}
$('ai-provider').addEventListener('change',providerFields);
settings().catch(e=>{$('ai-connection-status').textContent=e.message});
function target(){const crop=window.VEGETABLE_CROPS[$('ai-crop').value];$('ai-crop-name').disabled=!!crop;$('ai-date-label').disabled=!!crop;if(crop){$('ai-crop-name').value=crop.name;$('ai-date-label').value=crop.dateLabel}}
$('ai-crop').addEventListener('change',target);
$('open-ai-create').addEventListener('click',()=>{
 $('ai-crop').replaceChildren();const blank=document.createElement('option');blank.value='';blank.textContent='新しい品目';$('ai-crop').append(blank);
 for(const [key,crop] of Object.entries(window.VEGETABLE_CROPS)){const option=document.createElement('option');option.value=key;option.textContent=crop.name;$('ai-crop').append(option)}
 $('ai-crop').value=$('vegetable').value;target();$('ai-create-dialog').showModal();settings().catch(e=>{$('ai-create-status').textContent=e.message});
});
function closeCreate(){if(!generating)$('ai-create-dialog').close()}
$('close-ai-create').addEventListener('click',closeCreate);$('ai-create-dialog').addEventListener('cancel',e=>{if(generating)e.preventDefault()});
$('ai-create-form').addEventListener('submit',async e=>{
 e.preventDefault();if(generating)return;
 const input={cropKey:$('ai-crop').value,cropName:$('ai-crop-name').value.trim(),dateLabel:$('ai-date-label').value,region:$('ai-region').value.trim(),variety:$('ai-variety').value.trim(),profileName:$('ai-profile-name').value.trim(),conditions:$('ai-conditions').value.trim()};
 generating=true;const controls=[...$('ai-create-form').querySelectorAll('input,select,textarea,button')];controls.forEach(el=>el.disabled=true);$('ai-create-status').textContent='工程案を作成しています。最大で約4分かかります。';
 try{const {draft,model}=await api({action:'generate',...input});$('ai-create-dialog').close();window.PlannerTemplates.openDraft({input,sources:draft.sources,unverifiedSources:draft.unverifiedSources===true,searchSuggestions:draft.searchSuggestions||'',model,requestId:Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('')},draft.template);$('ai-create-status').textContent=''}
 catch(error){$('ai-create-status').textContent=error.message}
 finally{generating=false;controls.forEach(el=>el.disabled=false);target()}
});
$('open-ai-settings').addEventListener('click',()=>{$('ai-api-key').value='';$('ai-tavily-key').value='';$('ai-settings-dialog').showModal()});
$('close-ai-settings').addEventListener('click',()=>{if(!settingsBusy){$('ai-api-key').value='';$('ai-tavily-key').value='';$('ai-settings-dialog').close()}});
$('ai-settings-dialog').addEventListener('cancel',e=>{if(settingsBusy)e.preventDefault();else {$('ai-api-key').value='';$('ai-tavily-key').value=''}});
$('ai-settings-form').addEventListener('submit',async e=>{
 e.preventDefault();if(settingsBusy)return;settingsBusy=true;$('save-ai-settings').disabled=true;
 try{await api({action:'settings',provider:$('ai-provider').value,searchProvider:$('ai-search-provider').value,tavilyApiKey:$('ai-tavily-key').value.trim(),apiKey:$('ai-api-key').value.trim(),model:$('ai-model').value.trim()});$('ai-api-key').value='';$('ai-tavily-key').value='';await settings();$('ai-settings-status').textContent='設定を保存しました。'}catch(error){$('ai-settings-status').textContent=error.message}finally{settingsBusy=false;$('save-ai-settings').disabled=false}
});
window.PlannerAI={async register(context,template){
 const response=await api({action:'register',...context.input,requestId:context.requestId,template,sources:context.sources,unverifiedSources:context.unverifiedSources===true,searchSuggestions:context.searchSuggestions||''});
 Object.assign(window.VEGETABLE_CROPS,response.crops);window.PlannerApp.refreshCrops(response.saved.cropKey,response.saved.profileKey);return response.saved;
}};
window.addEventListener('beforeunload',e=>{if(generating){e.preventDefault();e.returnValue=''}});
})();
