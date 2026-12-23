# Connect a website

1. Add the website and open its **Install** tab.
2. Paste the snippet inside `<head>` on every page:

```html
<script src="https://track.example.com/tracker.js" data-site-id="PUBLIC_ID" async></script>
```

3. Open the website. The first PageView appears under **Event logs** within seconds.

Page views are automatic, including route changes in single-page apps. Forms, clicks and product views are off until you enable them on the **Tracking** tab.

**WordPress and WooCommerce:** use the [plugin](../integrations/wordpress/README.md). It also sends purchases from the server.

**Shopify, Tag Manager and others:** add the snippet through the theme header, a header-scripts plugin, or a custom HTML tag that fires on all pages.

**Other domains.** Browser events are accepted only from listed domains. `www` and the bare domain count as one; add others, such as a checkout domain, on the **Domains** tab. Verifying ownership is optional unless "Accept verified domains only" is on.

**Content Security Policy.** Allow the TrackFlow host in `script-src` and `connect-src`.

**Purchases.** Send them from your server as well, with the same `event_id`, so a blocked script or a closed tab does not lose the sale. See [API](API_DOCUMENTATION.md).

**An existing Meta Pixel** keeps working. To let Meta deduplicate, enable "Also fire the Meta Pixel on the page" and remove your own `fbq('track', …)` calls, or pass the same event ID yourself.
