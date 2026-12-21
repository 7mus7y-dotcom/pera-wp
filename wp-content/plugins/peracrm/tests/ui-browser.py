"""Run from peracrm with Python Playwright and PHP CLI."""
from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright

plugins = Path.cwd().parent
def shell(mode):
    html = subprocess.check_output([os.getenv('PHP_BIN', 'php'), 'tests/ui-shell.php', mode]).decode()
    assert 'Fatal error' not in html and 'Warning:' not in html
    return html

def serve(route):
    path = route.request.url.split('https://crm.test/')[-1]
    if path == 'crm/':
        return route.fulfill(body=html, content_type='text/html')
    resource = (plugins / path).resolve()
    if resource.is_relative_to(plugins) and resource.is_file():
        return route.fulfill(path=resource)
    route.abort()

assert shell('public') == ''
portfolio = shell('portfolio')
assert 'portfolio-token.css' in portfolio and 'pera-ui' not in portfolio and 'crm.css' not in portfolio
assert '/crm/whatsapp-logs/' not in shell('employee')
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    for mode in ('shared','local'):
        html = shell(mode)
        assert ('vendor/pera-ui' in html) == (mode == 'local')
        assert '/crm/whatsapp-logs/' in html
        page = browser.new_page(color_scheme='dark')
        page.route('**/*', serve)
        page.goto('https://crm.test/crm/')
        assert page.locator('html').get_attribute('data-pera-resolved') == 'dark'
        for width in (320,390,820,1440):
            page.set_viewport_size({'width':width,'height':800})
            # Shell fixture loads appearance.js only. Simulate the drawer open state.
            page.evaluate("""open => {
                document.querySelector('[data-crm-nav]').classList.toggle('is-open', open)
                document.querySelector('[data-crm-nav-drawer]').hidden = !open
            }""", width <= 1024)
            assert not page.locator('#site-header [data-pera-mode]').count()
            assert page.locator('[data-pera-mode]:visible').count() == 3
            assert page.locator('.crm-side-nav__utility-action:visible').count() == (3 if width <= 1024 else 0)
            for choice in ('light','dark','system'):
                page.locator('[data-pera-mode="%s"]:visible'%choice).click()
                page.evaluate('document.fonts.ready')
                page.wait_for_timeout(250)
                assert page.locator('html').get_attribute('data-appearance') == choice
                assert page.locator('html').get_attribute('data-pera-resolved') == ('light' if choice=='light' else 'dark')
                before = page.locator('.crm-appearance:visible').bounding_box()

                if os.getenv('SHOTS') and mode=='shared':
                    page.screenshot(path=f"/tmp/crm-{width}-{choice}.png")
                assert -1 <= before['x'] <= width - before['width'] + 1, (width,before)
                assert page.evaluate('document.documentElement.scrollWidth') <= width, width
                failures = page.evaluate("""() => {
                    function lum(...layers) {
                        const ctx=document.createElement('canvas').getContext('2d')
                        for(const rgb of layers){ctx.fillStyle=rgb; ctx.fillRect(0,0,1,1)}
                        return Array.from(ctx.getImageData(0,0,1,1).data).slice(0,3).reduce((sum,v,i)=>{
                            v/=255;
                            return sum + [0.2126,0.7152,0.0722][i]*(v<=0.04045?v/12.92:((v+.055)/1.055)**2.4)
                        },0)
                    }
                    return [...document.querySelectorAll('.card-shell h3,.pill,.card-shell .btn,.card-shell a,.pera-btn,.crm-side-nav__utility-action,.peracrm-shell-date-pill,.crm-side-nav__list.pera-nav > li > a')].filter(e=>e.offsetWidth).flatMap(e=>{
                        const layers=[]
                        for(let p=e;p;p=p.parentElement) layers.unshift(getComputedStyle(p).backgroundColor)
                        const a=lum(...layers,getComputedStyle(e).color), b=lum(...layers)
                        const ratio=(Math.max(a,b)+.05)/(Math.min(a,b)+.05)
                        return ratio<4.5?[[e.textContent.trim(),ratio]]:[]
                    })
                }""")
                assert not failures, (mode,width,choice,failures)
            print(mode,width,'passed')
        page.emulate_media(color_scheme='light')
        page.wait_for_selector('html[data-pera-resolved="light"]')
        page.locator('[data-pera-mode="dark"]:visible').click()
        page.reload()
        assert page.locator('html').get_attribute('data-appearance') == 'dark'
        page.close()
    browser.close()
