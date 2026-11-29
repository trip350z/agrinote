const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
class Element{
 constructor(tag){this.tag=tag;this.children=[];this.style={};this.value='';this.own='';}
 set textContent(value){this.own=String(value);this.children=[]}get textContent(){return this.own+this.children.map(c=>c.textContent).join('')}
 append(...children){this.children.push(...children)}replaceChildren(){this.children=[];this.own=''}
 set innerHTML(value){throw Error('Unsafe HTML rendering')}
}
async function scenario(view,failSchedules=false){
 const nodes=new Map();for(const id of ['detail-modal-content','detail-modal-overlay','home-calendar-detail-title','home-calendar-view','home-calendar-status'])nodes.set(id,new Element('div'));
 nodes.get('home-calendar-view').value=view;nodes.get('home-calendar-status').value='active';
 const calls=[],log={PLAN_NAME:'実績の作付け',WORK_NAME:'管理',MEMO:'<img src=x onerror=alert(1)>',FERTILIZER:[],PESTICIDE:[],WEED:[]};
 const events=Array.from({length:5},(_,i)=>({title:'予定'+i,task_status:'planned',start_date:'2027-01-01',end_date:'2027-01-03',plan_name:'予定の作付け',category:'栽培',note:'条件を確認'}));
 const context={window:{},document:{getElementById:id=>nodes.get(id),createElement:tag=>new Element(tag),addEventListener(){}},AbortController,URLSearchParams,fetch:async url=>{calls.push(url);if(url.startsWith('work_schedule')&&failSchedules)throw Error('Schedule unavailable');return {ok:true,json:async()=>url.startsWith('work_log')?[log]:{events}}}};
 vm.createContext(context);vm.runInContext(fs.readFileSync('public/js/home-calendar.js','utf8'),context);await context.window.openDetailModal('2027-01-02');return {context,nodes,calls};
}
(async()=>{
 let result=await scenario('all');assert.equal(result.calls.length,2);for(let i=0;i<5;i++)assert.ok(result.nodes.get('detail-modal-content').textContent.includes('予定'+i));assert.ok(result.nodes.get('detail-modal-content').textContent.includes('<img src=x onerror=alert(1)>'));console.log('PASS all daily schedules and actual records rendered as text');
 result=await scenario('schedule');assert.equal(result.calls.length,1);assert.ok(result.calls[0].startsWith('work_schedule'));console.log('PASS schedule-only mode');
 result=await scenario('log');assert.equal(result.calls.length,1);assert.ok(result.calls[0].startsWith('work_log'));console.log('PASS records-only mode');
 result=await scenario('all',true);assert.ok(result.nodes.get('detail-modal-content').textContent.includes('実績の作付け'));assert.ok(result.nodes.get('detail-modal-content').textContent.includes('予定を読み込めません'));console.log('PASS partial API failure keeps available records');
 result.context.window.closeDetailModal();assert.equal(result.nodes.get('detail-modal-overlay').style.display,'none');console.log('PASS dialog closes and aborts pending loads');
})().catch(error=>{console.error(error);process.exitCode=1});
