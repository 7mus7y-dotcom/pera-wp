"""Run with Playwright Chromium. Mock the REST endpoints and exercise the real Portal UI."""
import os
import sys
from pathlib import Path
from urllib.parse import urlsplit,parse_qs
from playwright.sync_api import sync_playwright,expect
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'assets/src/explorer'))
import smoke

page_html=smoke.html.replace('<script src="/portal-viewer.js">','''<link rel="stylesheet" href="/desk.css">
<style>body{font-family:Arial,sans-serif}</style>
<script>window.PeraDeskConfig={url:"https://portal.test/api/clients",nonce:"fixture",user:"7",scope:"1-7",
advisors:[[7,"Alex"],[8,"Deniz"]],stages:["New lead","Contacted","Qualified","Appointment","Visited","Proposal","Reserved","Sold","Lost","Dormant"]}</script>
<script src="/desk.js"></script><script src="/portal-viewer.js">''')

def handle(route):
    req=route.request
    path=urlsplit(req.url).path
    if path=='/':
        return route.fulfill(body=page_html,content_type='text/html')
    if path=='/api/clients':
        if req.method=='POST':
            data=req.post_data_json
            op=data['operation']
            if op=='check':
                return route.fulfill(json={'matches':[{'id':23,'name':'Existing'}] if data.get('email')=='existing@example.test' else []})
            if op=='create':
                assert data['phone']=='+905551111111'
                client['details']={k:data[k] for k in ['language','layout','budget_max','currency']}
                client['enquiries']=[dict(id=3,received=1800000000,seen=0,payload=dict(source='Web',message=data['message']))]
                client.update(data)
            elif op=='activity':
                client['events'].append(dict(data,id=42,client=1,by='Alex',created_at=1800000000,due_at=data.get('due',0),done_at=0))
            elif op=='shortlist':
                client['shortlist']=data['units']
            elif op=='complete':
                client['events'][0]['done_at']=1800000010
            elif op=='edit':
                client.update(data)
            return route.fulfill(json={'id':1})
        if 'id' in parse_qs(urlsplit(req.url).query):
            return route.fulfill(json=client)
        return route.fulfill(json=dict(rows=[client] if client.get('name') else [],more=False,owners={'7':'Alex','8':'Deniz'},
            reports=[dict(total=1,advisor=7,source='Web',campaign='Çınar',stage='Qualified')],
            agenda=[dict(event,name='Ada') for event in client['events'] if event['due_at'] and not event['done_at']]))
    if req.method=='POST' and path in ['/api/quotes','/api/reservations']:
        data=req.post_data_json
        assert data['desk_client']==1
        if path=='/api/quotes':
            assert data['client_name']=='Ada' and not data['client_phone'] and not data['client_email']
            return route.fulfill(json=dict(quote_reference='Q-Desk',public_url='/quote/test'))
        holds.append(data['unit_id'])
        return route.fulfill(json={'event_id':1})
    return smoke.handle(route)

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox'])
    for width in [1360,820,390]:
        holds=[]
        client=dict(id=1,revision=1,owner='Alex',events=[],shortlist=[],units=[],quotes=[],reservations=[])
        page=browser.new_page(viewport={'width':width,'height':920})
        page.set_default_timeout(5000)
        page.on('dialog',lambda d:d.accept())
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/*',handle)
        page.goto('https://portal.test/')
        q=page.locator
        dialog=q('.pd-dialog')
        def click(text):
            page.get_by_role('button',name=text,exact=True).click()
        click('Sales desk')
        click('New lead')
        dialog.locator('[name=name]').fill('Ada')
        country=dialog.get_by_label('Country code',exact=True)
        expect(country.locator('option[value^="+"]')).to_have_count(0)
        expect(country.locator('option[value="TR"]')).to_contain_text('+90 TR —')
        country.select_option('TR')
        dialog.locator('[name=phone]').fill('5551111111')
        dialog.locator('[name=email]').fill('existing@example.test')
        expect(dialog.get_by_role('button',name='Open Existing #23')).to_be_visible()
        dialog.locator('[name=email]').fill('ada@example.test')
        dialog.locator('[name=message]').fill('Initial website enquiry')
        dialog.get_by_text('Customer',exact=True).click()
        dialog.locator('[name=language]').fill('Turkish')
        dialog.get_by_text('Purchase',exact=True).click()
        dialog.locator('[name=budget_max]').fill('550000')
        dialog.locator('[name=currency]').select_option('USD')
        dialog.locator('[name=source]').fill('Web')
        dialog.locator('[name=stage]').select_option('Qualified')
        click('Create lead')
        expect(dialog.locator('a').first).to_have_attribute('href','https://wa.me/905551111111')
        expect(dialog).to_contain_text('Preferred language: Turkish')
        dialog.locator('summary').filter(has_text='Enquiry history').click()
        expect(dialog.get_by_text('Web\nInitial website enquiry')).to_be_visible()
        dialog.locator('[name=kind]').select_option('Appointment')
        dialog.locator('[name=note]').fill('Discuss 3+1 units')
        dialog.locator('[name=when]').fill('2031-01-01T12:00')
        click('Save activity')
        expect(dialog).to_contain_text('Discuss 3+1 units')
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        click('Use in viewer')
        q('svg #A30').dispatch_event('click')
        q('.pera-portal-unit-card [data-save-id]').click()
        click('Save shortlist')
        expect(dialog).to_contain_text('Shortlist saved.')
        assert client['shortlist']==[31]
        click('Close')
        q('.pp-offers').get_by_text('Use Cash',exact=True).click()
        q('[data-log-plan]').click()
        expect(q('[data-log-plan]')).to_have_text('Discussion recorded')
        assert client['events'][-1]['kind']=='Payment discussion'
        q('[name=expires_at]').fill('2035-12-31T16:30')
        q('.pera-portal-quote-form [type=submit]').click()
        expect(q('.pera-portal-quote-result')).to_contain_text('Q-Desk')
        with page.expect_response('**/api/reservations'):
            q('[data-booking-action=hold]').click()
        assert holds==[31] and 'Ada' not in page.url and 'desk_client' not in page.url
        click('End session')
        click('Sales desk')
        click('Schedule')
        click('Complete')
        expect(dialog).to_contain_text('No pending items')
        click('Reports')
        expect(dialog).to_contain_text('Çınar')
        click('Clients')
        expect(dialog).to_contain_text('Ada')
        page.evaluate('sessionStorage.setItem("pera-desk-launch:1-7",JSON.stringify({id:1,at:Date.now(),path:"/"}))')
        page.reload()
        expect(page.get_by_role('button',name='End session')).to_be_visible()
        expect(q('[data-jump]').first).to_have_text('Compare (1)')
        assert not errors,errors
        print('Desk passed',width)
        page.close()
    browser.close()
