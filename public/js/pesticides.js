(()=>{
'use strict';

const filters = document.querySelector('#filters');
const results = document.querySelector('#results');
const status = document.querySelector('#status');
const detail = document.querySelector('#details');
const prev = document.querySelector('#prev');
const next = document.querySelector('#next');
let searchParams = new URLSearchParams();
let page = 1;
let searchRequest;
let detailRequest;
const display = value => String(value ?? '').replace(/[｡-ﾟ]+/g, part => part.normalize('NFKC'));
const append = (parent, tag, value) => {
  const node = document.createElement(tag);
  node.textContent = display(value);
  parent.append(node);
  return node;
};

async function getJson(url, signal) {
  const response = await fetch(url, {signal});
  const data = await response.json();
  if (!response.ok) throw new Error(data.error || 'データを取得できませんでした。');
  return data;
}

function addDetails(parent, title, row) {
  append(parent, 'h3', title);
  const list = append(parent, 'dl', '');
  for (const [key, value] of Object.entries(row)) {
    append(list, 'dt', key);
    append(list, 'dd', value === '' ? '—' : value);
  }
}

async function showDetails(row) {
  detailRequest?.abort();
  const request = detailRequest = new AbortController();
  document.querySelector('#detailTitle').textContent = display(row['農薬の名称']);
  const content = document.querySelector('#detailContent');
  content.replaceChildren();
  addDetails(content, '適用情報', row);
  const registration = append(content, 'div', '登録情報を読み込み中…');
  detail.showModal();
  try {
    const products = await getJson('pesticide_api.php?action=product&id=' + row['登録番号'], request.signal);
    registration.replaceChildren();
    products.forEach((product, i) => addDetails(
      registration, products.length === 1 ? '登録情報' : '登録情報 ' + (i + 1), product
    ));
  } catch (error) {
    if (!request.signal.aborted) registration.textContent = '登録情報を取得できませんでした。';
  }
}

function addResult(row) {
  const tr = results.insertRow();
  const cell = (main, sub) => {
    const td = tr.insertCell();
    td.textContent = display(main || '—');
    if (sub) append(td, 'small', sub);
    return td;
  };
  cell(row['農薬の名称'], '登録番号 ' + row['登録番号'] + ' ／ ' + row['用途']);
  cell(row['作物名'], row['適用場所']);
  cell(row['適用病害虫雑草名'] || row['使用目的'], row['適用病害虫雑草名'] ? row['使用目的'] : '');
  cell(row['希釈倍数使用量'], row['散布液量']);
  cell(row['使用時期'], row['本剤の使用回数']);
  const button = append(tr.insertCell(), 'button', '詳細');
  button.className = 'detail';
  button.addEventListener('click', () => showDetails(row));
  const register=append(tr.lastElementChild,'button','日報マスタへ登録');register.type='button';register.className='master-import-button';register.addEventListener('click',()=>openMasterImport(row));
}

async function search(requestedPage) {
  searchRequest?.abort();
  const request = searchRequest = new AbortController();
  searchParams.set('page', requestedPage);
  status.textContent = '検索中…';
  prev.disabled = next.disabled = true;
  results.replaceChildren();
  document.querySelector('#page').textContent = '';
  try {
    const data = await getJson('pesticide_api.php?action=search&' + searchParams, request.signal);
    page = data.page;
    status.textContent = data.total === 0 ? '条件に一致する適用情報はありません。' :
      '適用情報 ' + data.total.toLocaleString('ja-JP') + ' 件';
    data.rows.forEach(addResult);
    document.querySelector('#page').textContent = data.pages > 1 ? page + ' / ' + data.pages : '';
    prev.disabled = page <= 1;
    next.disabled = page >= data.pages;
  } catch (error) {
    if (!request.signal.aborted) status.textContent = error.message;
  }
}

filters.addEventListener('submit', event => {
  event.preventDefault();
  searchParams = new URLSearchParams(new FormData(filters));
  search(1);
});
filters.addEventListener('reset', () => {
  searchParams = new URLSearchParams();
  search(1);
});
prev.addEventListener('click', () => search(page - 1));
next.addEventListener('click', () => search(page + 1));
detail.addEventListener('close', () => detailRequest?.abort());
const importDialog=document.getElementById('master-import-dialog');
const importStatus=document.getElementById('master-import-status');
const importForm=document.getElementById('master-import-form');
let importRow=null,importBusy=false;
function openMasterImport(row){
 importRow=row;document.getElementById('master-import-product').textContent=display(row['農薬の名称'])+' ／ 登録番号 '+row['登録番号'];
 document.getElementById('master-import-reference').textContent='選択した適用：'+display(row['作物名'])+' ／ 希釈倍数・使用量：'+display(row['希釈倍数使用量'])+' ／ 使用方法：'+display(row['使用方法']);
 document.getElementById('master-import-target').value=(row['用途']||'').includes('除草')?'weed':'pesticide';
 document.getElementById('master-import-name').value=display(row['農薬の名称']);
 document.getElementById('master-import-dilution').value='';document.getElementById('master-import-unit').value='';
 document.getElementById('master-import-save').disabled=false;document.getElementById('master-import-link').hidden=true;importStatus.textContent='';importDialog.showModal();
}
function closeImport(){if(!importBusy)importDialog.close()}
 document.getElementById('master-import-close').addEventListener('click',closeImport);importDialog.addEventListener('cancel',event=>{if(importBusy)event.preventDefault()});
 importForm.addEventListener('submit',async event=>{
 event.preventDefault();if(importBusy||!importRow)return;
 const dilution=document.getElementById('master-import-dilution').value;
 const payload={registration:Number(importRow['登録番号']),target:document.getElementById('master-import-target').value,name:document.getElementById('master-import-name').value.trim(),dilution:dilution===''?null:Number(dilution),unit:document.getElementById('master-import-unit').value};
 importBusy=true;const controls=[...importForm.querySelectorAll('input,select,button')];controls.forEach(el=>el.disabled=true);importStatus.textContent='マスタに登録しています…';let completed=false;
 try{const response=await fetch('pesticide_master_import.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name="pesticide-csrf"]').content},body:JSON.stringify(payload)});const data=await response.json();if(!response.ok)throw Error(data.error||'登録できませんでした。');
 const saved=data.saved;importStatus.textContent=(saved.existing?'登録済みのマスタです。':'マスタに登録しました。')+' ID：'+saved.id+' ／ '+saved.name;completed=true;
 const link=document.getElementById('master-import-link');link.href='master.php?m='+saved.target;link.target='_blank';link.rel='noopener';link.textContent=(saved.target==='weed'?'除草剤':'農薬')+'マスタを開く';link.hidden=false;
 }catch(error){importStatus.textContent=error.message||'応答を取得できませんでした。再実行しても同じ製品は重複登録されません。'}
 finally{importBusy=false;controls.forEach(el=>el.disabled=false);document.getElementById('master-import-save').disabled=completed}
 });
search(1);

})();
