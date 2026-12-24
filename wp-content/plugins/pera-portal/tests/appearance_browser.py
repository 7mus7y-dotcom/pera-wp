"""Check the workspace, embedded viewer and public offer without host CSS."""
import os
import subprocess
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright,expect
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'assets/src/explorer'))
import smoke

def render(view):
    return subprocess.check_output([os.getenv('PHP_BIN','php'),'tests/office.php',view,os.getenv('PERA_UI_TEST','standalone')]).decode()

views={'quote':render('quote'),'viewer':render('viewer').replace('VIEWER_FIXTURE',smoke.html[smoke.html.index('<script>'):])}
def handler(route):
    key=urlsplit(route.request.url).path.lstrip('/')
    if key.startswith('ui/assets/'):
        return route.fulfill(path=Path('../pera-ui')/key[3:])
    if key in views:
        return route.fulfill(content_type='text/html',body=views[key])
    smoke.handle(route)

def empty_handler(route):
    path = urlsplit(route.request.url)
    args = parse_qs(path.query)
    if path.path == '/api/floors' and args.get('building_id') == ['2']:
        return route.fulfill(json=[])
    if path.path == '/api/units' and args.get('floor_id') == ['3']:
        rows=smoke.units_for('3')
        rows[0]['price']=360500
        rows[1].update(price=1234567.5,currency='EUR')
        rows[2]['price']=None
        return route.fulfill(json=rows)
    if path.path == '/api/units' and args.get('floor_id') == ['2']:
        return route.fulfill(json=[])
    if path.path == '/api/floor' and args.get('floor_id') == ['2']:
        return route.fulfill(status=404)
    smoke.handle(route)

def check_empty_building(page):
    page.unroute('**/*')
    page.route('**/*', empty_handler)
    page.goto('https://portal.test/')
    q = page.locator
    page.evaluate("document.documentElement.dataset.theme='dark'")
    expect(q('.pp-find [role=status]')).to_contain_text('16 units')
    q('svg #A30').click()
    tip = q('.pera-portal-tooltip')
    close = tip.get_by_role('button', name='Close unit information')
    expect(tip).to_be_visible()
    expect(tip).to_contain_text('360,500 USD')
    price=q('.pera-portal-unit-card__price-value')
    expect(price).to_have_text('360,500 USD')
    expect(price).to_have_css('color','rgb(241, 245, 251)')
    expect(q('.pera-portal-unit-card__price p').first).to_have_css('color','rgb(177, 191, 209)')
    expect(close).to_have_css('color', 'rgb(255, 255, 255)')
    page.evaluate("document.documentElement.dataset.theme='light'")
    expect(close).to_have_css('color', 'rgb(6, 21, 43)')
    expect(price).to_have_css('color','rgb(25, 40, 62)')
    expect(q('.pera-portal-unit-card__price p').first).to_have_css('color','rgb(83, 97, 116)')
    page.evaluate("document.documentElement.dataset.theme='dark'")
    close.click()
    expect(tip).to_be_hidden()
    expect(q('.pera-portal-unit-card')).to_contain_text('A30')
    q('svg #A31').dispatch_event('click')
    expect(price).to_have_text('1,234,567.5 EUR')
    q('svg #A32').dispatch_event('click')
    expect(price).to_have_text('—')
    # Readable captions use the same semantic muted token in both appearances.
    for theme, color in [('dark','rgb(177, 191, 209)'), ('light','rgb(83, 97, 116)')]:
        page.evaluate("(theme) => document.documentElement.dataset.theme=theme", theme)
        for selector in ['[data-model-caption]', '[data-instructions]', '.pera-portal-panel__subtitle']:
            expect(q(selector).first).to_have_css('color', color)
    building = q('[data-building]')
    floor = q('.pera-portal-floor-select')
    building.select_option('2')
    expect(building).to_have_value('2')
    expect(building).to_be_enabled()
    expect(floor).to_be_disabled()
    expect(floor).to_contain_text('No floors available')
    expect(q('.pera-portal-svg-placeholder')).to_contain_text('No inventory available yet.')
    expect(q('.pera-portal-unit-card')).to_have_count(0)
    expect(q('.pp-find')).to_be_hidden()
    expect(q('[data-bookings]')).to_be_hidden()
    assert parse_qs(urlsplit(page.url).query).get('building_id') == ['2']
    assert not {'unit','floor_id'} & parse_qs(urlsplit(page.url).query).keys()
    building.select_option('1')
    expect(q('svg #A10')).to_be_attached()
    expect(floor).to_have_value('1')
    expect(q('.pp-find')).to_be_visible()
    floor.select_option('2')
    expect(q('.pera-portal-svg-placeholder')).to_contain_text('Floor plan not available yet.')
    expect(q('.pera-portal-panel--details')).to_contain_text('No apartments added to this floor yet.')
    # The same state is valid via a deep link with stale floor/unit parameters.
    page.goto('https://portal.test/?building_id=2&floor_id=3&unit=A30')
    expect(building).to_have_value('2')
    expect(q('.pera-portal-svg-placeholder')).to_contain_text('No inventory available yet.')
    expect(q('.pera-portal-unit-card')).to_have_count(0)
    assert not {'unit','floor_id'} & parse_qs(urlsplit(page.url).query).keys()

