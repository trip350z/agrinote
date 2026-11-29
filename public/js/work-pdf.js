// html2pdfの中央寄せコンテナを描画原点へ固定する。
// html2canvasの複製画面でも同じ位置・サイズにして座標のずれを防ぐ。
function positionPdfContainer(container) {
    Object.assign(container.style, {
        position:'fixed', left:'0px', top:'0px', right:'auto', bottom:'auto',
        margin:'0px', transform:'none', width:'680px', height:'1046px',
        padding:'0px', border:'0px', boxSizing:'border-box'
    });
    if (container.parentElement) Object.assign(container.parentElement.style, {
        position:'fixed', left:'0px', top:'0px', margin:'0px',
        padding:'0px', border:'0px', transform:'none', overflow:'visible'
    });
}

async function downloadWeeklyPdf(button, options = {}) {
    let sheets = [...document.querySelectorAll('.week-sheet')];
    const status = document.getElementById('pdf-status');
    if (!sheets.length || button.disabled) return;
    const originalText = button.textContent;
    button.disabled = true;
    try {
        if (typeof html2pdf !== 'function') throw new Error('PDFライブラリを読み込めませんでした。画面を再読み込みしてください。');
        await document.fonts?.ready;
        fitWeeklyPrint();
        sheets = [...document.querySelectorAll('.week-sheet')];
        let pdf;
        for (let i = 0; i < sheets.length; i++) {
            button.textContent = `PDF作成中 ${i + 1}/${sheets.length}`;
            if (status) status.textContent = button.textContent;
            // PDF用コンテナの幅はmm→px変換で端数が丸められる。
            // 固定180mmのまま複製すると右端がはみ出すため、コンテナ内に収める。
            const printSheet = sheets[i].cloneNode(true);
            printSheet.style.width = '100%';
            printSheet.style.maxWidth = '100%';
            printSheet.style.height = '1046px';
            printSheet.style.margin = '0';
            printSheet.style.padding = '1mm';
            printSheet.style.boxSizing = 'border-box';
            printSheet.style.breakAfter = 'auto';
            printSheet.style.pageBreakAfter = 'auto';
            // 一ページずつ描画し、長い検索期間でも巨大なcanvasを作らない。
            const worker = html2pdf().set({
                margin: 10,
                pagebreak: {mode: []},
                enableLinks: false,
                image: {type:'png'},
                html2canvas: {scale:2, backgroundColor:'#ffffff', logging:false, scrollX:0, scrollY:0,
                    windowWidth:1400, windowHeight:1200, width:680, height:1046,
                    onclone: clonedDocument => {
                        const container = clonedDocument.querySelector('.html2pdf__container');
                        if (container) positionPdfContainer(container);
                    }},
                jsPDF: {unit:'mm',format:'a4',orientation:'portrait',compress:true}
            }).from(printSheet).toContainer();
            const container = await worker.get('container');
            positionPdfContainer(container);
            await worker.toCanvas();
            const canvas = await worker.get('canvas');
            if (!pdf) {
                await worker.toPdf();
                pdf = await worker.get('pdf');
                // ライブラリの自動改ページは使わず、帳票ごとに1ページへ配置。
                while (pdf.getNumberOfPages() > 1) pdf.deletePage(pdf.getNumberOfPages());
                pdf.setPage(1);
                pdf.setFillColor(255,255,255);
                pdf.rect(0,0,210,297,'F');
            } else {
                pdf.addPage('a4','portrait');
            }
            const pageWidth = pdf.internal.pageSize.getWidth();
            const pageHeight = pdf.internal.pageSize.getHeight();
            const margin = 10;
            const ratio = Math.min((pageWidth - 30) / canvas.width,
                (pageHeight - margin * 2) / canvas.height);
            const width = canvas.width * ratio;
            const height = canvas.height * ratio;
            // 長辺とじ：奇数ページは左、偶数ページは右に20mmのとじしろ。
            const leftMargin = i % 2 === 0 ? 20 : 10;
            pdf.addImage(canvas.toDataURL('image/png'), 'PNG', leftMargin,
                margin, width, height, undefined, 'FAST');
            canvas.width = 0; canvas.height = 0;
        }
        const date = new Date();
        const stamp = `${date.getFullYear()}${String(date.getMonth()+1).padStart(2,'0')}${String(date.getDate()).padStart(2,'0')}`;
        const planName = (document.body.dataset.pdfName || '作業日報').replace(/[\\/:*?"<>|\x00-\x1f]/g, '_').replace(/[. ]+$/g, '').slice(0, 100) || '作業日報';
        const filename = planName + (document.body.dataset.pdfDate || stamp) + '.pdf';
        if (options.returnBlob) return {blob: pdf.output('blob'), filename};
        await pdf.save(filename, {returnPromise:true});
        if (status) status.textContent = 'PDFを作成しました。ダウンロードをご確認ください。';
    } catch (error) {
        if (status) status.textContent = 'PDF作成に失敗しました。' + error.message;
        if (options.returnBlob) throw error;
    } finally {
        button.disabled = false;
        button.textContent = originalText;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-download-pdf]').forEach(button => {
        button.addEventListener('click', () => downloadWeeklyPdf(button));
    });
});
