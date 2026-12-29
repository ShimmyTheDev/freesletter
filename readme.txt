=== Freesletter ===
Contributors: shimmythedev
Tags: newsletter, email marketing, woocommerce, subscribers, coupons
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: {{version}}
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free newsletter with double opt-in, campaigns, WooCommerce coupons and reports, sent from your own site. No paid version.

== Description ==

Freesletter sends newsletters from your own site and keeps your subscribers in your own database. Everything is free.

* **Signup:** a form as block, shortcode or widget, and checkboxes at WooCommerce checkout and registration
* **Consent:** confirmation by email, a record of who agreed to what and when, one-click unsubscribe, a preferences page
* **Coupons:** a personal WooCommerce coupon for everyone who confirms
* **Campaigns:** templates for news, posts, products and coupons, or your own HTML, with scheduling, preview and test emails
* **Audiences:** by list, signup date, clicks, products bought, or time since the last order
* **Sending:** in the background, within the hourly limit you set, with an automatic pause when the mail server has a problem
* **Reports:** opens, clicks, unsubscribes, list growth, coupon use and revenue

It works without WooCommerce. English and Polish are included.

The code and the issue tracker are on [GitHub](https://github.com/ShimmyTheDev/freesletter).

= Privacy =

The plugin does not contact any outside service. Subscribers, consent records, opens and clicks are stored in your own database. Tracking of opens and clicks can be switched off. The WordPress tools for exporting and erasing personal data are supported.

== Installation ==

1. Install and activate the plugin.
2. Open Freesletter > Settings, set the sender and your postal address, and send a test email.
3. Add the "Newsletter signup" block to a page, or use the shortcode `[freesletter]`.

== Frequently Asked Questions ==

= How is the email sent? =

Through your own site, the same way as other WordPress email. If you use an SMTP plugin or a mail service, Freesletter uses it automatically.

= Why does sending pause for a while? =

You set a limit of emails per hour, 200 at first. When it is reached, sending waits and then continues by itself. Ask your host for their limit before you raise it.

= Why do emails land in the spam folder? =

Send from an address at your own domain, and ask your host to set up SPF, DKIM and DMARC.

= Does it handle bounces? =

A website cannot see bounced email. You can mark addresses as bounced yourself.

= Does it support multisite networks? =

Not yet.

== Screenshots ==

1. Overview: subscriber numbers, list growth and the latest campaigns
2. Campaigns with status, sent emails, opens and clicks
3. Subscribers with status, lists, source and signup date
4. CSV import that asks about consent, and CSV export
5. Settings for the signup coupon

== Changelog ==

{{changelog}}
