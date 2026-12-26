=== Nordic Parcel Tracking for WooCommerce ===
Contributors: ashutoshay
Tags: order tracking, shipment tracking, postnord, woocommerce, sweden
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Carrier-aware parcel tracking for Nordic WooCommerce shops. Add a tracking number, and customers get the right tracking link.

== Description ==

Nordic Parcel Tracking gives small Nordic web shops parcel tracking with almost no setup.

* **Add tracking numbers on the order screen.** One or more per order. The carrier is detected automatically where the number format is unambiguous (international UPU S10 numbers from PostNord Sweden/Denmark and Posten Norge/Bring). For everything else, pick the carrier from a list.
* **Supported carriers:** PostNord, Bring, DHL Express, DHL Freight, DB Schenker (DSV), Budbee, Instabox, Airmee, Early Bird.
* **Tracking links** to the carrier's own website for every supported carrier except Airmee and Early Bird, which have no public tracking page. For those two, customers see the carrier name and tracking number without a link.
* **Customer emails.** A "Track your parcel" block is added to the Completed order email (HTML and plain text). Choose more emails in the settings.
* **My Account.** Customers see the same tracking block on My Account > View order.
* **Public tracking page.** Put the `[nordicpt_track]` shortcode on a page. Customers enter their order number and billing email to see tracking.
* **Optional live status from PostNord.** Shows a short status such as "Ready for pickup at ICA Nära, collect by 24 December". This is off by default and needs your own PostNord API key.
* Compatible with WooCommerce High-Performance Order Storage (HPOS) and legacy order storage.
* Reads (never changes) tracking saved by the Advanced Shipment Tracking plugin.

= Privacy and security =

* The `[nordicpt_track]` form shows tracking only when **both** the order number and the billing email match. It shows the same message whether the order does not exist or the email is wrong, so it never reveals whether an order exists.
* The form allows at most 5 attempts per IP address per 10 minutes. IP addresses are stored only as salted hashes in short-lived transients.
* No data leaves your site unless you enable live status (see "External services").
* The plugin shows no remote content, ads or notices in wp-admin.

== Installation ==

1. Install and activate WooCommerce.
2. Install this plugin from Plugins > Add New, or upload the zip, then activate it.
3. Open an order in WooCommerce > Orders, find the **Parcel tracking** box, add the tracking number and update the order.
4. Optional: create a page containing the shortcode `[nordicpt_track]` so customers can look up their parcel.
5. Optional: go to WooCommerce > Settings > Nordic Parcel Tracking to choose which emails show tracking, or to enable PostNord live status.

== Frequently Asked Questions ==

= Which carriers are supported? =

PostNord, Bring, DHL Express, DHL Freight, DB Schenker (DSV), Budbee, Instabox, Airmee and Early Bird. You can pick any of them for a tracking number. Customers get a link to the carrier's own tracking website for all of them except Airmee and Early Bird, which have no public tracking page. Live status is available for PostNord only. Only some numbers are recognised automatically (see below); for the rest you pick the carrier once.

= What does "unknown carrier" mean? =

It means the plugin could not tell from the number alone which carrier it belongs to. The tracking number is still shown to your customer, but without a carrier name or link. Choose the carrier in the Parcel tracking box on the order and update the order. The carrier name then appears, with a tracking link for every carrier except Airmee and Early Bird.

= Why is the carrier "unknown" for my tracking number? =

Many carriers use number formats that overlap. For example, DHL Express waybills and DSV/Schenker shipment IDs are both 10 digits. Instead of guessing and sending customers to the wrong tracking page, the plugin asks you to choose the carrier. It remembers your choice for that tracking number.

= What does "Suggested: DHL Express – please confirm" mean? =

For a 10-digit number whose last digit matches the check digit commonly used by DHL Express (the first nine digits divided by 7, remainder = last digit), the carrier box on the order screen pre-selects this suggestion. It is only a suggestion: DSV/Schenker shipment IDs are also 10 digits and roughly one in ten of them passes the same check by chance. DHL does not publish this check digit, so the plugin cannot be sure.

