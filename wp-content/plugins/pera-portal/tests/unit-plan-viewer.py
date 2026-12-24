"""Verify the actual viewer handles selected-unit plan payloads and changes."""
import base64
import os
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'assets/src/explorer'))
import smoke

# Synthetic one-pixel image; no customer or production media is used.
pixel = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aYYQAAAAASUVORK5CYII=')
plans = {
    'A30': ('/plan.jpg', 'image/jpeg'),
    'A31': ('/plan.png', 'image/png'),
    'A32': ('/plan.pdf', 'application/pdf'),
}

def serve(route):
    parsed = urlsplit(route.request.url)
    if parsed.path == '/api/units':
        f = parse_qs(parsed.query)['floor_id'][0]
        units = smoke.units_for(f)
        for unit in units:
            url, mime = plans.get(unit['unit_code'], ('', ''))
            unit.update(detail_plan_url=url, detail_plan_mime=mime)
        return route.fulfill(json=units)
    if parsed.path in ('/plan.jpg', '/plan.png', '/replacement.png'):
        return route.fulfill(body=pixel, content_type='image/png')
    return smoke.handle(route)

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv('CHROMIUM'), args=['--no-sandbox'])
    page = browser.new_page()
    page.set_default_timeout(5500)
    page.route('**/*', serve)
    page.goto('https://portal.test/')
    plan = page.locator('.pera-portal-unit-plan')
    image = plan.locator('img')
    link = plan.get_by_role('link', name='Open Full Plan')
    def choose(code):
        page.locator('svg #' + code).dispatch_event('click')
        expect(plan.locator('.pera-portal-unit-plan__context')).to_have_text('Unit ' + code)

    choose('A30')
    expect(image).to_have_attribute('src', 'https://portal.test/plan.jpg')
    expect(link).to_have_attribute('href', 'https://portal.test/plan.jpg')
    choose('A31')
    expect(image).to_have_count(1)
    expect(image).to_have_attribute('src', 'https://portal.test/plan.png')
    choose('A32')
    expect(image).to_have_count(0)
    expect(link).to_have_attribute('href', 'https://portal.test/plan.pdf')
    choose('A33')
    expect(image).to_have_count(0)
    expect(link).to_have_count(0)
    expect(plan).to_contain_text('No plan is currently available for this unit.')

    # The unit endpoint should be read again after a reload (stock replacement).
    plans['A30'] = ('/replacement.png', 'image/png')
    page.goto('https://portal.test/')
    choose('A30')
    expect(image).to_have_attribute('src', 'https://portal.test/replacement.png')
    del plans['A30']
    page.goto('https://portal.test/')
    choose('A30')
    expect(image).to_have_count(0)
    expect(link).to_have_count(0)
    expect(plan).to_contain_text('No plan is currently available for this unit.')
    browser.close()
    print('Selected apartment plan switching, replacement and removal passed.')
