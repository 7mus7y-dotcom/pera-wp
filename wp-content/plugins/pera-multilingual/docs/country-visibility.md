# Country visibility for posts, properties and pages

The Pera Multilingual plugin owns the rules and the child theme checks direct card lookups. Deploy both together. Deactivating the plugin removes enforcement. No existing article, listing or page receives a restriction automatically.

## Publishing

1. In the post, property or page editor, open **Geographical visibility**. Check the detected country with a known IP. The setting applies to the source ID in every language. Set child pages individually. Restricting the static homepage or the assigned blog index blocks that URL for the selected audience, including paginated index views. It does not restrict individual articles.
2. Leave **Worldwide** for unrestricted items. Choose **Exclude selected countries** and tick **Türkiye (TR)** to restrict Turkish IPs. Use **Selected countries only** for an allowlist. Check the selected codes below the search results.
3. For sensitive items, save as draft first, reload to verify the selection, then publish. An empty restricted list or missing country signal blocks ordinary visitors worldwide. Switch to Worldwide to remove the restriction.
4. **Suppress search snippets worldwide** is optional and separate. It emits an X-Robots-Tag nosnippet directive on accessible singular pages. It does not hide the URL or title from Google.

Signed-in administrator and employee roles bypass the geographical rule only. Existing draft, private post and editing permissions still apply. Managers and customers follow the same country rules as guests. WordPress REST clients must authenticate normally. A browser session alone may be treated as anonymous by REST without a valid nonce.

## Deployment checks

- Confirm the trusted country source described in country-language-redirection.md. This feature calls the same country resolver even when automatic language redirects are off. No browser language, cookie, request parameter or crawler exception grants access.
- Purge any existing shared HTML, API, XML and CDN caches before relying on restrictions and after changing them. A cache hit before PHP runs cannot be checked by WordPress. While rules exist, dynamic WordPress responses request private, no-store caching site-wide because related cards and navigation can occur anywhere. Static assets are unaffected. Confirm the CDN and hosting layer respect the headers or bypass their page cache.
- Test a post, a property and a page from Türkiye and a permitted IP, alternating allowed and blocked requests to the same URL. For a blocked browser visit expect the site’s 404 page at the original URL, HTTP status 404, no redirect and no restricted title or content in the HTML or metadata. An allowed guest should see the normal page. Restricted feeds, embeds, trackbacks and direct JSON requests remain empty 404s. REST endpoints keep their own error responses. Test an authenticated employee and administrator from Türkiye, then repeat after logout.
- Check that restricted posts and properties disappear from archive cards, featured guides, search, AJAX results, facet counts and pagination for blocked guests only. Repeat from an allowed country after the blocked request.
- Check a nested page, the static homepage, the assigned posts page, translated URLs, blog search, property filters and map popups, favourites, related links, feeds, REST collections and items, and the active XML sitemap. Verify the live sitemap provider uses the WordPress query filters if another plugin serves it. Recheck direct links after reverting the setting to Worldwide.
- Public direct upload URLs, pasted text, manually written links, external search results, email, third-party caches and VPN users are outside the post-level control. Use private storage for confidential material.
- Run `php tests/country-visibility-test.php` in the plugin directory for the standalone regression checks.
