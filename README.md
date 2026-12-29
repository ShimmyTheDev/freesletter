# Freesletter

A free WordPress and WooCommerce newsletter plugin. It sends from your own site, keeps your subscribers in your own database, and has no paid version.

## What it does

- **Signup:** a form as block, shortcode or widget, and checkboxes at WooCommerce checkout and registration
- **Consent:** confirmation by email, a record of who agreed to what and when, one-click unsubscribe, a preferences page
- **Coupons:** a personal WooCommerce coupon for everyone who confirms
- **Campaigns:** templates for news, posts, products and coupons, or your own HTML; scheduling, preview and test emails
- **Audiences:** by list, signup date, clicks, products bought, or time since the last order
- **Sending:** in the background, within the hourly limit you set, with an automatic pause when the mail server has a problem
- **Reports:** opens, clicks, unsubscribes, list growth, coupon use and revenue

It works without WooCommerce; the shop features appear when WooCommerce is active. English and Polish are included.

## Screenshots

![Overview: subscriber numbers, list growth and the latest campaigns](docs/screenshots/overview.png)

<details>
<summary>More: campaigns, subscribers, import and export, settings</summary>

**Campaigns**
![Campaigns with status, sent emails, opens and clicks](docs/screenshots/campaigns.png)

**Subscribers**
![Subscribers with status, lists, source and signup date](docs/screenshots/subscribers.png)

**Import and export**
![CSV import that asks about consent, and CSV export](docs/screenshots/import_export.png)

**Settings**
![Settings for the signup coupon](docs/screenshots/settings.png)

</details>

## Install

1. Download `freesletter.zip` from the [latest release](https://github.com/ShimmyTheDev/freesletter/releases/latest).
2. In WordPress, go to **Plugins > Add New > Upload Plugin**, choose the file and activate it.
3. Open **Freesletter > Settings**: set the sender and your postal address, and send a test email.
4. Add the "Newsletter signup" block to a page, or use `[freesletter]`.

Updates appear on the normal Plugins screen. Needs WordPress 6.5 and PHP 8.1 or newer. Multisite networks are not supported yet.

## Good to know

- **Email limits:** many hosts limit email per hour. Ask yours, and set "Emails per hour" below that number.
- **Spam folder:** use a sender address at your own domain, with SPF, DKIM and DMARC set up. For larger lists, connect a mail service with an SMTP plugin; Freesletter uses it automatically.
- **Bounces:** a website cannot see bounced email. Mark those addresses as "Bounced" yourself.
- **Opens are approximate:** Apple Mail loads images for everyone, and other apps block them.
- **Outside contact:** the plugin asks GitHub for new versions and sends no data about your site or your subscribers.

## Help

[Ask a question](https://github.com/ShimmyTheDev/freesletter/discussions) · [Report a bug](https://github.com/ShimmyTheDev/freesletter/issues/new/choose) · [Contribute](CONTRIBUTING.md) · [Report a security problem](SECURITY.md)

License: [GPL-2.0-or-later](LICENSE)
