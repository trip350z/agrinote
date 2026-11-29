/* 日数は計画用の仮設定。参考資料の栽培暦そのものを転記したものではありません。 */
(()=>{
'use strict';
const source=(title,url)=>({title,url});
const manual=(name,page)=>source(`タキイ種苗：${name}`,`https://www.takii.co.jp/tsk/manual/${page}.html`);
const row=(id,name,start,end,note='',category='栽培',condition='生育を見て実施')=>({id,name,startOffset:start,endOffset:end,category,condition,note});
const watch=(end,note)=>row('watch','病害虫の確認・防除の判断',0,end,note+'。発生状況と地域の予察を確認。薬剤を使う場合は登録条件を守る。連続散布の予定ではない','防除','巡回・必要時');
const weed=(start,end)=>row('weed','株間・畝間の除草',start,end,'小さい雑草のうちに処理し、作物の根を傷めない','除草','巡回・必要時');
const prep=(start=-21,end=-7)=>row('soil','土壌診断・圃場準備',start,end,'排水・前作・土壌診断を確認し、元肥や畝を準備する');
const harvest=(start,end,note)=>row('harvest','収穫・調製',start,end,note,'収穫','適期を確認して順次');
const p=(name,months,example,hint,note,tasks,milestoneId,milestoneLabel='定植予定')=>({name,months,example,hint,note,tasks,milestoneId,milestoneLabel,harvestId:'harvest'});

const onion=p('秋まき・翌初夏どり（中生）',[9],'09-20','9月播種 → 11月定植 → 翌5〜6月収穫の仮予定。',
 '中生の秋まき玉ねぎを想定。早生・晩生では収穫期と止め肥の時期が異なります。播種期は種袋を優先し、日長に左右されるため日付の単純な移動には限界があります。',[
 prep(),row('sow','播種',0,0,'地域と品種に合う播種期を守る。早まき・大苗による抽だいに注意'),
 row('germinate','発芽までの水分管理',0,10,'苗床の乾燥と過湿を避ける'),row('nursery','育苗・間引き',7,54,'苗の太さや葉数を確認し、混み合いを解消する'),
 row('bed','本圃の元肥・畝立て',35,48,'排水を確保。施肥量は土壌診断と品種に合わせる'),row('plant','定植',55,60,'育苗約55日の仮設定。大苗・極端な小苗を避ける'),
 row('establish','活着・欠株確認',61,75),weed(65,235),row('winter','越冬中の排水・浮き苗確認',80,165,'霜柱・乾燥・過湿を確認'),
 row('feed1','1回目の追肥判断',105,115,'中生の1月上旬を想定。葉色と生育を確認'),row('feed2','2回目の追肥判断',135,145,'中生の2月上旬を想定'),
 row('feed3','止め肥の判断',165,175,'中生の3月上旬を想定。遅肥・過剰施肥を避ける'),row('bulb','球の肥大・抽だい確認',185,240,'球の肥大と水分状態を確認する'),
 watch(260,'べと病などの病斑や葉の傷みを確認'),row('mature','倒伏・成熟確認',230,250,'自然に倒伏した株の割合と球の充実を確認'),
 harvest(240,260,'倒伏がそろってから約1週間を目安に、天気と充実を確認して収穫'),row('dry','乾燥・貯蔵準備',240,265,'収穫した分から乾燥し、雨を避けて通風を確保する')
 ],'plant');

const corn=p('春〜初夏定植・夏どり',[4,5,6],'05-10','4〜6月定植。育苗約25日の中早生スイートコーン。',
 '基準日は苗の定植日です。播種・育苗は定植前に表示します。遅霜を避け、本葉3〜4枚程度の若苗を根鉢を崩さず定植します。収穫は定植約65日後の仮設定で、品種と絹糸が出た日を優先して調整してください。',[
 prep(),row('sow','播種（育苗用）',-25,-25,'発芽に必要な温度を確保してポットなどに播種。苗を購入する場合は準備の参考'),
 row('nursery','育苗・間引き',-25,-1,'本葉1〜2枚で1本にし、大苗にしすぎない。苗購入の場合は購入先での育苗期間に相当'),
 row('bed','元肥・畝立て・必要時マルチ',-7,-1,'受粉しやすいよう複数列で配置する'),row('plant','定植',0,0,'本葉3〜4枚程度で根鉢を崩さず定植。最低気温や遅霜を確認'),
 row('establish','活着・欠株確認',1,10,'根付きと水分を確認する'),weed(7,35),
 row('feed1','1回目の追肥・土寄せ',10,18,'本葉6〜8枚を目安に判断する'),row('feed2','2回目の追肥判断',35,42,'雄穂が出るころに生育を確認'),
 row('pollinate','雄穂・絹糸・受粉の確認',40,50,'絹糸が出た日を確認し、収穫予定を調整する'),row('water','受粉期〜肥大期の水分管理',35,70,'乾燥が続くときは土壌水分を確認'),
 row('bird','収穫前の鳥獣害対策',50,72,'畑の状況に合うネットなどを検討','防除','必要時'),watch(72,'アワノメイガ類などの食害を確認'),
 row('check','試しむき・粒の成熟確認',60,67,'絹糸抽出後20〜25日程度を目安に粒を確認'),harvest(65,72,'適期は短い。粒の充実を見て収穫し、早めに利用する')
 ],'pollinate','雄穂・絹糸の確認予定');

// New profiles have separate keys so existing saved plans keep their original schedules.
const onionEarly=p('秋まき・翌春どり（早生）',[9],'09-15','9月中旬播種 → 11月上旬定植 → 翌4〜5月収穫の仮予定。',
 '早生品種を想定し、極早生とは区別しています。種袋の地域別播種期を優先してください。中生より止め肥を早め、球の肥大と倒伏を確認します。長期貯蔵には向かない品種が多いため早めに利用します。',[
 prep(),row('sow','播種',0,0,'早生品種の適期を守り、早まきによる抽だいを避ける'),
 row('germinate','発芽までの水分管理',0,10,'苗床の乾燥と過湿を避ける'),row('nursery','育苗・間引き',7,49,'苗の太さと葉数を確認し、大苗にしすぎない'),
 row('bed','本圃の元肥・畝立て',35,45,'排水を確保し、土壌診断に合わせて準備'),row('plant','定植',50,55,'育苗約50日の仮設定。苗の状態と品種の指示を優先'),
 row('establish','活着・欠株確認',56,70),weed(60,210),row('winter','越冬中の排水・浮き苗確認',75,150,'霜柱・過湿・乾燥を確認'),
 row('feed1','1回目の追肥判断',100,110,'年末〜1月上旬の仮設定。生育と葉色を見て判断'),
 row('feed2','止め肥の判断（早生）',135,145,'2月上旬の仮設定。品種の指示を優先し、遅肥を避ける'),
 row('bulb','球の肥大・抽だい確認',165,220,'春の球の肥大を確認'),watch(235,'べと病などの病斑や葉の傷みを確認'),
 row('mature','倒伏・成熟確認',205,225,'品種の収穫基準と球の充実を確認'),harvest(215,235,'倒伏と球の充実、天候を見て収穫する'),
 row('dry','乾燥・短期保管',215,240,'収穫した分から乾燥し、通風を確保。長期貯蔵を前提にしない')
 ],'plant');
const cornAutumn=p('夏定植・秋どり（抑制栽培）',[8],'08-15','8月定植 → 10月収穫の仮予定。播種・育苗は定植前に表示。',
 '基準日は定植日です。秋どりに適した品種を選び、高温期の苗の乾燥・徒長を避け、本葉3〜4枚程度の若苗で定植します。育苗20日、定植65日後から収穫する仮設定です。害虫・台風・秋の低温に注意し、絹糸が出た日と粒の成熟で調整してください。高冷地では秋の低温で成熟しない場合があります。',[
 prep(),row('sow','播種（育苗用）',-20,-20,'秋どり向け品種を選び、品種の播種適期を確認。苗購入時は参考'),
 row('nursery','育苗・間引き',-20,-1,'高温期は生育が速い。乾燥と徒長を避け、大苗になる前に定植'),
 row('bed','元肥・畝立て・排水対策',-7,-1,'受粉のため複数列で配置し、大雨時の排水を確保'),row('plant','定植',0,0,'本葉3〜4枚程度の若苗を根鉢を崩さず植え、高温・乾燥を避ける'),
 row('establish','活着・欠株確認',1,7,'高温期の水切れに注意'),weed(5,30),row('feed1','1回目の追肥・土寄せ',7,14,'本葉6〜8枚を目安に判断'),
 row('feed2','2回目の追肥判断',28,35,'雄穂の出るころの生育を確認'),row('pollinate','雄穂・絹糸・受粉の確認',35,45,'絹糸抽出日を記録して収穫予定を見直す'),
 row('water','受粉期〜肥大期の水分管理',28,75,'乾燥と大雨による過湿に注意'),row('storm','台風・倒伏対策の確認',0,75,'予報に応じて排水や支えを確認'),
 row('bird','収穫前の鳥獣害対策',50,75,'畑に合うネットなどを検討','防除','必要時'),watch(75,'アワノメイガ類などの食害を重点的に確認'),
 row('check','試しむき・粒の成熟確認',60,70,'秋の低温で成熟が遅れる場合があるため粒を直接確認'),harvest(65,75,'粒の充実を優先し、未熟・取り遅れを避ける')
 ],'pollinate','雄穂・絹糸の確認予定');

function brassica(kind,season){
 const broccoli=kind==='broccoli',spring=season==='spring',autumn=season==='autumn';
 const transplant=spring?45:30, start=autumn?185:(spring?110:100),end=start+(broccoli?20:25);
 const name=autumn?'秋まき・翌春どり':spring?'春まき・初夏どり（保温育苗）':'夏まき・秋冬どり';
 const months=autumn?[9,10]:spring?[2,3]:[7,8];
 const example=autumn?'10-01':spring?'02-20':'08-01';
 const note=autumn?'春どり向けの品種を使用。早まき・大苗での越冬による抽だいを避け、追肥は春の生育に合わせます。':spring?'春まき向け早生品種と保温育苗を想定。低温による抽だいや生育不良、高温期の品質低下に注意します。':'夏まき向け早生〜中早生品種を想定。育苗の高温・乾燥を避け、苗の状態を見て定植します。';
 const tasks=[prep(),row('sow','播種',0,0,'作型に合った品種を使用する'),row('nursery','育苗・水分と温度の管理',0,transplant-1,spring?'低温を避ける育苗設備が必要。苗を過度な低温に当てない':'温度・水分・通風を確認し、徒長を避ける'),
 row('net','防虫ネット・苗の点検',0,end,'被覆の隙間と葉裏の食害を確認','防除','巡回・必要時'),row('bed','本圃の元肥・畝立て',transplant-14,transplant-7,'前作と排水を確認。施肥量は作型と土壌診断に合わせる'),
 row('plant','定植',transplant,transplant+5,'苗の葉数と根鉢、天候を確認して実施'),row('establish','活着・補植確認',transplant+1,transplant+12),weed(transplant+7,start-10)];
 if(autumn){tasks.push(row('winter','越冬中の株・排水確認',60,140,'大苗化と過湿に注意'),row('feed1','早春の追肥判断',130,140,'春の生育再開を見て実施'),row('feed2','結球前の追肥判断',150,160,'品種と生育に合わせ、収穫前まで肥料を残しすぎない'));}
 else{tasks.push(row('feed1','1回目の追肥・軽い土寄せ',transplant+7,transplant+10,'活着と葉色を確認する'),row('feed2','2回目の追肥判断',transplant+21,transplant+28,'外葉の生育や品種に合わせて調整する'));}
 tasks.push(row('water','生育中の水分・排水確認',transplant,end,'乾燥と過湿を避ける'),watch(end,'アオムシ・コナガなどの食害や病斑を確認'),
 row('mature',broccoli?'花蕾の大きさ・締まり確認':'結球・球の締まり確認',start-15,end,broccoli?'花蕾が緩む前に収穫する。側枝収穫はこの予定に含めない':'球の締まりを確認し、取り遅れの裂球を避ける'),
 harvest(start,end,broccoli?'頂花蕾を収穫。品種と花蕾の状態を優先する':'球の締まった株から収穫する'));
 return p(name,months,example,autumn?'9〜10月播種 → 越冬 → 翌春収穫。':spring?'2〜3月播種。保温して育苗する作型。':'7〜8月播種 → 秋〜初冬収穫の仮予定。',note,tasks,'plant');
}

function summerFruit(pepper){
 const first=pepper?30:35,end=150;
 return p('春定植・夏秋どり（露地）',[5],'05-10','5月定植 → 初夏から秋まで順次収穫。購入苗を想定。',
 '基準日は定植日です。購入苗を想定し播種・育苗は含めません。遅霜がなく地温が上がってから定植し、低温・高温・草勢に応じて調整します。収穫終了日は仮設定で、秋の気温と株の状態を優先します。'+(pepper?'緑色の未熟果を収穫するピーマンを想定し、完熟パプリカとは収穫時期が異なります。':'一番果は若どりし、株の負担を抑えます。'),[
 prep(),row('seedling','苗の準備・状態確認',-14,-1,'健全な苗を準備し、老化苗や根詰まりを避ける'),
 row('bed','元肥・畝立て・マルチ',-14,-1,'排水と土壌診断を確認。連作による障害に注意'),row('plant','定植',0,0,'苗に十分吸水させ、根鉢を崩さず植える。低温時の無理な定植を避ける'),
 row('support','支柱設置・仮誘引',0,3,'風による倒伏や茎の傷みを防ぐ'),row('establish','活着・水分確認',1,10,'根付きと土壌の乾き具合を確認'),
 row('train','整枝・誘引の見直し',14,end,'品種や仕立て方に合わせ、枝の混み合いと誘引の食い込みを確認'),
 weed(7,end),row('feed','追肥の判断・草勢確認',21,end,'葉色・着果負担・元肥の効きを見て必要時に施す。帯は連続施肥を意味しない'),
 row('water','水分・排水管理',0,end,'乾燥と過湿を避ける。高温期は敷きわらなどで土壌水分を保つ'),
 row('fruit','開花・着果・果実の確認',7,end,pepper?'着果負担が大きい場合は早めの収穫を検討':'一番果は若どりし、草勢を確認'),
 watch(end,'アブラムシ・アザミウマ類・ハダニなどの食害や病斑を確認'),
 harvest(first,end,'品種に合う大きさでこまめに収穫し、取り遅れを避ける'),
 row('finish','栽培終了・残渣整理',end,end+7,'気温・株の状態で終了時期を判断し、病害のあった残渣を適切に処理')
 ],'plant');
}
const hakusai=p('夏〜初秋まき・秋冬どり',[8,9],'08-25','8月下旬〜9月上旬播種 → 9月定植 → 秋冬収穫の仮予定。',
 '中早生の秋冬どり品種を想定。種袋の地域別適期を優先し、遅まきによる不結球に注意してください。日数は仮設定で、品種の熟期・外葉の生育・結球を見て収穫日を調整します。',[
 prep(),row('sow','播種',0,0,'秋冬どり向け品種を選び、適期を守る'),row('nursery','育苗・水分と温度の管理',0,24,'高温・乾燥・徒長を避け、若苗を育てる'),
 row('bed','本圃の元肥・畝立て',10,20,'排水・土壌診断・連作履歴を確認'),row('plant','定植',25,28,'本葉4〜5枚程度を目安に苗の生育と天候を見て判断'),row('establish','活着・欠株確認',26,35),
 weed(30,60),row('feed1','1回目の追肥判断',35,40,'活着と外葉の生育を確認'),row('feed2','結球前の追肥判断',50,55,'品種・元肥・葉色に合わせ、過剰施肥を避ける'),
 row('water','水分・排水確認',25,100,'乾燥と過湿を避ける'),row('net','防虫ネット・被覆の点検',0,75,'育苗期から被覆の隙間と食害を確認','防除','巡回・必要時'),
 watch(100,'アオムシ・コナガ類などの食害や軟腐症状を確認'),row('mature','結球・球の締まり確認',65,100,'結球の進みと球の締まりを確認'),
 harvest(80,100,'球が締まった株から収穫。凍害・腐敗・取り遅れを避ける')
 ],'plant');

function daikon(autumn){
 const start=autumn?65:70,end=start+20;
 return p(autumn?'秋まき・秋冬どり':'春まき・初夏どり',autumn?[9,10]:[3,4],autumn?'09-15':'03-20',
 autumn?'9〜10月に直播。品種ごとの適期を優先。':'3〜4月に直播。春まき向けの抽だいしにくい品種を使用。',
 '大根は直播で育て、定植は行いません。日程は計画用の仮設定です。品種・根の太り・天候に合わせて調整します。'+(autumn?'遅まきでは肥大が遅れます。霜害と取り遅れによるス入りに注意。':'低温による抽だいに注意し、必要に応じてマルチ・トンネルで保温します。日中の高温時は換気してください。'),[
 prep(),row('bed','深耕・砕土・播種床づくり',-14,-1,'石・土塊を除き、排水を確保。未熟な有機物や肥料の塊による又根を避ける'),
 row('sow','播種（直播）',0,0,'作型に適した品種を使用し、種袋の株間・播種適期を確認'),
 row('germinate','発芽までの水分管理',0,7,'乾燥・過湿を避ける'),
 row('thin1','1回目の間引き',7,14,'子葉〜本葉初期に混み合いを解消'),
 row('thin2','最終間引き',20,28,'本葉5〜6枚を目安に1か所1本にする'),
 weed(10,40),row('feed','追肥の要否・軽い土寄せ',21,35,'品種・元肥の量・葉色に応じて判断。追肥不要の栽培では省略する'),
 row('water','水分・排水と根の肥大確認',7,end,'過湿と急な乾湿差を避け、根の太りを確認'),
 row('net','防虫ネット・被覆の点検',0,40,'播種後から被覆の隙間や食害を確認','防除','必要時'),
 watch(end,'キスジノミハムシ・アオムシ類などの食害や病斑を確認'),
 row('check','試し抜き・根の太り確認',start-10,start+5,'品種の大きさと根の充実を確認し収穫日を見直す'),
 harvest(start,end,'十分太った根から収穫。ス入り・裂根・抽だいを避ける')
 ],'thin2','最終間引き予定');
}

function carrot(summer){
 const start=summer?110:100,end=start+30;
 return p(summer?'夏まき・秋冬どり':'春まき・初夏どり',[...(summer?[7,8]:[3,4])],summer?'07-25':'03-15',summer?'7〜8月に直播。発芽までの乾燥対策を重視。':'3〜4月に直播。春まきに合う品種を使用。',
 '人参は直播を想定し、定植作業は設けません。発芽・葉数・根の太りを見て日程を調整します。春まきは抽だいしにくい品種を選んでください。',[
 prep(),row('bed','砕土・播種床づくり',-7,-1,'石や大きな土塊を取り除き、均一な播種床にする'),row('sow','播種',0,0,'品種の播種適期を確認する'),
 row('germinate','発芽までの水分管理',0,14,'種の周囲を乾かさず、過湿にも注意'),row('thin1','1回目の間引き',20,27,'本葉2〜3枚を目安に混み合いを解消'),
 row('thin2','最終間引き',35,45,'本葉5〜6枚を目安に品種に合う株間へ'),weed(10,55),row('feed','追肥の要否・軽い土寄せ',40,50,'最終間引き後に判断。生育後半の不要な追肥を避ける'),
 row('water','排水・水分確認',15,end,'乾湿差と過湿による根割れに注意'),row('hill','根の肩の露出確認・土寄せ',70,end,'根の肩に光が当たらないようにする'),watch(end,'葉の食害や病斑を確認'),
 row('check','試し掘り・太り確認',start-10,start+5,'根径と長さを見て収穫予定を調整する'),harvest(start,end,'十分太った根から収穫。取り遅れを避ける')
 ],'thin2','最終間引き予定');
}

function potato(autumn){
 const start=autumn?90:100,end=start+20;
 return p(autumn?'秋植え・初冬どり':'春植え・初夏どり',autumn?[8,9]:[2,3],autumn?'09-05':'03-10',autumn?'8月下旬〜9月上旬に植付。秋作向け種いもを使用。':'2月下旬〜3月植付の目安。遅霜と地温を確認。',
 '基準日は種いもの植付日です。種いも準備などは基準日より前に表示します。秋作は高温による腐敗と収穫前の霜に注意し、地域に合わせて調整してください。',[
 row('seed','種いもの準備・芽の確認',-28,-3,autumn?'秋作に合う健全な小いもを準備し、丸ごと植える':'健全な種いもを準備し、芽と状態を確認'),prep(),
 row('bed','元肥・畝立て',-7,-1,'石灰の過用を避け、種いもに肥料を直接触れさせない'),row('plant','種いもの植付',0,0,'地温と霜の見込みを確認する'),
 row('emerge','出芽・欠株確認',14,30,'霜や腐敗による傷みを確認'),row('thin','芽かき',25,35,'生育の良い芽を2〜3本程度残す目安'),
 weed(20,60),row('hill1','1回目の土寄せ・追肥判断',30,40,'芽かき後、生育と肥効を確認'),row('hill2','2回目の土寄せ',45,55,'いもが露出しないようにする'),
 row('water','排水・株の生育確認',30,end,'過湿を避け、株の状態を確認'),watch(end,'葉の病斑や食害を確認'),
 row('check','茎葉の黄変・試し掘り',start-10,start+5,'茎葉の状態といもの太りを確認'),harvest(start,end,'晴れて土が乾いた日を選ぶ。霜や長雨の前後は調整'),
 row('store','選別・遮光して保管',start,end+5,'収穫した分から傷んだいもを除き、光を避けて保管')
 ],'thin','芽かき予定');
}

const negiSources=[source('JA鳥取いなば：白ネギ','https://www.ja-tottoriinaba.jp/service/garden/detail/whitegreenonion'),source('JA埼玉中央：白ネギ','https://www.ja-sc.or.jp/consult/sironegi-point/')];
for(const [key,profile] of Object.entries(window.NEGI_PROFILES))Object.assign(profile,{example:profile.example||(key==='spring'?'03-15':'07-15'),milestoneId:'T04',milestoneLabel:'定植予定',harvestId:'T23'});
window.VEGETABLE_CROPS={
 negi:{name:'白ネギ',dateLabel:'播種日',profiles:window.NEGI_PROFILES,sources:negiSources},
 onion:{name:'玉ねぎ',dateLabel:'播種日',profiles:{autumn:onion,early:onionEarly},sources:[manual('玉ねぎ','tamanegi'),source('サカタのタネ：早生玉ねぎの収穫期','https://corporate.sakataseed.co.jp/news/2025/20250324.html')]},
 corn:{name:'トウモロコシ',dateLabel:'定植日',profiles:{spring:corn,autumn:cornAutumn},sources:[manual('スイートコーン','corn'),source('タキイ種苗：秋どりの抑制栽培','https://www.takii.co.jp/info/news_190724.html')]},
 cabbage:{name:'キャベツ',dateLabel:'播種日',profiles:{spring:brassica('cabbage','spring'),summer:brassica('cabbage','summer'),autumn:brassica('cabbage','autumn')},sources:[manual('キャベツ','kyabetsu'),source('タキイ種苗：キャベツの作型','https://www.takii.co.jp/tsk/kateisaien/cabbage.html')]},
 broccoli:{name:'ブロッコリー',dateLabel:'播種日',profiles:{spring:brassica('broccoli','spring'),summer:brassica('broccoli','summer')},sources:[source('タキイ種苗：ブロッコリー','https://www.takii.co.jp/tsk/kateisaien/broccoli.html')]},
 carrot:{name:'人参',dateLabel:'播種日',profiles:{spring:carrot(false),summer:carrot(true)},sources:[manual('人参','ninjin'),source('JAふじ伊豆：人参（PDF）','https://www.ja-fujiizu.or.jp/images/2148.pdf')]},
 eggplant:{name:'ナス',dateLabel:'定植日',profiles:{spring:summerFruit(false)},sources:[manual('ナス','nasu')]},
 pepper:{name:'ピーマン',dateLabel:'定植日',profiles:{spring:summerFruit(true)},sources:[source('タキイ種苗：ピーマン','https://www.takii.co.jp/umauma/manual/piman/index.html')]},
 hakusai:{name:'白菜',dateLabel:'播種日',profiles:{autumn:hakusai},sources:[manual('白菜','hakusai')]},
 daikon:{name:'大根',dateLabel:'播種日',profiles:{spring:daikon(false),autumn:daikon(true)},sources:[manual('大根','daikon')]},
 potato:{name:'ジャガイモ',dateLabel:'植付日',profiles:{spring:potato(false),autumn:potato(true)},sources:[manual('ジャガイモ','potato')]}
};
})();
