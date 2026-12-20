#!/usr/bin/env bash
set -euo pipefail
cd wp-content/plugins
(cd pera-ui && python tests/gallery.py && python tests/plugin-surfaces.py)
(cd pera-manage && python tests/dashboard.py)
(cd peracrm && python tests/ui-browser.py)
cd pera-portal
for mode in standalone shared; do
  export PERA_UI_TEST="$mode"
  python tests/office_browser.py
  python tests/appearance_browser.py
done
