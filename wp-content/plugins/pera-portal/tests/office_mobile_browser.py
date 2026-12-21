"""Run with Playwright Chromium against the shipped office assets and mock REST data."""
import os
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

DIST = Path(__file__).resolve().parents[1] / "assets/dist"


def fixture(route):
    if route.request.resource_type == "document":
        route.fulfill(content_type="text/html", body="""
          <meta name="viewport" content="width=device-width,initial-scale=1">
          <style>#content p {color:#eee}</style>
          <body class="po-workspace" data-pera-ui>
          <div class="po-frame"><div class="po-body"><main id="content">
          <div id="po-message"></div><div id="po-panel"></div>
          </main></div></div>
          <script>
          window.PeraOffice = {page:'home',home:location.href,rest:'/api/',labels:{},
            developments:[{id:1,title:'Test'}],
            buildings:[{id:2,development_id:1,title:'A block',url:'/view'}]};
          window.PeraDeskConfig = {url:'/api/clients',user:7,advisors:[],stages:['New lead']};
          </script>""")
    elif "/api/" in route.request.url:
        route.fulfill(json=dict(rows=[], reports=[], agenda=[], active=[], owners={}))
    else:
        route.abort()


def check(browser, mode):
    page = browser.new_page(viewport={"width": 360, "height": 640},
                            is_mobile=True, has_touch=True, color_scheme=mode)
    page.route("**/*", fixture)
    page.goto("https://portal.test/")
    page.evaluate("""mode => {
        document.documentElement.dataset.peraResolved = mode;
        document.body.dataset.appearance = mode;
    }""", mode)
    for asset in ("identity", "office", "desk"):
        page.add_style_tag(path=DIST / (asset + ".css"))
    page.add_script_tag(path=DIST / "office.js")
    viewer = page.get_by_role("link", name="Open viewer →")
    expect(viewer).to_be_visible()
    expect(viewer).to_have_css("color", "rgb(255, 255, 255)" if mode == "light" else "rgb(6, 21, 43)")
    expect(page.get_by_text("No follow-ups scheduled.")).to_have_css(
        "color", "rgb(25, 40, 62)" if mode == "light" else "rgb(241, 245, 251)")

    page.locator("main").evaluate("""main => {
        main.innerHTML = '<div data-sales-desk data-inline="Clients"></div>';
    }""")
    page.add_script_tag(path=DIST / "desk.js")
    page.get_by_role("button", name="New lead").tap()
    submit = page.get_by_role("button", name="Create lead")
    expect(submit).not_to_be_in_viewport()
    expect(page.locator(".pd-dialog")).to_have_css("overflow-y", "visible")
    session = page.context.new_cdp_session(page)
    for _ in range(12):
        for event, y in [("Start", 510), ("Move", 380), ("Move", 150), ("End", 0)]:
            session.send("Input.dispatchTouchEvent", {
                "type": "touch" + event, "touchPoints": [{"x": 170, "y": y}] if y else []})
        if submit.bounding_box()["y"] < 590:
            break
    expect(submit).to_be_in_viewport()
    page.close()


if __name__ == "__main__":
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=os.getenv("CHROMIUM"), args=["--no-sandbox"])
        for theme in ("light", "dark"):
            check(browser, theme)
        browser.close()
