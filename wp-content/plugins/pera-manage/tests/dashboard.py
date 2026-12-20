"""From pera-manage run python tests/dashboard.py with PHP CLI and Playwright."""
from functools import lru_cache
from pathlib import Path
from urllib.parse import urlsplit
import os
import subprocess
from playwright.sync_api import sync_playwright, expect


@lru_cache(None)
def render(role, path, kit='shared'):
    output = subprocess.check_output([os.getenv('PHP_BIN','php'), 'tests/dashboard.php', role, path, kit]).decode()
    assert 'Fatal error' not in output and 'Warning:' not in output, output[-500:]
    return output.strip()


pages = ['?view='+name for name in ['overview','properties','content','property-health','translations','tools']] + ['performance/']
assert render('subscriber','?view=overview') == '403'
for path in pages[3:]:
    assert render('employee',path) == '403'
assert render('guest','performance/').startswith('login ')
for path in pages[:3]:
    employee = render('employee', path+'&status=draft')
    assert '/wp-admin/' not in employee and 'Draft' not in employee and '/preview' not in employee
    assert 'design-system/' not in employee and 'Site Performance' not in employee
print('Role gates passed')


def serve(route):
    url = urlsplit(route.request.url)
    path = url.path
    if path.startswith('/subsite/manage/'):
        page = path[len('/subsite/manage/'):] + ('?'+url.query if url.query else '')
        return route.fulfill(content_type='text/html',body=render('admin',page,kit))
    if path.startswith('/theme/'):
        assert path.endswith('.png')
        return route.fulfill(status=204)
    assert '..' not in path
    if path.startswith('/ui/'):
        return route.fulfill(path=Path('../pera-ui') / path[4:])
    assert path.startswith(('/assets/', '/vendor/'))
    return route.fulfill(path=Path(path[1:]))


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    base = 'https://manage.test/subsite/manage/'
    for kit in ['shared','bundled']:
        for width in (1440,820,390,320):
            p = browser.new_page(viewport={'width':width,'height':900}, color_scheme='light')
            p.set_default_timeout(5000)
            errors = []
            p.on('pageerror',lambda e:errors.append(str(e)))
            p.route('**/*',serve)
            q=p.locator
            for path in pages:
                p.goto(base+path)
                expect(q('h1')).to_have_count(1)
                expect(q('.pera-nav a[aria-current]')).to_have_count(1)
                expect(q('link[href$="/identity.css"]')).to_have_count(1)
                assert ('/ui/' in q('link[href$="/identity.css"]').get_attribute('href')) == (kit=='shared')
                assert q('link[href*="main.css"]').count() == 0
                for mode in ['light','dark']:
                    q('[data-pera-mode='+mode+']').click()
                    expect(q('html')).to_have_attribute('data-appearance',mode)
                    if path == 'performance/':
                        assert p.evaluate('testChart.data.datasets[0].borderColor === getComputedStyle(document.querySelector("h1")).color')
                    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'), (path,width,mode)
                    if os.getenv('SHOTS') and kit=='shared' and width in (1440,390) and path in pages[:2]:
                        p.evaluate('Promise.all(document.getAnimations().map(a => a.finished))')
                        p.screenshot(path=f"{os.environ['SHOTS']}/manage-{path[6:]}-{width}-{mode}.png")
                if path == pages[0]:
                    if width<=940:
                        q('#pm-toggle').click()
                        expect(q('#pm-links')).to_be_visible()
                        p.keyboard.press('Escape')
                        expect(q('#pm-links')).to_be_hidden()
                        expect(q('#pm-toggle')).to_be_focused()
                    q('.pm-recent-tabs').get_by_text('Articles').click()
                    expect(q('#pm-recent-results')).to_contain_text('Guide to Yeşilköy')
                    expect(q('.pm-recent-tabs [aria-current]')).to_have_text('Articles')
                if path == pages[1]:
                    expect(q('table')).to_contain_text('Draft')
                    if width <= 640:
                        assert q('.pm-table-wrap').evaluate('el => el.scrollWidth <= el.clientWidth + 1')
                    assert 'sort=title' in q('.pm-sort-link').first.get_attribute('href')
                    assert 'pg=2' in q('.pm-pagination a').nth(1).get_attribute('href')
                if path == 'performance/':
                    expect(q('.pm-performance .pera-table')).to_be_visible()
            p.reload()
            expect(q('html')).to_have_attribute('data-appearance','dark')
            q('[data-pera-mode=system]').click()
            expect(q('html')).to_have_attribute('data-appearance','system')
            assert not errors,errors
            print(kit,width,'passed')
            p.close()
    browser.close()
