from pathlib import Path
import json,sys,os
from playwright.sync_api import sync_playwright,expect
src=Path(__file__).resolve().parents[1]/'assets/src/explorer'
sys.path.insert(0,str(src))
import smoke
model=json.loads((src/'site-example.json').read_text())
model['floors'][1]['units'][1]['photo']='https://portal.test/view.svg'
model['floors'][1]['units'][1]['tour']='https://portal.test/tour'
model['floors'][1]['units'][1]['rooms']=[dict(label='Kitchen',x=50,y=55,photo='https://portal.test/view.svg')]
def route(r):
    if r.request.url.startswith('https://portal.test/api/units?floor_id=3'):
        rows=smoke.units_for(3)
        rows[1].update(detail_plan_url='https://portal.test/view.svg',detail_plan_mime='image/png')
        return r.fulfill(json=rows)
    if r.request.url.startswith('https://portal.test/api/architecture?'):
        return r.fulfill(json=dict(model=model))
    if r.request.url=='https://portal.test/view.svg':
        return r.fulfill(content_type='image/svg+xml',body='<svg xmlns="http://www.w3.org/2000/svg" width="12" height="6"></svg>')
    return smoke.handle(r)
smoke.html=smoke.html.replace('reservations:true','reservations:true,architecture:true')
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox','--enable-unsafe-swiftshader','--use-angle=swiftshader'])
    for width in [1360,820,390]:
        page=browser.new_page(viewport={'width':width,'height':900},has_touch=width<900)
        page.set_default_timeout(6000)
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/*',route)
        page.goto('https://portal.test/')
        q=page.locator
        expect(q('.pp-find [role=status]')).to_contain_text('16 units')
        q('.pp3-switch button').last.click()
        expect(q('[data-model-caption]')).to_contain_text('Imported geometry')
        q('[data-units] button').nth(1).click()
        study=q('[data-unit-study]')
        expect(study).to_contain_text('Direct sun')
        q('.pera-portal-unit-plan__preview button').click()
        expect(q('.pp-room-photo figcaption')).to_have_text('1. Kitchen')
        expect(study.locator('img')).to_have_attribute('src','https://portal.test/view.svg')
        expect(study.locator('a')).to_have_attribute('href','https://portal.test/tour')
        q('.pp3 select').select_option('355')
        expect(study).to_contain_text('No direct sun')
        q('[data-units] button').nth(2).click()
        expect(study).to_contain_text('0 h 0 min')
        expect(study.locator('img')).to_have_count(0)
        q('[name=q]').fill('A30')
        expect(q('[data-model-caption]')).to_contain_text('Imported geometry')
        expect(q('[data-units] button')).to_have_count(1)
        q('[data-units] button').first.click()
        expect(study).to_contain_text('A30')
        q('.pp-find [type=reset]').click()
        expect(q('.pp-find [role=status]')).to_contain_text('16 units')
        q('.pera-portal-floor-select').select_option('4')
        expect(q('[data-model-caption]')).to_contain_text('Illustrative model')
        expect(study).to_be_hidden()
        assert not errors,errors
        print('Architectural viewer passed',width)
        page.close()
    browser.close()
