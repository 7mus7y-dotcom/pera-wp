"""Run from pera-manage with Playwright, PHP CLI and the Pera child theme."""
from pathlib import Path
from urllib.parse import urlsplit
import os
import subprocess
from playwright.sync_api import sync_playwright, expect

def render(*args):
    return subprocess.check_output([os.getenv('PHP_BIN','php'), 'tests/website-guide.php', *args]).decode().strip()

assert render('guest') == 'login https://guide.test/subsite/manage/website-design-system/'
assert render('employee') == '403'
assert render('admin','/subsite/manage/website-design-system/other') == 'pass through'
html = render('admin','/subsite/manage/website-design-system?test=1')
assert 'noindex' in html and 'data-pera-ui' not in html

def serve(route):
    path = urlsplit(route.request.url).path
    if path == '/':
        return route.fulfill(content_type='text/html',body=html)
    assert '..' not in path
    if path.startswith('/theme/'):
        return route.fulfill(path=Path('../../themes/hello-elementor-child') / path[7:])
    assert path.startswith('/assets/website-guide.')
    return route.fulfill(path=Path(path[1:]))

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    for width in (1440,820,390,320):
        page = browser.new_page(viewport={'width':width,'height':920},color_scheme='light')
        page.set_default_timeout(3500)
        errors = []
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/*',serve)
        page.goto('https://guide.test/')
        page.evaluate('document.fonts.ready')
        q = page.locator
        assert q('[data-site-sheet]').count() == 3
        assert q('.pmg-index a').count() == 6
        assert q('.pmg-rail').evaluate('(el) => getComputedStyle(el).position') == ('sticky' if width > 940 else 'static')
        assert q('.pmg-index').evaluate('(el) => getComputedStyle(el).flexDirection') == ('column' if width > 940 else 'row')
        assert q('.pmg-section').count() == 6
        for mode in ('light','dark','system'):
            q('#pmg-mode').select_option(mode)
            expect(q('[data-site-token=bg] code')).to_have_text('#0e0e12' if mode=='dark' else '#ffffff')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(width,mode)
            if os.getenv('SHOTS'):
                page.screenshot(path=os.environ['SHOTS']+'/web-'+mode+str(width)+'.png')
        page.emulate_media(color_scheme='dark')
        expect(q('[data-site-token=bg] code')).to_have_text('#0e0e12')
        q('.pmg-code').first.click()
        assert '<h1>' in q('#pmg-source textarea').input_value()
        page.keyboard.press('Escape')
        q('.faq-item summary').first.click()
        expect(q('.faq-answer').first).to_be_visible()
        assert not errors,errors
        print('Website passed',width)
        page.close()
    browser.close()
