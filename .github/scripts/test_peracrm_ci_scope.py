import unittest

from peracrm_ci_scope import CRM, FIXTURES, select_profiles


class ScopeTests(unittest.TestCase):
    def test_routine_client_ui_and_search(self):
        for path in (
            "assets/frontend/crm.css",
            "assets/frontend/crm.js",
            "inc/views/pages/crm-client.php",
            "inc/frontend-data/crm-data.php",
            "inc/services/header_search_service.php",
            "inc/client-panels.php",
            "inc/appointments-schema.php",
        ):
            with self.subTest(path=path):
                self.assertEqual(select_profiles([CRM + path]), (False, True))

    def test_campaign_and_shared_infrastructure(self):
        for path in (
            "inc/campaigns/queue.php",
            "inc/views/pages/crm-subscribers.php",
            "inc/views/partials/client-mailing-panel.php",
            "inc/schema.php",
            "inc/rest.php",
            "inc/services/client_scope_service.php",
            "inc/repositories/party.php",
            "inc/new-unknown-runtime.php",
            "vendor-ses/package.py",
        ):
            with self.subTest(path=path):
                self.assertEqual(select_profiles([CRM + path]), (True, False))
        self.assertEqual(select_profiles(["wp-content/plugins/pera-multilingual/plugin.php"]), (True, False))

    def test_tests_and_docs(self):
        self.assertEqual(select_profiles([CRM + "tests/header-search-authorization-behavior-test.php"]), (False, False))
        self.assertEqual(select_profiles([CRM + "docs/user-guide.md"]), (False, False))
        self.assertEqual(select_profiles([FIXTURES + "client-panels-browser.cjs"]), (False, True))
        self.assertEqual(select_profiles([FIXTURES + "worker.php"]), (True, False))

    def test_matrix_includes_focused_coverage(self):
        self.assertEqual(select_profiles([CRM + "inc/campaigns/queue.php", CRM + "assets/frontend/crm.css"]), (True, False))
        self.assertEqual(select_profiles([FIXTURES + "run-inside.sh"]), (True, True))
        self.assertEqual(select_profiles([".github/workflows/peracrm-campaign-foundations.yml"]), (True, True))

    def test_campaign_code_in_shared_frontend_assets(self):
        self.assertEqual(select_profiles([CRM + "assets/frontend/crm.js"], "+ function renderCampaignQueue() {}"), (True, False))
        self.assertEqual(select_profiles([CRM + "assets/frontend/crm.css"], "+ .crm-client-sticky-name { max-width: 100%; }"), (False, True))

    def test_theme_fallback(self):
        self.assertEqual(select_profiles(["wp-content/themes/hello-elementor-child/inc/crm-data.php"]), (False, True))


if __name__ == "__main__":
    unittest.main()
