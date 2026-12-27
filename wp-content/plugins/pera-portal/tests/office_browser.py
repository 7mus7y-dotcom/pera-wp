"""Run from the plugin root with PHP CLI and Playwright Chromium."""
import os
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

html = {}
writes = []
errors = []
inventory_names = {'development':'Park','building':'Marina'}
inventory_deleted = set()
inventory_admin = True
client = dict(id=1, name='Alex Silva', stage='Proposal', advisor=7, events=[], units=[],
              reservations=[], quotes=[], shortlist=[])
desk = dict(rows=[client], reports=[dict(stage='Proposal', total=1, advisor=7)],
            owners={'7': 'Deniz'}, agenda=[dict(client=1, name='Alex Silva', kind='Call', due_at=1900000000, advisor=7)])
unit = dict(id=33, unit_code='A12', price=100, currency='USD', status='available', floor_id=2, floor_number=1, unit_type='2+1')


def serve(route):
    req = route.request
    url = urlsplit(req.url)
    query = parse_qs(url.query)
    if url.path == '/portal/':
        key = query.get('office', ['home'])[0]
        if key not in html:
            html[key] = subprocess.check_output([os.getenv('PHP_BIN', 'php'), 'tests/office.php', key, os.getenv('PERA_UI_TEST','standalone')])
        return route.fulfill(body=html[key], content_type='text/html')
    if url.path.startswith('/portal/building/'):
        return route.fulfill(body='Viewer', content_type='text/html')
    if url.path.startswith('/ui/assets/'):
        return route.fulfill(path=Path('../pera-ui') / url.path[4:])
    if url.path.endswith(('.js', '.css', '.woff2', '.svg')):
        return route.fulfill(path=Path('assets/dist') / url.path.lstrip('/'))
    if not url.path.startswith('/api/'):
        return route.abort()
    assert req.headers['x-wp-nonce'] == 'fixture'
    if url.path == '/api/office/inventory':
        record = dict(unit_code='A12', unit_id=33, version='first', status='available', price='100', currency='USD')
        if req.method == 'POST':
            data = req.post_data_json
            writes.append((url.path, data))
            if data['op'] == 'structure' and data.get('kind') == 'rename':
                inventory_names[data['record_type']] = data['name']
                return route.fulfill(json={'id': data['id']})
            if data['op'] == 'structure' and data.get('kind') == 'delete_floor':
                assert data['id'] == 3 and data['parent'] == 12
                inventory_deleted.add(3)
                return route.fulfill(json={'id':3,'deleted':True})
            if data['op'] == 'structure' and data.get('kind') == 'delete_development':
                assert inventory_admin and data['id'] == 8 and data['confirm_name'] == 'Empty development'
                inventory_deleted.add(8)
                return route.fulfill(json={'id':8,'deleted':True})
            if data['op'] == 'preview':
                return route.fulfill(json={'changes': [{'before': record, 'after': dict(record, **data['rows'][0])}]})
            return route.fulfill(json={'saved': 1})
        if 'unit_id' in query:
            return route.fulfill(json=dict(events=[dict(time=1900000000, action='Update', name='Alex', before={'price':'95'}, after={'price':'100'})]))
        if 'floor_id' in query:
            if query['floor_id']==['3']:
                return route.fulfill(json=dict(units=[],columns=['floor_id','unit_id','unit_code']))
            return route.fulfill(json=dict(units=[record, dict(record, unit_code='A13', unit_id=34, held=True)],
                columns=['floor_id','unit_id','version','unit_code','unit_type','price','currency','status']))
        developments = [dict(id=7, name=inventory_names['development'])]
        if 8 not in inventory_deleted:
            developments.append(dict(id=8, name='Empty development'))
        if inventory_admin:
            for development in developments:
                development.update(can_delete=True, linked_buildings=1 if development['id']==7 else 0, trash_available=True)
        return route.fulfill(json=dict(pera_development=developments,
            pera_building=[dict(id=12, name=inventory_names['building'], parent=7)], pera_floor=[dict(id=2, name='First floor', parent=12, can_delete=True)]+([] if 3 in inventory_deleted else [dict(id=3,name='Empty floor',parent=12,can_delete=True)])))
    if req.method == 'POST':
        writes.append((url.path, req.post_data_json))
        return route.fulfill(json={'id': 1})
    routes = {
        '/api/office/pipeline': dict(columns=[
            dict(stage='Proposal',count=1,rows=[dict(client,revision=1,owner='Deniz',created_at=1700000000,details={'temperature':'Hot'})]),
            dict(stage='Qualified',count=0,rows=[])]),
        '/api/office/calendar': dict(items=[]),
        '/api/office/reception': dict(visits=[],today=[],advisors=[[7,'Deniz']]),
        '/api/office/partners': dict(manager=True,agents=[[9,'Agent']],agreements=[],referrals=[]),
        '/api/office/workflows': dict(hours={'Call':12}),
        '/api/office/setup': dict(brand={'accent':'#126452','name':'Marina','logo':''},language='en',timezone='Europe/Istanbul',checks={'HTTPS':True}),
        '/api/office/contracts': dict(approved=[dict(event=1,unit=33,name='Buyer',code='A12',building='Block',currency='USD',list=50000,deposit=10000)],contracts=[]),
        '/api/office/presentation': dict(title='Marina',editable=True,assets={'Tour':'https://portal.test/tour'}),
        '/api/office/performance': dict(archive=[],manager=True,report={'from':'2026-01-01','to':'2026-02-01','summary':{'contracts':1},'money':{},'stock':{'12':dict(name='Marina',available=20,reserved=5,sold=15)},'agents':{},'campaigns':{}}),
        '/api/office/messages': dict(rows=[]),
        '/api/routing': dict(users=[dict(id=7,name='Deniz'),dict(id=8,name='Ada')],version='v1',timezone='Europe/Istanbul',
            settings=dict(team={},enabled=False,reassign=False,fallback=0,reminder=5,deadline=15,escalation=30,transfer=60,
                          start='09:00',end='18:00',days=[1,2,3,4,5],hours=True)),
        '/api/responses': dict(total=1, counts={'Escalated':1},rows=[] if query.get('state')==['Reminder'] else [dict(enquiry=21,client=1,name='Alex Silva',owner='Deniz',reason='Campaign',moved=0,state='Escalated',deadline=1900000000)]),
        '/api/clients': client if 'id' in query else desk,
        '/api/reservations': dict(manager=True, hours=24, active=[
            dict(unit, unit_id=33, id=2, building_id=12, advisor='Deniz', client_ref='C1', event='held', expires=1900000000)]),
        '/api/unit-search': dict(matches=[] if query.get('q') == ['zzz'] else [unit]),
        '/api/office/plans': dict(rows=[], version='abc'),
        '/api/office/staff': dict(staff=[]),
    }
    route.fulfill(json=routes[url.path])


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv('CHROMIUM'), args=['--no-sandbox'])
    for width in (1360, 390):
        inventory_names.update(development='Park',building='Marina')
        inventory_deleted.clear()
        inventory_admin = True
        page = browser.new_page(viewport=dict(width=width, height=880))
        page.set_default_timeout(6000)
        page.on('pageerror', lambda e: errors.append(e))
        page.route('**/*', serve)

        def visit(key, label):
            page.goto('https://portal.test/portal/?office=' + key)
            expect(page.get_by_text(label, exact=True).first).to_be_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), key
            if os.getenv('SHOT'): page.screenshot(path='/tmp/'+key+str(width)+'.png', full_page=True)

        visit('login', 'Forgot your password?')
        visit('home', 'Alex Silva')
        expect(page.locator('.pera-card').first).to_be_visible()
        shared = os.getenv('PERA_UI_TEST') == 'shared'
        assert page.locator('link[href="/ui/assets/css/identity.css"]').count() == int(shared)
        assert page.locator('link[href="/identity.css"]').count() == int(not shared)
        if width == 390:
            page.locator('summary').click()
            expect(page.get_by_role('link', name='Staff accounts')).to_be_visible()
            page.locator('summary').click()
        if os.getenv('SHOT'):
            page.evaluate('document.fonts.ready')
            page.screenshot(path='/tmp/home%d.png' % width)
        assert page.evaluate("document.fonts.check('700 16px PeraUIMontserrat') || document.fonts.status==='loading'")
        page.get_by_role('button',name='Dark mode').click()
        expect(page.locator('html')).to_have_attribute('data-po-mode','dark')
        expect(page.locator('body')).to_have_css('background-color','rgb(12, 23, 40)')
        if os.getenv('SHOT'):
            page.screenshot(path='/tmp/dark%d.png' % width)
        page.get_by_role('button',name='Dark mode').click()
        if width>960:
            page.get_by_role('button',name='Compact menu').click()
            expect(page.locator('html')).to_have_attribute('data-po-compact','yes')
            page.get_by_role('button',name='Compact menu').click()
        visit('pipeline','Alex Silva')
        page.get_by_label('Move to').select_option('Qualified')
        expect(page.get_by_text('Alex Silva → Qualified')).to_be_visible()
        assert writes[-1][1]['revision']==1
        visit('calendar','Appointments and follow-ups')
        page.locator('select[name=view]').select_option('week')
        expect(page.locator('.ps-calendar button')).to_have_count(7)
        visit('reception','Check in')
        page.locator('[name=name]').fill('Sample Visitor')
        country=page.get_by_label('Country code',exact=True)
        expect(country.locator('option[value^="+"]')).to_have_count(0)
        expect(country.locator('option[value="AE"]')).to_have_text('+971 AE — United Arab Emirates')
        country.select_option('AE')
        page.locator('[name=phone]').fill('501234567')
        page.locator('[name=advisor]').select_option('7')
        page.get_by_role('button',name='Check in',exact=True).click()
        expect(page.get_by_text('Visit registered',exact=True)).to_be_visible()
        assert writes[-1][1]['phone']=='+971501234567'
        visit('partners','Save agreement')
        visit('workflows','Save rules')
        visit('messages','Recent conversations')
        visit('contracts','Convert to sale')
        page.get_by_text('Convert to sale').click()
        expect(page.get_by_label('Signed contract reference')).to_be_visible()
        assert page.locator('input[name=first]').get_attribute('type')=='date'
        visit('performance','Sales and inventory')
        expect(page.locator('.ps-chart')).to_contain_text('20 available · 5 reserved · 15 sold')
        assert page.locator('.ps-bar span').first.evaluate('e=>e.style.width')=='50%'
        page.emulate_media(media='print')
        expect(page.locator('.ps-chart')).to_be_visible()
        expect(page.locator('.po-rail')).to_be_hidden()
        if os.getenv('SHOT'): page.pdf(path='/tmp/report'+str(width)+'.pdf',format='A4')
        page.emulate_media(media='screen')
        visit('presentation','Open virtual tour')
        visit('setup','Save and check installation')
        visit('routing', 'Save routing rules')
        page.get_by_label('Automatic routing').check()
        page.get_by_label('Overflow advisor').select_option('8')
        page.get_by_label('Availability').first.select_option('on')
        page.get_by_label('Languages').first.fill('English, Turkish')
        page.get_by_text('Save routing rules').click()
        expect(page.get_by_text('Routing rules saved')).to_be_visible()
        assert writes[-1][1]['team'][0]['languages'] == 'English, Turkish'
        visit('responses', 'Alex Silva · #21')
        page.get_by_label('Response status').select_option('Reminder')
        expect(page.get_by_text('No pending enquiries match.')).to_be_visible()
        page.get_by_label('Response status').select_option('Escalated')
        page.get_by_text('Alex Silva · #21', exact=True).click()
        expect(page.get_by_text('Alex Silva · #1',exact=True)).to_be_visible()
        visit('buildings', 'Park')
        park = page.locator('.po-development').filter(has=page.get_by_role('heading', name='Park', exact=True))
        etiler = page.locator('.po-development').filter(has=page.get_by_role('heading', name='Etiler', exact=True))
        empty = page.locator('.po-development').filter(has=page.get_by_role('heading', name='Empty project', exact=True))
        legacy = page.locator('.po-development').filter(has=page.get_by_role('heading', name='Unassigned buildings', exact=True))
        assert park.locator('option').all_text_contents() == ['Garden residences','Marina tower']
        assert etiler.locator('option').all_text_contents() == ['Garden residences']
        expect(etiler.locator('select')).to_be_disabled()
        expect(etiler.get_by_role('link')).to_have_attribute('href','https://portal.test/portal/building/15/')
        expect(empty.get_by_role('link')).to_have_count(0)
        expect(legacy.get_by_role('link')).to_have_attribute('href','https://portal.test/portal/building/16/')
        park.locator('select').select_option('14')
        expect(park.get_by_role('link')).to_have_attribute('href','https://portal.test/portal/building/14/')
        page.reload()
        expect(park.locator('select')).to_have_value('14')
        park.locator('select').select_option('12')
        visit('inventory', 'A12')
        expect(page.locator('select[name=development]')).to_have_value('7')
        page.locator('select[name=development]').select_option('8')
        expect(page.locator('select[name=building]')).to_have_value('15')
        assert page.locator('select[name=building] option').count() == 1
        page.locator('select[name=development]').select_option('7')
        page.get_by_label('Search units').fill('zzz')
        expect(page.get_by_text('0 units')).to_be_visible()
        page.get_by_label('Search units').fill('')
        page.get_by_text('Edit', exact=True).click()
        page.get_by_label('List price').fill('120')
        page.get_by_text('Save unit').click()
        expect(page.get_by_text('Saved', exact=True)).to_be_visible()
        assert writes[-1][1]['price'] == '120'
        visit('manage', 'A12')
        for kind, id, prior, name in [('development',7,'Park','Renamed Park'),('building',12,'Marina','Renamed Marina')]:
            page.get_by_role('button',name='Rename '+kind,exact=True).click()
            dialog = page.get_by_role('dialog')
            expect(dialog.get_by_label('Name',exact=True)).to_have_value(prior)
            dialog.get_by_label('Name',exact=True).fill(name)
            dialog.get_by_role('button',name='Save name',exact=True).click()
            expect(page.get_by_text('Name updated',exact=True)).to_be_visible()
            assert writes[-1][1] == dict(op='structure',kind='rename',record_type=kind,id=id,name=name)
            expect(page.locator('.pi-context select[name="Building"]')).to_have_value('12')
            expect(page.locator('.pi-context select[name="Floor"]')).to_have_value('2')
            expect(page.locator('.pi-context select[name="'+kind.capitalize()+'"] option:checked')).to_have_text(name)
        if os.getenv('SHOT'):
            page.screenshot(path='/tmp/inventory%d.png' % width, full_page=True)
        expect(page.get_by_label('Select A13')).to_be_disabled()
        page.get_by_text('Select visible').click()
        page.get_by_text('Update selected (1)').click()
        page.get_by_label('Price change (%)').fill('-5')
        page.get_by_text('Preview changes').click()
        expect(page.get_by_text('List price: 100 → 95.00')).to_be_visible()
        page.get_by_text('Apply changes').click()
        expect(page.get_by_text('1 apartment saved')).to_be_visible()
        assert writes[-1][1]['rows'][0]['price'] == '95.00'
        page.get_by_text('History', exact=True).first.click()
        expect(page.get_by_text('Update · Alex')).to_be_visible()
        page.get_by_role('dialog').get_by_role('button',name='Close',exact=True).click()
        page.get_by_text('New apartment', exact=True).click()
        page.get_by_label('Apartment code').fill('A14')
        page.get_by_text('Preview changes').click()
        expect(page.get_by_text('Create A14')).to_be_visible()
        page.get_by_role('dialog').get_by_role('button',name='Close',exact=True).click()
        expect(page.get_by_role('button',name='Delete floor',exact=True)).to_be_disabled()
        page.locator('.pi-context select[name="Floor"]').select_option('3')
        page.get_by_role('button',name='Delete floor',exact=True).click()
        expect(page.get_by_role('dialog')).to_contain_text('Empty floor')
        page.get_by_role('button',name='Move to Trash',exact=True).click()
        expect(page.get_by_text('Floor moved to Trash',exact=True)).to_be_visible()
        expect(page.locator('.pi-context select[name="Floor"]')).to_have_value('2')
        assert writes[-1][1]==dict(op='structure',kind='delete_floor',id=3,parent=12)
        danger = page.get_by_role('region', name='Danger zone')
        expect(danger).to_be_visible()
        assert page.locator('#po-panel > :last-child').evaluate("(node) => node.classList.contains('pi-danger')")
        expect(danger.get_by_role('button',name='Delete development')).to_be_disabled()
        expect(danger).to_contain_text('Linked buildings: 1')
        page.locator('.pi-context select[name="Development"]').select_option('8')
        expect(danger.get_by_role('button',name='Delete development')).to_be_enabled()
        danger.get_by_role('button',name='Delete development').click()
        dialog = page.get_by_role('dialog')
        expect(dialog).to_contain_text('Empty development')
        dialog.get_by_label('Type the development name to confirm').fill('wrong')
        before = len(writes)
        dialog.get_by_role('button',name='Move to Trash').click()
        expect(dialog.get_by_text('Enter the current development name exactly to confirm.')).to_be_visible()
        assert len(writes)==before
        dialog.get_by_label('Type the development name to confirm').fill('Empty development')
        dialog.get_by_role('button',name='Move to Trash').click()
        expect(page.get_by_text('Development moved to Trash',exact=True)).to_be_visible()
        expect(page.locator('.pi-context select[name="Development"]')).to_have_value('')
        expect(page.locator('.pi-context select[name="Development"] option[value="8"]')).to_have_count(0)
        expect(danger).to_have_count(0)
        assert writes[-1][1]==dict(op='structure',kind='delete_development',id=8,confirm_name='Empty development')
        inventory_admin = False
        visit('manage', 'A12')
        expect(page.get_by_role('region',name='Danger zone')).to_have_count(0)
        inventory_admin = True
        visit('plans', 'Add plan')
        page.get_by_text('Add plan').click()
        page.get_by_label('Plan name').fill('Cash')
        page.get_by_text('Save plans').click()
        expect(page.get_by_text('Plans saved')).to_be_visible()
        assert writes[-1][1]['rows'][0]['label'] == 'Cash'
        visit('reservations', 'Approve')
        page.get_by_text('Approve', exact=True).click()
        page.get_by_role('dialog').get_by_role('button', name='Approve').click()
        expect(page.get_by_text('Saved', exact=True)).to_be_visible()
        assert writes[-1][1]['event_id'] == 2
        visit('staff', 'Create and email setup link')
        visit('settings', 'Save branding')
        visit('schedule', 'Next appointments and follow-ups')
        visit('clients', 'Alex Silva · #1')
        expect(page.locator('.pd-head')).to_be_hidden()
        page.get_by_text('Alex Silva · #1').click()
        expect(page.locator('.pd-head')).to_be_visible()
        page.get_by_text('Start viewing').click()
        page.wait_for_url('**/building/12/')
        assert page.evaluate("JSON.parse(sessionStorage.getItem('pera-desk-launch:7')).id") == 1
        assert not errors, errors
        print('Workspace passed', width)
        page.close()
    browser.close()

