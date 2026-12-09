# Website WhatsApp number

Go to **WP Admin → Settings → Pera Site Settings → Contact settings → WhatsApp number**. Enter the international number using digits only and save. The settings page is `/wp-admin/options-general.php?page=pera-site-settings`.

If full-page HTML is cached, purge it after saving. Both the server-rendered links and `peraFrontendConfig.whatsappNumber` are embedded in that HTML. Purge page caches for all language variants, including any server or CDN cache that serves HTML, unless the cache setup already purges them on this option change.

CRM campaign previews and new captures read the target site's setting when rendered. Existing campaign captures retain their approved HTML and text. To use a new destination for an already captured campaign, review and capture it again through the campaign workflow before sending.

## Audit stored references

From the repository checkout, run WP-CLI against the target WordPress site. Use its `--path` option if the checkout is outside the WordPress root.

```sh
wp --url=https://www.peraproperty.com eval-file tools/audit-whatsapp.php
```

The audit performs read-only queries and returns row locators. It checks posts and pages, navigation items and their `_menu_item_url` metadata, other post and term metadata, options (including widget and theme settings), Pera Multilingual source and translated text, and campaign configuration, drafts and immutable captures where those tables exist. Run it per relevant site in a multisite installation.

Review matches in context. The audit can return ordinary phone references, third-party links, recipient-free share links, revisions and historical captures alongside business WhatsApp links. Direct legacy links rendered on the site can already be normalised by the frontend script. Short links, encoded destinations and content in external systems may need independent review.
