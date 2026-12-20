"""Check the standalone viewer and public quote with no theme CSS."""
import os
import subprocess
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'assets/src/explorer'))
import smoke

def render(view):
    return subprocess.check_output([os.getenv('PHP_BIN','php'),'tests/office.php',view]).decode()

views={'quote':render('quote'),'viewer':render('viewer').replace('VIEWER_FIXTURE',smoke.html[smoke.html.index('<script>'):])}
def handler(route):
    key=route.request.url.split('test/')[-1]
    if key in views:
        return route.fulfill(content_type='text/html',body=views[key])
    smoke.handle(route)

with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox','--use-angle=swiftshader','--enable-unsafe-swiftshader'])
    for width in (1440,1024,820,390):
        page=browser.new_page(viewport=dict(width=width,height=900),color_scheme='dark')
        page.set_default_timeout(5500)
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/*',handler)
        for key in views:
            page.goto('https://portal.test/'+key)
            if key=='viewer':
                expect(page.locator('#A30').first).to_be_attached()
                page.locator('#A30').first.dispatch_event('click')
                expect(page.locator('.pera-portal-unit-card').first).to_be_visible()
                page.get_by_role('button',name='Dark mode').click()
            else:
                expect(page.locator('.pera-quote-price')).to_have_text('820,000.00 USD')
            page.evaluate('document.fonts.ready')
            if os.getenv('SHOT'):
                page.screenshot(path='/tmp/'+key+str(width)+'.png',full_page=True)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),(key,width,page.evaluate('document.documentElement.scrollWidth'))
            if key=='quote':
                page.emulate_media(media='print')
                assert len(page.pdf(format='A4'))>2000
                page.emulate_media(media='screen')
        assert not errors,errors
        page.close()
        print('Appearance passed',width)
    browser.close()
