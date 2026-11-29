from pathlib import Path
import sys
sys.path.insert(0,str(Path('tmp/report-tools').resolve()))
from playwright.sync_api import sync_playwright
import pymupdf
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='C:/Program Files/Google/Chrome/Application/chrome.exe',headless=True)
    for scenario in ['normal','blank','long','materials','multiple']:
        page=browser.new_page(viewport={'width':1100,'height':1200})
        page.route('**/work-print.js*',lambda route:route.fulfill(body=''))
        page.goto(Path('public/print-preview.html').resolve().as_uri())
        page.evaluate("document.fonts.ready")
        if scenario=='blank':page.evaluate("document.querySelectorAll('.day-content').forEach(x=>x.replaceChildren())")
        if scenario=='long':page.evaluate("document.querySelector('.memo').textContent=('長い作業記録😀。生育を確認して灌水。\\n').repeat(350)+'末尾確認' ")
        if scenario=='materials':page.evaluate("const s=document.querySelector('.material-section');for(let i=0;i<90;i++){const p=s.querySelector('p').cloneNode(true);p.textContent='資材'+i+'：確認用 / 2 kg';s.append(p)}")
        if scenario=='multiple':page.evaluate("const r=document.querySelector('.day-record');for(let i=0;i<8;i++)r.parentNode.append(r.cloneNode(true))")
        expected=page.locator('.memo,.material-line').all_text_contents()
        page.add_script_tag(path='public/js/work-print.js');page.evaluate('fitWeeklyPrint()')
        actual=page.locator('.memo,.material-line').all_text_contents()
        assert ''.join(actual)==''.join(expected),scenario+' missing or duplicated text'
        metrics=page.evaluate("""() => ({pages:document.querySelectorAll('.week-sheet').length,
            overflow:[...document.querySelectorAll('.week-days')].some(x=>x.lastElementChild.getBoundingClientRect().bottom>x.getBoundingClientRect().bottom),
            small:[...document.querySelectorAll('.memo,.material-line')].some(x=>parseFloat(getComputedStyle(x).fontSize)<14)})""")
        assert not metrics['overflow'] and not metrics['small'],(scenario,metrics)
        if scenario in ['normal','blank']:assert metrics['pages']==2,(scenario,metrics)
        count=metrics['pages'];page.evaluate('fitWeeklyPrint()');assert page.locator('.week-sheet').count()==count
        print(scenario,metrics,flush=True)
        if scenario in ['normal','long']:
            Path('tmp/pdfs').mkdir(parents=True,exist_ok=True)
            with page.expect_download(timeout=120000) as download:page.locator('[data-download-pdf]').click()
            path=Path('tmp/pdfs')/(scenario+'.pdf');download.value.save_as(path)
            pdf=pymupdf.open(path);assert len(pdf)==count
            assert all(abs(x.rect.width-595.28)<1 and abs(x.rect.height-841.89)<1 for x in pdf)
            for i in [0,len(pdf)-1]:pdf[i].get_pixmap(matrix=pymupdf.Matrix(1.3,1.3)).save(str(Path('tmp/pdfs')/(scenario+'-'+str(i)+'.png')))
        page.close()
    browser.close()
