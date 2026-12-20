"""Check the workspace, embedded viewer and public offer without host CSS."""
import os
import subprocess
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'assets/src/explorer'))
import smoke

def render(view):
    return subprocess.check_output([os.getenv('PHP_BIN','php'),'tests/office.php',view,os.getenv('PERA_UI_TEST','standalone')]).decode()

views={'quote':render('quote'),'viewer':render('viewer').replace('VIEWER_FIXTURE',smoke.html[smoke.html.index('<script>'):])}
def handler(route):
    key=route.request.url.split('test/')[-1]
    if key.startswith('ui/assets/'):
        return route.fulfill(path=Path('../pera-ui')/key[3:])
    if key in views:
        return route.fulfill(content_type='text/html',body=views[key])
    smoke.handle(route)

def check_palette(page):
    # Render all states, even if the current fixture has no reserved or sold units.
    result = page.locator('#pera-portal-root').evaluate("""root => {
        const sample = document.createElement('div');
        root.append(sample);
        const bg = el => getComputedStyle(el).backgroundColor;
        const contrast = el => {
            const ctx = document.createElement('canvas').getContext('2d');
            const luminance = color => {
                ctx.fillStyle = color;
                ctx.fillRect(0,0,1,1);
                const [r,g,b] = Array.from(ctx.getImageData(0,0,1,1).data, n => n / 255)
                    .map(x => x <= .04045 ? x/12.92 : ((x+.055)/1.055)**2.4);
                return .05 + .2126*r + .7152*g + .0722*b;
            };
            const ratio = luminance(getComputedStyle(el).color) / luminance(bg(el));
            return Math.max(ratio,1/ratio);
        };
        const results = {};
        for (const state of ['available','reserved','sold']) {
            sample.innerHTML = '<span class="pera-portal-unit-card__status pera-portal-unit-card__status--'+state+'">'+state+'</span>';
            results[state] = contrast(sample.firstChild) >= 4.5;
        }
        for (const name of ['pp-room-list','pp-offers','pp3-switch']) {
            sample.className = name;
            sample.innerHTML = '<button aria-pressed="true">Selected</button><button>Other</button>';
            results[name] = bg(sample.firstChild) !== bg(sample.lastChild)
                && contrast(sample.firstChild) >= 4.5 && contrast(sample.lastChild) >= 4.5;
        }
        sample.remove();
        return results;
    }""")
    assert all(result.values()), result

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
                check_palette(page)
                page.get_by_role('button',name='Dark mode').click()
                check_palette(page)
            else:
                expect(page.locator('.pera-quote-price')).to_have_text('820,000.00 USD')
            page.evaluate('document.fonts.ready')
            if os.getenv('SHOT'):
                page.screenshot(path='/tmp/'+key+str(width)+'.png',full_page=True)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),(key,width,page.evaluate('document.documentElement.scrollWidth'))
            if key=='quote':
                section=page.locator('.pera-quote-section').first
                expect(section).to_have_css('background-color','rgb(22, 37, 58)')
                page.emulate_media(media='print')
                expect(section).to_have_css('background-color','rgb(255, 255, 255)')
                assert len(page.pdf(format='A4'))>2000
                page.emulate_media(media='screen')
        # Shortcodes may render after body_class(), with no Portal class on body.
        page.goto('https://portal.test/')
        expect(page.locator('#A30').first).to_be_attached()
        panel=page.locator('.pera-portal-panel').first
        expect(panel).to_have_css('background-color','rgb(22, 37, 58)')
        check_palette(page)
        page.evaluate("document.documentElement.dataset.theme='light'")
        expect(panel).to_have_css('background-color','rgb(255, 255, 255)')
        check_palette(page)
        assert not errors,errors
        page.close()
        print('Appearance passed',width)
    browser.close()
