# JavaScript SDK

Loaded from `/tracker.js` (about 5 KB compressed). It contains no credentials and never blocks or breaks the page.

```js
TrackFlow.track('Purchase', { value: 1499, currency: 'BDT', order_id: 'A-1' }, { event_id: 'A-1' });
TrackFlow.pageView();
TrackFlow.identify({ email: 'buyer@example.com', phone: '+8801712345678', external_id: 'customer-42' });
TrackFlow.identify(null);          // forget on logout
TrackFlow.consent('granted');      // 'denied', or { marketing: true, analytics: true }
TrackFlow.setConfig({ currency: 'USD', page_view: false, debug: true });
```

`track` returns the event ID; reuse it for the server copy. Before the script loads, queue calls:

```js
window.TrackFlow = window.TrackFlow || [];
TrackFlow.push(['track', 'Lead', { value: 25, currency: 'USD' }]);
```

**Without code**

```html
<button data-tf-event="AddToCart" data-tf-value="20" data-tf-currency="USD">Add</button>
<form data-tf-ignore>…</form>
```

**Behaviour**

- UTM values and click IDs (`fbclid`, `gclid`, `gbraid`, `wbraid`, `ttclid`, `ScCid`) are remembered in first-party cookies for the attribution window.
- In opt-in mode nothing is sent and no cookie is written before consent. Events are held in memory and sent if the visitor agrees.
- Failed requests are retried while the page is open; unsent events are handed to the browser when it closes. Events are not kept after the page closes without a connection.
- Form values are never read.
