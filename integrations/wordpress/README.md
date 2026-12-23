# TrackFlow for WordPress

A small plugin: it adds the snippet and, with WooCommerce, sends each purchase from the server.

**Install.** Zip the `trackflow` folder (`cd integrations/wordpress && zip -r trackflow.zip trackflow`), upload it under *Plugins → Add New → Upload*, and activate it. Then open *Settings → TrackFlow* and enter the TrackFlow address, the website's public ID and, for purchases, its secret key. Remove any snippet you added by hand. Choose *Check the connection*.

**Secret key.** Safer in `wp-config.php` than in the database: `define('TRACKFLOW_SECRET_KEY', '…');`

**Purchases**
- Sent once per order, when it becomes *Processing* or *Completed*. The WooCommerce order ID is the `event_id`. If you also send Purchase from the browser, use the same ID.
- Sent in the background by WooCommerce's own scheduler. If TrackFlow cannot be reached it is tried 5 more times over about 14 hours; after that see *WooCommerce → Status → Logs*, source `trackflow`.
- Includes the buyer's contact details, IP address and ad click IDs, and the visitor's consent choice. Product IDs are sent, product names are not. If the visitor declined marketing, nothing is sent.
- Orders from before the plugin was active, and orders created in the admin area, are not sent. Refunds are not sent.

**Hospitals and clinics.** Turn on *Healthcare privacy mode* for the website in TrackFlow. It drops contact details on arrival whatever the plugin sends. Turn off *Send purchases from this server* if orders reveal treatment.

WordPress 6.4+, PHP 8.1+, WooCommerce 8.2+ (optional).
