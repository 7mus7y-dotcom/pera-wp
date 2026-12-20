"""Exercise the small plugin styles without a WordPress database."""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright

root=Path(__file__).resolve().parents[2]
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.getenv('CHROMIUM'), args=['--no-sandbox'])
    for width in (320, 782, 1440):
        page=browser.new_page(viewport={'width':width,'height':800},reduced_motion='reduce')
        for plugin in ('pera-301-redirects','pera-multilingual','pera-webp-tools'):
            table='pera-redirects-table' if plugin=='pera-301-redirects' else 'pera-admin-translations'
            region='pera-redirects-table-scroll' if plugin=='pera-301-redirects' else ''
            page.set_content(f"""<body class="wp-admin"><div id="wpbody-content">
              <div class="wrap"><h1>Native editor</h1></div>
              <div class="wrap pera-admin"><h1>Tools</h1>
              <div class="pera-admin-scroll {region}" tabindex="0"><table class="widefat striped {table}">
              <thead><tr><th>URL</th></tr></thead><tbody><tr><td><code>/{'long-url-'*35}</code></td></tr></tbody></table></div>
              <span data-tone="danger">Missing source file on disk.</span>
              </div></div></body>""")
            before=page.locator('.wrap h1').first.evaluate('e=>getComputedStyle(e).color')
            page.add_style_tag(path=root/plugin/'assets/pera-admin.css')
            if plugin=='pera-301-redirects':
                page.add_style_tag(path=root/plugin/'assets/admin.css')
            assert before==page.locator('.wrap h1').first.evaluate('e=>getComputedStyle(e).color')
            assert before!=page.locator('[data-tone]').evaluate('e=>getComputedStyle(e).color')
            assert page.evaluate('document.documentElement.scrollWidth')<=width
            page.keyboard.press('Tab')
            assert page.locator('.pera-admin-scroll:focus').count()==1
            if width<=782:
                assert page.locator('.pera-admin-scroll').evaluate('e=>e.scrollWidth>e.clientWidth')
            assert page.locator('td').evaluate('e=>getComputedStyle(e).display')=='table-cell'
        page.set_content('<body dir="rtl"><div class="pera-currency-toast is-visible">قیمت <span data-pera-money>USD 1,200</span></div></body>')
        page.add_style_tag(path=root/'pera-currency/assets/css/currency.css')
        assert page.locator('[data-pera-money]').evaluate('e=>getComputedStyle(e).direction')=='ltr'
        assert page.locator('.pera-currency-toast').evaluate('e=>getComputedStyle(e).transitionDuration')=='0s'
        box=page.locator('.pera-currency-toast').bounding_box()
        assert 0<=box['x'] and box['x']+box['width']<=width
        page.close()
        print(width,'passed')
    browser.close()