Until you choose "DHL Express" (or another carrier) yourself, the carrier stays unknown. Customers see the tracking number without a carrier name or link, never the suggestion. Saving the order without changing the box does not confirm it.

= Which numbers are detected automatically? =

International UPU S10 numbers (two letters, nine digits, two-letter country code, for example RR123456785SE) with a valid check digit: SE and DK are detected as PostNord, and NO as Bring.

= Is the public tracking page private? =

Yes. The `[nordicpt_track]` page shows tracking only when the order number AND the billing email of that order both match (the email is not case-sensitive). If either is wrong, it shows the same general message, so nobody can find out whether an order exists. Each IP address gets at most 5 attempts per 10 minutes. The page never shows names, addresses or order contents, only the tracking information.

= Does live status work for all carriers? =

No, only for PostNord. Live status (for example "Ready for pickup") uses the PostNord API, is off by default and needs your own PostNord API key. For Bring, DHL Express, DHL Freight, DB Schenker (DSV), Budbee and Instabox, customers see the tracking number and a link to the carrier's tracking page, without live status. For Airmee and Early Bird, they see the carrier name and tracking number, with no link and no live status.

= Can I change the tracking link for a carrier? =

Yes. Use the `nordicpt_tracking_url` filter. Only https:// links are accepted.

= Do Airmee and Early Bird get a link? =

No. They have no public tracking page and notify the recipient by SMS themselves, so the tracking number is shown without a link. Live status is not available for them either. All other supported carriers get a link.

= I use a sequential order number plugin. =

Use the `nordicpt_lookup_order` filter to map the customer-facing order number to an order. The billing email is still required to match.

= My site is behind a proxy or CDN. =

The rate limiter uses `REMOTE_ADDR`. If your proxy replaces it, supply the real client IP with the `nordicpt_client_ip` filter. Only do this if you trust the proxy's header.

= Is order data deleted when I uninstall? =

No. Uninstalling removes the plugin's settings and caches. The tracking numbers stay on your orders as part of your order history.

== External services ==

This plugin can connect to the **PostNord Track & Trace API** (operated by PostNord AB, Sweden) to show the live status of PostNord parcels.

* **When:** Only if a shop manager enables "Enable live status" under WooCommerce > Settings > Nordic Parcel Tracking (off by default) and enters a PostNord API key. A request is then made when tracking for a PostNord parcel is shown in a customer email, on My Account, or through the `[nordicpt_track]` form. Results are cached for 30 minutes (errors for 5 minutes), and a page makes at most 5 requests.
* **What is sent:** The tracking number, your PostNord API key and the language (sv or en), sent over HTTPS to `https://api2.postnord.com/rest/shipment/v5/trackandtrace/findByIdentifier.json`. No customer names, addresses or email addresses are sent.
* **PostNord API terms:** https://developer.postnord.com/pdf/Customer_Terms_and_Conditions_for_API_and_Widgets_from20220426.pdf
* **PostNord privacy policy:** https://www.postnord.se/en/privacy-policy/

The tracking links shown to customers point to the carriers' own public tracking websites (tracking.postnord.com, tracking.bring.com, www.dhl.com, www.dsv.com, tracking.budbee.com, track.instabox.com). The plugin does not contact these sites. The customer's browser opens them when the customer clicks a link.

== Screenshots ==

1. The Parcel tracking box on the order edit screen, with automatic carrier detection.
2. The tracking block in the Completed order email.
3. Tracking on My Account > View order.
4. The [nordicpt_track] lookup form.

== Changelog ==

= 1.0.0 =
* First release: tracking numbers on orders (HPOS and legacy), automatic carrier detection, customer emails, My Account, the [nordicpt_track] lookup form with rate limiting, and optional PostNord live status.
* 10-digit numbers with a valid DHL Express check digit get a "Suggested: DHL Express – please confirm" choice on the order screen. The carrier stays unknown, and customers see nothing of the suggestion, until the shop owner confirms.

== Upgrade Notice ==

= 1.0.0 =
First release.
