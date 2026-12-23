# Snapchat Conversions API v3

1. **Ads Manager → Business Details → Conversions API Tokens → Generate token** (organisation admin).
2. TrackFlow: **Integrations → Add integration → Snapchat**.
3. **Add pixel**: the Snap Pixel ID from Events Manager.
4. **Test connection** uses Snapchat's validate endpoint, which records nothing.

**Sent:** `POST /v3/{pixel}/events`, times in milliseconds, hashed identifiers. The SDK adds the click ID.

**Names:** Snapchat has a fixed list. PageView → PAGE_VIEW, AddToCart → ADD_CART, InitiateCheckout → START_CHECKOUT, AddPaymentInfo → ADD_BILLING, Lead and CompleteRegistration → SIGN_UP. Anything else, including Contact, needs a mapping, for example to `CUSTOM_EVENT_1`.

**Needs** an email, a phone number, or IP and user agent. Purchases need value and currency.

Snapchat does not document its error format; TrackFlow treats any answer other than `VALID` as a failure and stores it for you to read.

Reference: https://developers.snap.com/api/marketing-api/Conversions-API
