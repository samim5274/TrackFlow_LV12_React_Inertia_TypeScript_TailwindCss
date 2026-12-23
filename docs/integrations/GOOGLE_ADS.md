# Google Ads

TrackFlow uses the **Data Manager API**. Google requires it for new integrations since 15 June 2026; the older Google Ads API upload is refused. No developer token is needed.

1. **Google Cloud:** create a project, enable the *Data Manager API*, configure the OAuth consent screen and **publish it** (tokens of an app in testing expire after 7 days). Create an OAuth client.
2. **Refresh token:** authorise that client for `https://www.googleapis.com/auth/datamanager` as a user with access to the Ads account, with offline access. Google's OAuth Playground can do this with "Use your own OAuth credentials"; add its redirect address to the client first.
3. **Google Ads:** create a conversion action of type **Website (Import from clicks)**. Its ID is the `ctId` number in the address bar. Accept the customer data terms if you send emails or phone numbers.
4. **TrackFlow → Integrations:** client ID, client secret, refresh token, customer ID (and the manager account's ID as login customer ID, if access is through one).
5. **Pixels & credentials:** add the conversion action ID.
6. **Event mapping:** choose which event counts, such as Purchase, and select the conversion action. Nothing is sent without this, because each action stands for one goal.

**Needs** a `gclid`, `gbraid` or `wbraid`, or an email or phone number. The SDK collects click IDs. `order_id`, or else the event ID, becomes the transaction ID.

**Results come later.** Google accepts a request first and processes it afterwards. The delivery shows `confirmation: pending` until `trackflow:confirm` gets the result; a rejection then moves it to Failed events.

**Test mode** sets `validateOnly`: Google checks the event without recording it.

Reference: https://developers.google.com/data-manager/api
