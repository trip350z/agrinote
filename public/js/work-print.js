// 固定文字サイズのまま、日曜〜水曜・木曜〜土曜を別ページへ配置する。
function fitWeeklyPrint(root = document) {
    const doc = root.ownerDocument || root;
    const sources = [...root.querySelectorAll('.week-sheet:not([data-paginated])')];
    sources.forEach(source => {
        const days = [...source.querySelectorAll('.journal-day')];
        const heading = source.querySelector('.print-heading').cloneNode(true);
        const pages = [];
        const makePage = () => {
            const page = doc.createElement('section');
            page.className = 'week-sheet'; page.dataset.paginated = 'true';
            page.append(heading.cloneNode(true));
            const list = doc.createElement('div'); list.className = 'week-days'; page.append(list);
            source.before(page); pages.push(page); return list;
        };
        const fits = list => list.getBoundingClientRect().bottom >= list.lastElementChild.getBoundingClientRect().bottom + 1;
        for (const group of [days.slice(0, 4), days.slice(4)]) {
            if (!group.length) continue;
            let list = makePage();
            for (const original of group) {
                let card, content, record, currentContext = [];
                let continuation = false;
                const newCard = () => {
                    card = original.cloneNode(true);
                    card.querySelector('.day-content').replaceChildren();
                    card.querySelector('.day-content').removeAttribute('style');
                    card.classList.remove('is-empty');
                    if (continuation) {
                        const label = doc.createElement('span');label.className = 'continued-label';label.textContent = '（続き）';
                        card.querySelector('.day-header strong').append(label);
                    }
                    list.append(card); content = card.querySelector('.day-content'); record = null;
                };
                const nextPage = () => {
                    if (!content.children.length) card.remove();
                    list = makePage(); continuation = true; newCard();
                };
                const startRecord = () => {
                    record = doc.createElement('div');record.className = 'day-record';
                    currentContext.forEach(node => record.append(node.cloneNode(true)));
                    content.append(record);
                };
                newCard();
                if (!fits(list)) {card.remove();list=makePage();newCard();}
                const records = [...original.querySelectorAll('.day-record')];
                if (!records.length) {card.classList.add('is-empty');continue;}
                for (const originalRecord of records) {
                    currentContext = [...originalRecord.children].filter(n => n.matches('.field-line,.record-heading'));
                    startRecord();
                    const sections = [...originalRecord.querySelectorAll('.memo-section,.material-section')];
                    for (const section of sections) {
                        for (const paragraph of section.querySelectorAll('p')) {
                            let remaining = Array.from(paragraph.textContent);
                            let first = true;
                            while (remaining.length || first) {
                                first = false;
                                const block = doc.createElement('section');block.className=section.className;
                                const title=section.querySelector('h2');
                                const previous=record.lastElementChild;
                                if(title && (!previous || previous.className!==section.className)) block.append(title.cloneNode(true));
                                const text=paragraph.cloneNode(false);block.append(text);record.append(block);
                                text.textContent=remaining.join('');
                                if (fits(list)) break;
                                // 収まる文字数を実際の行高で測る。文字の縮小や切り捨ては行わない。
                                let low=0,high=remaining.length;
                                while(low<high){const mid=Math.ceil((low+high)/2);text.textContent=remaining.slice(0,mid).join('');if(fits(list))low=mid;else high=mid-1;}
                                if(low===0){
                                    block.remove();
                                    if(record.children.length===currentContext.length) record.remove();
                                    if(!content.children.length && list.children.length===1) throw new Error('見出しが長すぎてページに収まりません。作付け名称などを短くしてください。');
                                    nextPage();startRecord();
                                } else {
                                    text.textContent=remaining.slice(0,low).join('');remaining=remaining.slice(low);
                                    nextPage();startRecord();
                                }
                            }
                        }
                    }
                }
            }
        }
        source.remove();
    });
    root.querySelectorAll('.print-page-number').forEach(number => number.remove());
}
document.addEventListener('DOMContentLoaded', async () => {
    await document.fonts?.ready;
    try { fitWeeklyPrint(); } catch(error) {
        const status=document.getElementById('pdf-status');if(status)status.textContent=error.message;
    }
});
window.addEventListener('beforeprint', () => fitWeeklyPrint());
