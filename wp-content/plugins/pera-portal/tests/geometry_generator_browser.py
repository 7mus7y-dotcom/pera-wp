"""Focused browser regression for the stock generator (no live WordPress data)."""
import json
import os
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[1]
script = (root/'assets/dist/inventory.js').read_text()
css = (root/'assets/dist/office.css').read_text()
polygon = [[-10,0],[10,0],[10,8],[-10,8]]
model = dict(source='schematic',latitude=41.08,surroundings=[],floors=[
    dict(id=2,base=0,height=3.2,outline=polygon,units=[dict(id=33,outline=polygon,facades=[])])])
coverage = [
    dict(id=2,name='Ground',number='0',count=1,mapped=True,reason='',units=[dict(id=33,code='A12')]),
    dict(id=3,name='First',number='1',count=0,mapped=False,reason='No published apartments.',units=[])]
preview = dict(model=model,coverage=coverage,existing_model=True,version='a'*64)

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    for width,mode in [(1360,'light'),(390,'dark')]:
        writes, errors = [], []
        page = browser.new_page(viewport=dict(width=width,height=850),accept_downloads=True)
        page.on('pageerror',lambda e: errors.append(str(e)))
        def serve(route):
            req=route.request
            if req.url=='https://portal.test/':
                colors = ('#fff','#172b40','#126452','#e0eaf0','#d8e5eb','#b91c1c') if mode=='light' else ('#172b40','#e6edf3','#9ad7ed','#34566c','#294456','#ff9b9b')
                vars=';'.join('--po-'+name+':'+value for name,value in zip(['shell','ink','link','line','tint','negative'],colors))
                return route.fulfill(body='<html><head><style>'+css+'\n:root{'+vars+';--po-muted:#778899;--po-heading:sans-serif;--po-radius:10px} body{background:var(--po-shell);color:var(--po-ink)} </style></head><body><main id="po-panel"></main><p id="po-message"></p><script>window.PeraOffice={page:"manage",rest:"https://portal.test/api/",nonce:"fixture"};</script><script>'+script+'</script></body></html>',content_type='text/html; charset=utf-8')
            assert req.headers['x-wp-nonce']=='fixture'
            if req.method=='POST':
                data=req.post_data_json
                writes.append(data)
                if data['op']=='geometry_preview':
                    return route.fulfill(json=preview)
                if data['op']=='geometry_existing':
                    return route.fulfill(json={'json':json.dumps(model)})
                if data['op']=='geometry_save' and len([w for w in writes if w['op']=='geometry_save'])==1:
                    return route.fulfill(status=400,json={'message':'Inventory, settings or saved geometry changed. Generate a new preview.'})
                assert data['op']=='geometry_save' and data['confirmed'] is True and data['version']=='a'*64
                return route.fulfill(json={'saved':1})
            if 'floor_id=' in req.url:
                return route.fulfill(json={'units':[],'columns':['floor_id','unit_id','version','unit_code']})
            return route.fulfill(json={'pera_development':[{'id':7,'name':'Park'}],'pera_building':[{'id':12,'name':'Arzu fixture','parent':7}],'pera_floor':[{'id':2,'name':'Ground','parent':12},{'id':3,'name':'First','parent':12}]})
        page.route('https://portal.test/**',serve)
        page.goto('https://portal.test/')
        page.get_by_role('button',name='Generate 3D model from floor plans',exact=True).click()
        dialog=page.get_by_role('dialog')
        save=dialog.get_by_role('button',name='Save 3D model')
        expect(save).to_be_disabled()
        expect(dialog.get_by_label('I reviewed',exact=False)).not_to_be_visible()
        dialog.get_by_label('Default floor width (m)').fill('22')
        dialog.get_by_text('Adjust individual floor width and alignment').click()
        dialog.locator('input[name=x_2]').fill('1.5')
        dialog.get_by_role('button',name='Generate preview').click()
        expect(dialog.get_by_text('1 of 2 floors mapped · 1 apartment')).to_be_visible()
        expect(dialog.get_by_text('No published apartments.',exact=True)).to_be_visible()
        expect(dialog.get_by_role('img',name='Exploded axonometric preview of the plan-derived model')).to_be_visible()
        assert writes[-1]['settings']['width']==22 and writes[-1]['settings']['floors']['2']['x']==1.5
        assert not any(w['op']=='geometry_save' for w in writes)
        expect(save).to_be_disabled()
        with page.expect_download() as download:
            dialog.get_by_role('button',name='Download JSON',exact=True).click()
        assert json.loads(Path(download.value.path()).read_text())['source']=='schematic'
        with page.expect_download() as backup:
            dialog.get_by_role('button',name='Download current JSON',exact=True).click()
        assert json.loads(Path(backup.value.path()).read_text())['source']=='schematic'
        dialog.get_by_label('I reviewed',exact=False).check()
        expect(save).to_be_enabled()
        dialog.get_by_label('Storey height (m)').fill('3.3')
        expect(save).to_be_disabled()
        dialog.get_by_role('button',name='Generate preview').click()
        dialog.get_by_label('I reviewed',exact=False).check()
        save.click()
        expect(dialog.get_by_text('Inventory, settings or saved geometry changed. Generate a new preview.')).to_be_visible()
        expect(save).to_be_disabled()
        dialog.get_by_role('button',name='Generate preview').click()
        dialog.get_by_label('I reviewed',exact=False).check()
        save.click()
        expect(page.get_by_text('Schematic 3D model saved',exact=True)).to_be_visible()
        expect(dialog).to_have_count(0)
        assert writes[-1]['settings']['height']==3.3 and writes[-1]['building_id']==12
        assert not errors, errors
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), width
        page.close()
    browser.close()
print('Stock geometry preview, download/backup, adjustment invalidation, stale save and confirmation passed on desktop/mobile.')
