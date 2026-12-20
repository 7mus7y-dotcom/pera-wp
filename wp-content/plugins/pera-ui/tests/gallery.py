"""From the plugin directory run python tests/gallery.py with PHP and Playwright."""
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect


def render(*args):
    return subprocess.check_output([os.getenv('PHP_BIN','php'), 'tests/render.php', *args]).decode().strip()


assert render('guest') == 'login https://example.test/subsite/manage/design-system/'
assert render('employee') == '403'
assert render('admin','/subsite/manage/design-system/details') == 'pass through'
html = render('admin','/subsite/manage/design-system?preview=1')
assert 'Design system' in html and 'noindex' in html
for fixture, prefix in [('shared','/assets/'), ('standalone','/bundle/')]:
    output = render(fixture)
    assert prefix + 'css/identity.css' in output and prefix + 'js/appearance.js' in output
    assert output.count('<link') == 11 and 'gallery' not in output
print('Route and loader checks passed')


def serve(route):
    path = route.request.url.split('test/')[1]
    if not path:
        return route.fulfill(content_type='text/html',body=html)
    assert path.startswith('assets/') and '..' not in path
    return route.fulfill(path=Path(path))


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    for width in (1440, 820, 390, 320):
        page = browser.new_page(viewport={'width':width,'height':920},color_scheme='light')
        page.set_default_timeout(3500)
        errors = []
        page.on('pageerror', lambda error:errors.append(str(error)))
        page.route('**/*',serve)
        page.goto('https://gallery.test/')
        page.evaluate('document.fonts.ready')
        q = page.locator
        assert page.evaluate("document.fonts.check('700 15px PeraUIMontserrat')")
        assert q('.pui-icons use').count() == 34
        assert q('.pui-icons svg').evaluate_all('icons => icons.every(i => i.getBBox().width > 0)')
        for mode in ('light','dark'):
            q('[data-pera-mode='+mode+']').click()
            expect(q('html')).to_have_attribute('data-appearance',mode)
            expect(q('[data-token=shell] code')).to_have_text('#FFFFFF' if mode=='light' else '#16253A')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(width,mode)
            if os.getenv('SHOTS'):
                page.screenshot(path=os.environ['SHOTS']+'/'+mode+str(width)+'.png')
        page.reload()
        expect(q('html')).to_have_attribute('data-appearance','dark')
        q('[data-pera-mode=system]').click()
        expect(q('[data-token=shell] code')).to_have_text('#FFFFFF')
        page.emulate_media(color_scheme='dark')
        expect(q('[data-token=shell] code')).to_have_text('#16253A')
        page.evaluate("Object.defineProperty(navigator, 'clipboard', {value: {writeText: async text => { window.copied = text; }}})")
        q('[data-token=accent]').click()
        assert page.evaluate('window.copied') == 'var(--pera-ui-accent)'
        q('[data-icon=building]').click()
        assert '#po-i-building' in page.evaluate('window.copied')
        q('#status').select_option(label='Reserved')
        expect(q('tbody tr:visible')).to_have_count(1)
        q('#preview').click()
        expect(q('.pera-dialog[open]')).to_be_visible()
        page.keyboard.press('Escape')
        expect(q('.pera-dialog[open]')).to_have_count(0)
        q('.pui-code').first.click()
        assert 'pera-stat' in q('#source textarea').input_value()
        page.keyboard.press('Escape')
        page.evaluate("document.documentElement.dir='rtl'")
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert not errors,errors
        print('Passed',width)
        page.close()
    browser.close()
