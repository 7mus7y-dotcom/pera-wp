# Property API verification

Use an isolated disposable WordPress database and files with no active plugins, site host example.test, pretty permalink support, InnoDB, 64-bit PHP CLI with mysqli, GD, mbstring, exif, fileinfo, ctype and iconv. Provide a private staging directory per the plugin instructions. These tests write fixtures, replace the integration settings and create a published test record. Never point them at a shared installation. Destroy the entire disposable environment afterwards.

From the repository root run the following with WP_FIXTURE pointing at the disposable directory containing wp-load.php. Use a Python 3.12 virtual environment.

```sh
python -m pip install requests Pillow openapi-spec-validator
python tools/property-api/build_spec.py
git diff --exit-code -- wp-content/plugins/pera-property-api/openapi.json
openapi-spec-validator wp-content/plugins/pera-property-api/openapi.json
find wp-content/plugins/pera-property-api tests/property-api -name '*.php' -exec php -l {} \;
export PPA_DISPOSABLE=yes
export PPA_TEST_TOKEN="$(openssl rand -hex 32)"
php tests/property-api/integration.php
php -S 127.0.0.1:19019 tests/property-api/router.php &
server=$!
trap 'kill "$server"' EXIT
sleep 1
python -B tests/property-api/multipart.py
```

The WordPress test uses real REST dispatch, MySQL, posts, terms, the repository V2 indexer and a minimal fixture for the external CPT and ACF storage. The HTTP test uses native files, thumbnail generation and injected post corruption. Python is only used for contract generation and the HTTP test. Pera Connect runs Laravel MCP separately. In sibling checkouts, run its tests/cross.sh after stopping the fixture server to exercise Identity-issued tokens and Connect against this WordPress installation.

Before production, repeat on staging with actual ACF Pro and site plugins. Verify live field names, choices, repeater keys and taxonomy parents. Exercise valid and invalid TLS, revoked credentials, quotas, malformed input, uploads, name confidentiality, stale edits, approval, cancellation and recovery. Check WP-Cron, caches, CDN originals and derivatives, proxy header redaction and host timeouts. Check desktop and mobile templates, image order, SEO, derived prices, translation queue and floor-plan clicks. Complete a private ChatGPT OAuth sign-in and import from an approved Drive folder. Confirm there is no path to publishing through the connector.
