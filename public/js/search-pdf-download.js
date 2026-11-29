document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-search-pdf]').forEach(button => {
        button.addEventListener('click', async () => {
            if (button.disabled) return;
            const status = document.getElementById('search-pdf-status');
            button.disabled = true;
            status.textContent = 'PDFを作成しています…';
            const frame = document.createElement('iframe');
            frame.title = 'PDF生成用'; frame.tabIndex = -1;
            frame.setAttribute('aria-hidden', 'true');
            // display:noneは描画サイズが0になるため、画面外に固定する。
            Object.assign(frame.style, {position:'fixed',left:'-15000px',top:'0',width:'1400px',height:'1000px',border:'0',pointerEvents:'none'});
            let timer;
            try {
                await new Promise((resolve, reject) => {
                    timer = setTimeout(() => reject(new Error('読み込みがタイムアウトしました。')), 120000);
                    frame.onload = resolve;
                    frame.onerror = () => reject(new Error('帳票を読み込めませんでした。'));
                    frame.src = button.dataset.searchPdf;
                    document.body.appendChild(frame);
                });
                clearTimeout(timer);
                const win = frame.contentWindow;
                const pdfButton = win.document.querySelector('[data-download-pdf]');
                if (!pdfButton || typeof win.downloadWeeklyPdf !== 'function') throw new Error('帳票を読み込めませんでした。再ログインしてお試しください。');
                const result = await win.downloadWeeklyPdf(pdfButton, {returnBlob:true});
                if (!result) throw new Error('PDFを作成できませんでした。');
                const url = URL.createObjectURL(result.blob);
                const link = document.createElement('a');
                link.href = url; link.download = result.filename;
                document.body.appendChild(link); link.click(); link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 60000);
                status.textContent = 'PDFを作成しました。';
            } catch (error) {
                status.textContent = 'PDF作成に失敗しました。' + error.message;
            } finally {
                clearTimeout(timer); frame.remove(); button.disabled = false;
            }
        });
    });
});
