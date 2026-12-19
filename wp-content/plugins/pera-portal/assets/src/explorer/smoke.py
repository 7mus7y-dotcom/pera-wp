from playwright.sync_api import sync_playwright
import re,json,pathlib,os
plugin = pathlib.Path(__file__).resolve().parents[3]
s=(plugin/"templates/portal-shell.php").read_text()
s=s[s.index('<section'):]
s=re.sub(r'<\?php echo esc_url\(add_query_arg.*?\?>','/portal-3d.js',s)
s=re.sub(r"<\?php echo esc_html__\('([^']*)'.*?\?>",r'\1',s)
s=re.sub(r'<\?php.*?\?>','',s)
html="""<!doctype html><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/portal-viewer.css"><link rel="stylesheet" href="/portal-compat.css"><script>window.PeraPortalConfig={building_id:1,floor_id:3,rest_url:'/api/'}</script>"""+s+'<script src="/portal-viewer.js"></script>'
def handle(route):
 path=route.request.url.split('test/')[-1]
 if path=='':return route.fulfill(body=html,content_type='text/html')
 if path.startswith('api/floors'):return route.fulfill(json=[dict(id=i,title='Level '+str(i),floor_number=str(i)) for i in range(1,5)])
 if path.startswith('api/units'):
  f=path.split('floor_id=')[1][0]
  return route.fulfill(json=[dict(id=i+1,unit_code='A'+f+str(i),price=5000+i*1000,status=status) for i,status in enumerate(['available','sold','reserved','available'])])
 if path.startswith('api/floor?'):
  f=path.split('floor_id=')[1][0]
  return route.fulfill(content_type='image/svg+xml',body='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 30">'+''.join(f'<rect id="A{f}{i}" width="28" height="28" x="{30*i}"/>' for i in range(4))+'</svg>')
 return route.fulfill(path=plugin/'assets/dist'/path)
with sync_playwright() as p:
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
   q('[data-save]').click()
   assert q('[data-shortlist-count]').first.inner_text()=='1'
   q('[data-status-filter=sold]').evaluate('el=>el.click()')
   assert not units.nth(1).is_visible()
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
   assert not errors,errors
   print('passed',width)
  finally:
   print(errors,q('.pp3-switch span').text_content())
   b.close()
