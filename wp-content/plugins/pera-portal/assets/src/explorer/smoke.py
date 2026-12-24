from playwright.sync_api import sync_playwright, expect
from urllib.parse import parse_qs, urlsplit
import re,json,pathlib,os
plugin = pathlib.Path(__file__).resolve().parents[3]
s=(plugin/"templates/portal-shell.php").read_text()
s=s[s.index('<section'):]
s=re.sub(r'<\?php echo esc_url\(add_query_arg.*?\?>','/portal-3d.js',s)
s=re.sub(r"<\?php echo esc_html__\('([^']*)'.*?\?>",r'\1',s)
s=re.sub(r'<\?php.*?\?>','',s)
html="""<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/identity.css"><link rel="stylesheet" href="/portal-viewer.css"><link rel="stylesheet" href="/portal-compat.css"><link rel="stylesheet" href="/phone.css"><script>window.PeraPortalConfig={building_id:1,floor_id:3,rest_url:'/api/',shortlist_scope:'1-7',reservations:true,quote_client_lookup:true,buildings:[{id:1,title:'North'},{id:2,title:'South'}]}</script>"""+s+'<script src="/phone.js"></script><script src="/portal-viewer.js"></script>'
def units_for(f):
 return [dict(id=int(f)*10+i+1,unit_code='A'+str(f)+str(i),price=5000+i*1000,status=status,
              floor_id=int(f),floor_number=str(f),slot=i,currency='USD',bedrooms='3' if i==0 else '2',
              view='Sea' if i==0 else 'Park',orientation='South',balcony='yes',terrace='no',
              price_per_sqm=50+i,net_size=80,gross_size=100,unit_type='3+1' if i==0 else '2+1')
         for i,status in enumerate(['available','sold','reserved','available'])]

plans=[
 dict(label='Cash',discount_bp=1000,deposit_bp=10000,months=0,currency='USD',list_minor=500000,
      discount_minor=50000,total_minor=450000,deposit_minor=450000,balance_minor=0,instalments=[],revision='cash'),
 dict(label='12 months',discount_bp=500,deposit_bp=5000,months=12,currency='USD',list_minor=500000,
      discount_minor=25000,total_minor=475000,deposit_minor=237500,balance_minor=237500,
      instalments=[19792]*8+[19791]*4,revision='monthly')]
active=[]
events=[]
quote_payloads=[]
def handle(route):
 path=route.request.url.split('test/')[-1]
 if path.split('?')[0]=='':return route.fulfill(body=html,content_type='text/html')
 if path.startswith('api/reservations'):
  if route.request.method=='POST':
   req=route.request.post_data_json
   assert req['unit_id']==31
   action=req['operation']
   if action=='hold':
    assert req['client_ref']=='CLIENT-42'
    active.append(dict(id=1,unit_id=31,unit_code='A30',floor_id=3,building_id=1,advisor='Alex',actor='Alex',
       client_ref='CLIENT-42',own=True,event='held',price=5000,currency='USD',created=1700000000,expires=2000000000))
   elif action=='approve':
    assert req['event_id']==1 and req['deposit']=='500' and req['receipt_ref']=='R-1'
    active[0]=dict(active[0],event='approved',expires=0,deposit=500,receipt_ref='R-1',id=2)
   elif action=='release':
    assert req['event_id']==2 and req['reason']=='Client withdrew'
    active.clear()
   events.append(action)
   return route.fulfill(json={'event_id':len(events)})
  return route.fulfill(json=dict(history=active,active=active,manager=True,hours=24,
      status='reserved' if active else 'available'))
 if path.startswith('api/clients?'):
  args=parse_qs(urlsplit(route.request.url).query)
  assert args['lookup']==['quote']
  return route.fulfill(json={'rows':[dict(id=42,name='Sample Buyer',email='sample@example.test',phone='+905551234567')]})
 if path=='api/quotes':
  payload=route.request.post_data_json
  quote_payloads.append(payload)
  assert payload['quoted_price']==4750 and payload['currency']=='USD' and payload['payment_revision']=='monthly'
  return route.fulfill(json=dict(quote_reference='Q-123',public_url='/quote/test'))
 if path.startswith('api/comparison?'):
  ids=parse_qs(urlsplit(route.request.url).query)['ids'][0].split(',')
  return route.fulfill(json=[dict(u,building_id=building,building_title='North' if building==1 else 'South',
      id=u['id']+100*(building-1),currency='USD' if building==1 else 'TRY',payment_options='Cash | 12 months',
      payment_plans=plans if building==1 and u['id']==31 else [],
      detail_plan_url='/test.pdf',detail_plan_mime='application/pdf')
      for building in [1,2] for f in range(1,5) for u in units_for(f) if str(u['id']+100*(building-1)) in ids])
 if path.startswith('api/floors'):return route.fulfill(json=[dict(id=i,title='Level '+str(i),floor_number=str(i)) for i in range(1,5)])
 if path.startswith('api/units'):
  f=path.split('floor_id=')[1][0]
  return route.fulfill(json=[dict(u,id=u['id']+(100 if 'building_id=2' in path else 0),
      status='reserved' if active and u['id']==31 else u['status']) for u in units_for(f)])
 if path.startswith('api/unit-search?'):
  args=dict((k,v[0]) for k,v in parse_qs(urlsplit(route.request.url).query,keep_blank_values=True).items())
  all_units=[u for f in range(1,5) for u in units_for(f)]
  if args['building_id']=='2':
   for u in all_units:u['id']+=100
  def matches(u):
   for key,val in args.items():
    if key=='statuses' and u['status'] not in val.split(','):return False
    if key=='q' and val not in u['unit_code']:return False
    if key.endswith('_min') and float(u[key[:-4]])<float(val):return False
    if key.endswith('_max') and float(u[key[:-4]])>float(val):return False
    if key in u and str(u[key])!=val:return False
   return True
  return route.fulfill(json=dict(matches=list(filter(matches,all_units)),layout={i:4 for i in range(1,5)},
   options={k:sorted(set(u[k] for u in all_units)) for k in ['currency','bedrooms','orientation','view']}))
 if path.startswith('api/floor?'):
  f=path.split('floor_id=')[1][0]
  return route.fulfill(content_type='image/svg+xml',body='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 30">'+''.join(f'<rect id="A{f}{i}" width="28" height="28" x="{30*i}"/>' for i in range(4))+'</svg>')
 return route.fulfill(path=plugin/'assets/dist'/path)
