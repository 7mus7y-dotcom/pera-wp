"""Conservative path-based selection for the disposable PeraCRM CI profiles.

Fast regressions always run in the workflow. Unknown runtime code triggers the
full matrix; known CRM interface changes run the focused browser profile. A
change to the runner itself exercises both profiles.
"""
from __future__ import annotations

import argparse
import sys
from pathlib import Path, PurePosixPath

CRM = "wp-content/plugins/peracrm/"
FIXTURES = CRM + "tests/integration/campaigns/"
ROUTING_FILES = {
    ".github/workflows/peracrm-campaign-foundations.yml",
    ".github/scripts/peracrm_ci_scope.py",
    ".github/scripts/test_peracrm_ci_scope.py",
    FIXTURES + "run.sh",
    FIXTURES + "run-inside.sh",
    FIXTURES + "compose.yaml",
    FIXTURES + "fixture-guard.php",
}
CAMPAIGN_MARKERS = (
    "campaign", "subscriber", "mailing", "sns-", "ses-", "withdrawal",
    "recipient-preferences", "delivery-review", "suppression", "dispatch-rate",
)
FOCUSED_FILES = {
    "inc/client-panels.php",
    "inc/health.php",
    "inc/services/header_search_service.php",
    "inc/services/appointment_service.php",
    "inc/services/property_instruction_service.php",
    "inc/repositories/notes.php",
    "inc/repositories/reminders.php",
    "inc/repositories/activity.php",
    "inc/repositories/client_property.php",
}
FOCUSED_PREFIXES = (
    "inc/frontend-data/", "inc/views/", "assets/", "inc/appointments",
    "inc/property-instructions",
)


def select_profiles(paths: list[str], shared_diff: str = '') -> tuple[bool, bool]:
    """Return (full matrix, focused CRM profile).

    If the full matrix covers an ordinary focused change, do not run the same
    browser fixtures twice. Runner changes deliberately validate both modes.
    """
    full = focused = runner = False
    for path in paths:
        if path in ROUTING_FILES:
            full = focused = runner = True
            continue
        if path.startswith("wp-content/plugins/pera-multilingual/"):
            full = True
            continue
        if path.startswith("wp-content/themes/hello-elementor-child/inc/crm"):
            if path.endswith((".php", ".css", ".js")):
                focused = True
            continue
        if not path.startswith(CRM):
            continue
        rel = path[len(CRM):]
        name = PurePosixPath(rel).name
        if rel.startswith("docs/") or name.lower().endswith(".md"):
            continue
        if path.startswith(FIXTURES):
            fixture = path[len(FIXTURES):]
            if fixture.startswith(("client-panels", "appointments", "property-instructions", "crm-browser")):
                focused = True
            else:
                full = True
            continue
        # Test-only changes to the inexpensive standalone suite need no browser
        # environment; its complete regression pass is always run.
        if rel.startswith("tests/"):
            continue
        if rel.startswith(("inc/campaigns/", "vendor-ses/")) or any(marker in name for marker in CAMPAIGN_MARKERS):
            full = True
        elif rel in FOCUSED_FILES or rel.startswith(FOCUSED_PREFIXES):
            focused = True
        else:
            # New/unknown production paths, schema, auth, shared repositories,
            # module bootstrap and REST/CLI changes retain the full matrix.
            full = True
    # Shared frontend assets also contain campaign-specific UI code. A patch
    # touching those sections is not treated as an ordinary CRM-only change.
    if any(marker in shared_diff.lower() for marker in ("campaign", "subscriber", "mailing", "withdrawal", "recipient-preferences", "suppression", "delivery-review")):
        full = True
    return full, focused and (not full or runner)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--shared-diff", type=Path)
    args = parser.parse_args()
    shared_diff = args.shared_diff.read_text(encoding="utf-8", errors="replace") if args.shared_diff else ""
    paths = [p.decode("utf-8", errors="surrogateescape") for p in sys.stdin.buffer.read().split(b"\0") if p]
    if not paths:
        # A missing/empty change set must not accidentally skip integration.
        full, focused = True, False
    else:
        full, focused = select_profiles(paths, shared_diff)
    print(f"full={str(full).lower()}")
    print(f"focused={str(focused).lower()}")