def check_quote_client(page):
    page.unroute('**/*')
    page.route('**/*',smoke.handle)
    page.goto('https://portal.test/')
    q=page.locator
    expect(q('svg #A30')).to_be_attached()
    q('svg #A30').dispatch_event('click')
    q('.pp-offers').get_by_text('Use 12 months',exact=True).click()
    form=q('.pera-portal-quote-form')
    form.locator('[name=expires_at]').fill('2035-12-31T16:30')
    country=form.get_by_label('Country code',exact=True)
    phone=form.locator('[name=client_phone]')
    expect(country.locator('option[value^="+"]')).to_have_count(0)
    expect(country.locator('option[value="GB"]')).to_have_text('+44 GB — United Kingdom')
    expect(country.locator('option[value="US"]')).to_have_text('+1 US — United States')
    expect(country.locator('option[value="CA"]')).to_have_text('+1 CA — Canada')
    phone.fill('+14165550123')
    phone.blur()
    expect(country).to_have_value('+1')
    expect(country.locator('option:checked')).to_contain_text('+1 US/CA/')
    expect(country.locator('option[value^="+"]')).to_have_count(1)
    assert phone.evaluate('el => window.PeraPortalPhone.value(el)')=='+14165550123'
    country.select_option('CA')
    expect(country.locator('option[value^="+"]')).to_have_count(0)
    # A pasted number with the same prefix preserves an explicitly chosen country.
    phone.fill('+14165550124')
    phone.blur()
    expect(country).to_have_value('CA')
    phone.fill('+447700900123')
    phone.blur()
    expect(country).to_have_value('+44')
    expect(country.locator('option:checked')).to_have_text('+44 GB/GG/IM/JE')
    # Linking and unlinking a client restores an unresolved prefix and exact number.
    form.get_by_label('Find existing client').fill('Sample')
    form.get_by_role('button',name='Sample Buyer #42',exact=False).click()
    expect(country).to_have_value('TR')
    expect(country.locator('option[value^="+"]')).to_have_count(0)
    form.get_by_role('button',name='Use manual client details').click()
    expect(country).to_have_value('+44')
    expect(country.locator('option:checked')).to_have_text('+44 GB/GG/IM/JE')
    expect(phone).to_have_value('7700900123')
    assert phone.evaluate('el => window.PeraPortalPhone.value(el)')=='+447700900123'
    country.select_option('GB')
    expect(country.locator('option[value^="+"]')).to_have_count(0)
    phone.fill('7700900123')
    submit=form.locator('[type=submit]')
    submit.click()
    expect(q('.pera-portal-quote-result')).to_contain_text('Q-123')
    assert smoke.quote_payloads[-1]['client_phone']=='+447700900123'
    assert smoke.quote_payloads[-1]['desk_client']==0
    form.get_by_label('Find existing client').fill('Sample')
    form.get_by_role('button',name='Sample Buyer #42',exact=False).click()
    expect(form.locator('[name=client_name]')).to_have_value('Sample Buyer')
    expect(form.locator('[name=client_email]')).to_have_value('sample@example.test')
    expect(form.get_by_label('Country code',exact=True)).to_have_value('TR')
    expect(form.locator('[name=client_phone]')).to_have_value('5551234567')
    expect(form.locator('[name=client_phone]')).not_to_be_editable()
    with page.expect_response('**/api/quotes'):
        submit.click()
    expect(q('.pera-portal-quote-result')).to_contain_text('Q-123')
    assert smoke.quote_payloads[-1]['desk_client']==42
    assert not smoke.quote_payloads[-1]['client_phone'] and not smoke.quote_payloads[-1]['client_email']
    form.get_by_role('button',name='Use manual client details').click()
    expect(form.get_by_label('Country code',exact=True)).to_have_value('GB')
    expect(form.locator('[name=client_phone]')).to_have_value('7700900123')

