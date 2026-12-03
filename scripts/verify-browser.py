"""Authenticated browser smoke and visual evidence for the local sandbox."""
import json
import os
from pathlib import Path
from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "evidence"
OUT.mkdir(exist_ok=True)
BASE = "http://127.0.0.1:8000"


def main():
    results = []
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        for width, height, name in [(1440, 1000, "desktop"), (390, 844, "mobile")]:
            context = browser.new_context(viewport={"width": width, "height": height})
            page = context.new_page()
            errors = []
            page.on("pageerror", lambda exc: errors.append(str(exc)))
            page.on("console", lambda message: errors.append(message.text) if message.type == "error" else None)
            response = page.goto(BASE)
            assert response.status == 200
            assert "no-store" in response.headers.get("cache-control", "")
            assert response.headers.get("x-frame-options") == "DENY"
            assert page.get_by_role("heading", name="Operations access").is_visible()
            assert not page.get_by_text("ORDER-", exact=False).count()
            page.get_by_label("Sandbox access token").fill(os.environ["PAYMENTHUB_API_TOKEN"])
            page.get_by_role("button", name="Open workspace").click()
            page.get_by_role("heading", name="Operations overview").wait_for()
            assert page.get_by_role("heading", name="Recent payments").is_visible()
            assert page.get_by_text("demo-snapshot-001").is_visible()
            assert page.locator("tbody tr").count() == 16
            successful = page.locator("tbody .state.succeeded").count()
            assert 0 < successful < 16
            page.locator("#status-filter").select_option("succeeded")
            expect(page.locator("tbody tr")).to_have_count(successful)
            expect(page.locator("tbody .state.succeeded")).to_have_count(successful)
            page.locator("#status-filter").select_option("")
            expect(page.locator("tbody tr")).to_have_count(16)
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            assert page.locator(".table-wrap").evaluate("(node) => node.scrollWidth <= node.clientWidth"), "Payment table clips columns"
            assert not errors, errors
            page.screenshot(path=str(OUT / f"dashboard-{name}.png"), full_page=True)
            page.get_by_role("button", name="Sign out").click()
            page.get_by_role("heading", name="Operations access").wait_for()
            assert not page.get_by_text("ORDER-", exact=False).count()
            results.append({"viewport": name, "width": width, "height": height,
                            "authenticated_rows": 16, "no_horizontal_overflow": True,
                            "logout_verified": True, "reactive_filter_verified": True,
                            "successful_rows": successful, "page_errors": errors})
            context.close()
        browser.close()
    (OUT / "browser.json").write_text(json.dumps(results, indent=2) + "\n")
    print(json.dumps(results, indent=2))


if __name__ == "__main__":
    main()
