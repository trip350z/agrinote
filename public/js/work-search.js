// API値はHTMLとして解釈せず、テキストとして表示する。
let searchDetailRequest = 0;
document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('search-detail');
    const content = document.getElementById('search-detail-content');
    dialog.addEventListener('close', () => { searchDetailRequest++; });
    document.querySelectorAll('[data-log-id]').forEach(button => {
        button.addEventListener('click', async () => {
            const request = ++searchDetailRequest;
            content.textContent = '読み込み中…';
            dialog.showModal();
            try {
                const response = await fetch('work_log_api.php?id=' + encodeURIComponent(button.dataset.logId), {cache:'no-store'});
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || '日報を読み込めませんでした。');
                if (!data.log || !Array.isArray(data.plans) || !['fertilizers','pesticides','weeds'].every(key => Array.isArray(data[key]))) throw new Error('日報のデータ形式が正しくありません。');
                if (request !== searchDetailRequest) return;
                content.replaceChildren();
                const text = (parent, value) => { const p = document.createElement('p'); p.textContent = value; parent.appendChild(p); };
                const log = data.log;
                const plan = data.plans.find(p => String(p.PLAN_ID) === String(log.PLAN_ID));
                text(content, '作業日：' + log.WORK_DATE);
                text(content, '作付け：' + (plan ? [plan.FIELD_NAME,plan.ITEM_NAME,plan.VARIETY_NAME].filter(Boolean).join(' / ') : log.PLAN_ID));
                text(content, '天気：' + (log.WEATHER ?? '—') + '　気温：' + (log.TEMP == null ? '—' : log.TEMP + ' ℃'));
                text(content, '作業内容：' + (log.MEMO || '記録なし'));
                for (const [key,title,name] of [['fertilizers','肥料','FERTILIZER_NAME'],['pesticides','農薬','PESTICIDE_NAME'],['weeds','除草剤','WEED_NAME']]) {
                    const section = document.createElement('section');
                    const heading = document.createElement('h3'); heading.textContent = title; section.appendChild(heading);
                    if (!data[key].length) text(section, '使用記録なし');
                    data[key].forEach(row => {
                        const amount = key === 'fertilizers' ? '使用量：' + (row.AMOUNT ?? '—') + (row.UNIT ?? '') : '希釈倍率：' + (row.DILUTION ?? '—') + '倍 / 散布量：' + (row.SPRAY_AMOUNT ?? '—') + ' L / 使用量：' + (row.USED_AMOUNT ?? '—') + (row.UNIT ?? '');
                        text(section, (row[name] ?? '名称未登録') + '　' + amount);
                    });
                    content.appendChild(section);
                }
            } catch (error) {
                if (request === searchDetailRequest) content.textContent = '読み込みに失敗しました。' + error.message;
            }
        });
    });
});