def check_comparison(page, workspace):
    page.unroute('**/*')
    page.route('**/*',handler)
    # Load actual comparison rows, with distinct prices, plan links and payment options.
    path = 'viewer' if workspace else ''
    page.goto('https://portal.test/' + path + '?compare_ids=31,32,131')
    table = page.locator('.pera-portal-compare__table')
    expect(table).to_be_visible()
    expect(table.locator('tbody tr')).to_have_count(15)
    expect(table).to_contain_text('5,000 USD')
    expect(table).to_contain_text('6,000 USD')
    expect(table).to_contain_text('South')
    expect(table.get_by_role('link',name='Open plan').first).to_be_attached()
    # Reproduce generic host table rules loaded after the viewer styles. A row-only
    # background does not override a background set directly on td/th.
    page.add_style_tag(content="""
        table th { color: white; background: #f5f5f5; }
        table tbody > tr:nth-child(even) > td { background: #f5f5f5; }
        table tbody > tr:hover > td { background: #eee; }
        table td, table th { border: 1px solid white; }
        table td a { color: white; }
    """)
    for theme in ('dark','light'):
        if workspace:
            page.evaluate("(theme) => document.documentElement.dataset.peraResolved=theme",theme)
        else:
            page.evaluate("(theme) => document.documentElement.dataset.theme=theme",theme)
        page.mouse.move(0,0)
        result = table.evaluate("""table => {
            const probe = document.createElement('span');
            table.parentElement.append(probe);
            const color = token => {
                probe.style.color = 'var(' + token + ')';
                return getComputedStyle(probe).color;
            };
            const text = color('--portal-text'), link = color('--portal-link');
            const border = color('--portal-border');
            const stripe = color('--portal-surface-2'), plain = color('--portal-surface');
            probe.remove();
            const ctx = document.createElement('canvas').getContext('2d');
            const luminance = color => {
                ctx.fillStyle = color;
                ctx.fillRect(0,0,1,1);
                const [r,g,b] = Array.from(ctx.getImageData(0,0,1,1).data,n => n/255)
                    .map(x => x <= .04045 ? x/12.92 : ((x+.055)/1.055)**2.4);
                return .05 + .2126*r + .7152*g + .0722*b;
            };
            const contrast = (fg,bg) => {
                const ratio = luminance(fg)/luminance(bg);
                return Math.max(ratio,1/ratio);
            };
            const errors = [];
            Array.from(table.tBodies[0].rows).forEach((row,i) => {
                const expected = i % 2 ? plain : stripe;
                Array.from(row.cells).forEach(cell => {
                    const style = getComputedStyle(cell);
                    if (style.color !== text || style.backgroundColor !== expected ||
                        style.borderBottomColor !== border || style.borderTopWidth !== '0px' ||
                        contrast(style.color,style.backgroundColor) < 4.5) {
                        errors.push([i,cell.textContent,style.color,style.backgroundColor,expected]);
                    }
                    for (const a of cell.querySelectorAll('a')) {
                        const fg = getComputedStyle(a).color;
                        if (fg !== link || contrast(fg,style.backgroundColor) < 4.5)
                            errors.push(['link',i,fg,expected]);
                    }
                });
            });
            return {errors,distinct:stripe !== plain,text};
        }""")
        assert not result['errors'] and result['distinct'], (theme,workspace,result)
        assert result['text'] == ('rgb(241, 245, 251)' if theme == 'dark' else 'rgb(25, 40, 62)'),result
        # Hover must theme all cells including the sticky row heading.
        row = table.locator('tbody tr').nth(1)
        row.locator('th').hover()
        assert row.evaluate("""row => {
            const probe = document.createElement('span');
            probe.style.background = 'var(--po-tint)';
            row.closest('table').parentElement.append(probe);
            const expected = getComputedStyle(probe).backgroundColor;
            probe.remove();
            return Array.from(row.cells).every(cell => getComputedStyle(cell).backgroundColor === expected);
        }"""),(theme,workspace)
    page.mouse.move(0,0)
    # The label column stays put while the apartment columns scroll on mobile.
    assert page.locator('.pera-portal-compare__wrap').evaluate("""wrap => {
        const heading = wrap.querySelector('th');
        const before = heading.getBoundingClientRect().left;
        wrap.scrollLeft = wrap.scrollWidth;
        return wrap.scrollWidth <= wrap.clientWidth ||
            (wrap.scrollLeft > 0 && Math.abs(before - heading.getBoundingClientRect().left) < 1);
    }""")
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')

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
        if width in (1440,390):
            check_empty_building(page)
            check_quote_client(page)
            check_comparison(page,workspace=True)
            check_comparison(page,workspace=False)
        assert not errors,errors
        page.close()
        print('Appearance passed',width)
    browser.close()