def run_smoke(p):
 for width in (1360,820,390,400):
  b=p.chromium.launch(executable_path=os.getenv('CHROMIUM'),args=['--no-sandbox','--enable-unsafe-swiftshader','--use-angle=swiftshader']+(['--disable-webgl'] if width==400 else []))
  page=b.new_page(viewport={'width':width,'height':900},has_touch=width<900)
  page.set_default_timeout(5500)
  errors=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.on('console',lambda m:print(m.text[:180]) if m.type in ['error','warning'] else None)
  page.route('**/*',handle)
  page.goto('https://portal.test/')
  q=page.locator
  try:
   info=q('.pp-find [role=status]')
   expect(info).to_contain_text('16 units')
   assert not page.evaluate('performance.getEntriesByType("resource").some(r=>r.name.includes("portal-3d"))')
   q('.pp3-switch button').last.click()
   if width==400:
    page.wait_for_function('document.querySelector(".pp3-switch span").textContent.includes("unavailable")')
    assert q('.pera-portal-svg-placeholder').is_visible()
    print('fallback OK');continue
   units=q('[data-units] button')
   units.first.wait_for()
   q('canvas').click(position={'x':q('canvas').bounding_box()['width']/2,'y':q('canvas').bounding_box()['height']*.37})
   print(width,'pick',page.url)
   assert 'unit=' in page.url
   units.first.click()
   panel=q('.pp-offers')
   expect(panel.locator('.pp-payment')).to_have_count(2)
   submit=q('.pera-portal-quote-form [type=submit]')
   expect(submit).to_be_disabled()
   panel.get_by_text('Use Cash',exact=True).click()
   expect(q('[name=quoted_price]')).to_have_value('4500.00')
   panel.get_by_text('Use 12 months',exact=True).click()
   expect(q('[name=quoted_price]')).to_have_value('4750.00')
   expect(q('[name=quoted_price]')).not_to_be_editable()
   panel.locator('summary').click()
   expect(panel.locator('details div')).to_have_count(12)
   q('[name=expires_at]').fill('2035-12-31T16:30')
   form=q('.pera-portal-quote-form')
   form.get_by_label('Country code',exact=True).select_option('GB')
   form.locator('[name=client_phone]').fill('7700900123')
   page.route('**/api/quotes',lambda route:route.fulfill(status=409,json={'message':'Terms changed'}),times=1)
   submit.click()
   expect(q('.pera-portal-quote-result')).to_contain_text('Terms changed')
   expect(submit).to_be_disabled()
   panel.get_by_text('Use 12 months',exact=True).click()
   submit.click()
   expect(q('.pera-portal-quote-result')).to_contain_text('Q-123')
   assert quote_payloads[-1]['client_phone']=='+447700900123' and quote_payloads[-1]['desk_client']==0
   form.get_by_label('Find existing client').fill('Sample')
   form.get_by_role('button',name=re.compile('Sample Buyer #42')).click()
   expect(form.locator('[name=client_name]')).to_have_value('Sample Buyer')
   expect(form.locator('[name=client_email]')).to_have_value('sample@example.test')
   expect(form.get_by_label('Country code',exact=True)).to_have_value('TR')
   expect(form.locator('[name=client_phone]')).to_have_value('5551234567')
   expect(form.locator('[name=client_phone]')).not_to_be_editable()
   submit.click()
   expect(q('.pera-portal-quote-result')).to_contain_text('Q-123')
   assert quote_payloads[-1]['desk_client']==42 and not quote_payloads[-1]['client_phone'] and not quote_payloads[-1]['client_email']
   form.get_by_role('button',name='Use manual client details').click()
   expect(form.get_by_label('Country code',exact=True)).to_have_value('GB')
   expect(form.locator('[name=client_phone]')).to_have_value('7700900123')
   q('[data-save]').click()
   assert q('[data-shortlist-count]').first.inner_text()=='1'
   q('[data-status-filter=sold]').evaluate('el=>el.click()')
   expect(info).to_contain_text('12 units')
   if q('[data-overview]').inner_text()=='Current floor':q('[data-overview]').click()
   expect(units.nth(1)).to_be_hidden()
   q('[data-color-mode=price]').first.evaluate('el=>el.click()')
   page.wait_for_timeout(100)
   print('price',units.first.get_attribute('style'))
   assert 'hsl(' in units.first.get_attribute('style')
   q('.pp3 select').select_option('355')
   q('.pp3 input').evaluate('el=>{el.value=16;el.dispatchEvent(new Event("input"))}')
   assert q('.pp3 output').text_content()=='16:00'
   q('.pp3-switch button').first.click()
   assert q('svg #A30.is-selected.is-shortlisted').count()==1
   q('.pp3-switch button').last.click()
   q('.pera-portal-floor-select').select_option('2')
   q('[data-units] button').filter(has_text='A20').wait_for()
   q('[name=bedrooms]').select_option('3')
   expect(info).to_contain_text('4 units')
   q('[data-expand]').click()
   q('[name=floor_number_min]').fill('3')
   q('[name=view]').select_option('Sea')
   expect(info).to_contain_text('2 units')
   expect(units).to_have_count(2)
   expect(q('[data-rows] button:first-child')).to_have_count(2)
   assert 'pf_view=Sea' in page.url
   q('[name=sort]').select_option('-price')
   expect(info).to_contain_text('2 units')
   expect(units).to_have_count(2)
   assert q('.pp-find').evaluate('el=>el.scrollWidth<=el.clientWidth+1')
   assert q("[name=currency]").bounding_box()["width"] > 90
   units.filter(has_text='A40').click()
   expect(q('svg #A40')).to_have_class(re.compile('is-selected'))
   expect(q('svg #A41')).to_have_class(re.compile('is-hidden'))
   assert 'floor_id=4' in page.url and 'unit=A40' in page.url
   q('[name=q]').fill('bad')
   q('[name=q]').fill('A30')
   expect(info).to_contain_text('1 unit')
   q('[data-rows] button:first-child').first.click()
   expect(q('svg #A30')).to_have_class(re.compile('is-selected'))
   q('[name=price_max]').fill('20')
   expect(info).to_contain_text('No matches')
   q('.pp-find [type=reset]').click()
   expect(info).to_contain_text('16 units')
   assert 'pf_' not in page.url
   q('[name=price_max]').fill('6000')
   expect(info).to_contain_text('8 units')
   page.reload()
   expect(info).to_contain_text('8 units')
   assert q('[name=price_max]').input_value()=='6000'
   q('[data-expand]').click()
   q('[name=price_min]').fill('7000')
   expect(info).to_contain_text('Check the ranges')
   page.route('**/api/unit-search?*',lambda route:route.fulfill(status=503),times=1)
   q('[name=price_min]').fill('5500')
   expect(info).to_contain_text('unavailable')
   q('.pp-find [type=submit]').click()
   expect(info).to_contain_text('4 units')
   # The original 3D selection has survived changing floors, filters and reload.
   expect(q('[data-jump]').first).to_have_text('Compare (1)')
   q('.pp-find [type=reset]').click()
   expect(info).to_contain_text('16 units')
   q('[data-list]').click()
   q('[data-rows] [data-save-id="21"]').click()
   expect(q('[data-jump]').first).to_have_text('Compare (2)')
   q('[data-building]').select_option('2')
   expect(q('svg #A10')).to_have_count(1)
   q('.pera-portal-floor-select').select_option('3')
   expect(q('svg #A30')).to_have_count(1)
   assert not q('svg #A30.is-shortlisted').count()
   q('svg #A30').dispatch_event('click')
   expect(q('[name=quoted_price]')).to_be_editable()
   q('.pera-portal-unit-card [data-save-id]').click()
   q('[data-jump]').first.click()
   body=q('[data-compare-body]')
   expect(body).to_contain_text('South')
   expect(body).to_contain_text('North')
   expect(body).to_contain_text('Cash · 12 months')
   expect(body.locator('.pp-payment')).to_have_count(2)
   expect(body.locator('a')).to_have_count(3)
   expect(body.locator('button').filter(has_text='A30')).to_have_count(2)
   expect(q('[data-summary-total]')).to_contain_text('10,000 USD')
   expect(q('[data-summary-total]')).to_contain_text('5,000 TRY')
   assert 'compare_ids=31%2C21%2C131' in page.url
   page.reload()
   expect(body).to_contain_text('South')
   body.locator('[aria-label="Remove North A30"]').click()
   expect(q('[data-jump]').first).to_have_text('Compare (2)')
   expect(q('svg #A30.is-shortlisted')).to_have_count(1)
   body.locator('button').filter(has_text='A20').click()
   expect(q('svg #A20.is-selected.is-shortlisted')).to_have_count(1)
   assert 'building_id=1' in page.url
   page.goto('https://portal.test/')
   expect(q('[data-jump]').first).to_have_text('Compare (2)')
   expect(q('[data-compare-body]')).to_contain_text('South')
   page.route('**/api/comparison?*', lambda route:route.fulfill(status=503), times=1)
   q('[data-jump]').first.click()
   expect(q('[data-compare-retry]')).to_be_visible()
   expect(q('[data-jump]').first).to_have_text('Compare (2)')
   q('[data-compare-retry]').click()
   expect(q('[data-compare-notice]')).to_have_text('')
   q('[data-shortlist-clear]').click()
   page.reload()
   expect(q('[data-jump]').first).to_have_text('Compare (0)')
   assert 'compare_ids' not in page.url
   page.goto('https://portal.test/?units=A30')
   expect(body).to_contain_text('North')
   expect(q('svg #A30.is-shortlisted')).to_have_count(1)
   assert 'compare_ids=31' in page.url
   page.goto('https://portal.test/?compare_ids=999999,31')
   expect(q('[data-compare-notice]')).to_contain_text('Unavailable units')
   expect(q('[data-jump]').first).to_have_text('Compare (1)')
   desk=q('[data-booking-panel]')
   q('svg #A30').dispatch_event('click')
   desk.locator('[name=client_ref]').fill('CLIENT-42')
   desk.locator('[data-booking-action=hold]').click()
   expect(desk).to_contain_text('Held by Alex')
   expect(q('svg #A30')).to_have_class(re.compile('status-reserved'))
   desk.locator('[name=deposit]').fill('500')
   desk.locator('[name=receipt_ref]').fill('R-1')
   desk.locator('[data-booking-action=approve]').click()
   expect(desk).to_contain_text('Reserved by Alex')
   expect(desk).to_contain_text('R-1')
   desk.locator('[name=reason]').fill('Client withdrew')
   desk.locator('[data-booking-action=release]').click()
   expect(desk).to_contain_text('Hold for 24 hours')
   expect(q('svg #A30')).to_have_class(re.compile('status-available'))
   assert events[-3:]==['hold','approve','release']
   assert not errors,errors
   print('passed',width)
  finally:
   print(errors,q('.pp3-switch span').text_content())
   b.close()

if __name__ == '__main__':
 with sync_playwright() as p:
  run_smoke(p)
