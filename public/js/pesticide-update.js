(()=>{
'use strict';
const button=document.getElementById('pesticide-update'),status=document.getElementById('pesticide-update-status'),summary=document.getElementById('pesticide-data-status');
const token=document.querySelector('meta[name="pesticide-csrf"]').content;
let busy=false,timer=null,refreshing=false,lastError='';
async function refresh(){
 if(refreshing)return;refreshing=true;
 try{
  const response=await fetch('pesticide_api.php?action=status',{cache:'no-store'}),data=await response.json();if(!response.ok)throw Error(data.error);
  const release=data.dataset?.releaseDate?`${data.dataset.releaseDate} 登録反映分`:'収録版の情報は未登録です。管理者による更新後に表示します。';
  summary.textContent=`${release} ／ 農薬登録 ${data.registrations.toLocaleString('ja-JP')}件 ／ 製品情報 ${data.products.toLocaleString('ja-JP')}件 ／ 適用情報 ${data.applications.toLocaleString('ja-JP')}件`;
  if(data.updating||!busy)status.textContent=data.updating?(data.progress?.message||'更新中です。'):(lastError||data.progress?.message||'');
  if(button)button.disabled=busy||data.updating;
  clearTimeout(timer);if(busy||data.updating)timer=setTimeout(refresh,5000);
 }catch(error){summary.textContent=error.message||'データの状態を取得できません。';if(busy){clearTimeout(timer);timer=setTimeout(refresh,5000)}}finally{refreshing=false}
}
button?.addEventListener('click',async()=>{
 if(busy)return;busy=true;lastError='';button.disabled=true;status.textContent='公式データの取得を開始しています…';clearTimeout(timer);timer=setTimeout(refresh,2000);
 try{
  const response=await fetch('pesticide_update.php',{method:'POST',headers:{'X-CSRF-Token':token},credentials:'same-origin'});
  const data=await response.json();if(!response.ok)throw Error(data.error||'更新を完了できませんでした。');
  status.textContent=data.unchanged?'公式配布データは収録済みと同じです。更新は不要です。':'農薬データを更新しました。';
  document.getElementById('filters').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
 }catch(error){lastError=error.message||'応答を確認できませんでした。更新状況を確認してください。';status.textContent=lastError}
 finally{busy=false;await refresh()}
});
refresh();
})();
