=== TillSignal Scout for WooCommerce ===
Contributors: gopalbogati
Tags: woocommerce, checkout, alerts, monitoring
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Monitor failed orders, sales inactivity and guest checkout with optional hourly checks and email alerts.

== Description ==

Check WooCommerce page assignments, detect failed orders and optionally test a guest cart. Review the last 60 scans in WooCommerce > TillSignal Scout.

== Installation ==

Start on a staging site. Upload this ZIP through Plugins > Add New Plugin > Upload Plugin, activate, then open WooCommerce > TillSignal Scout as an administrator. No monitoring runs until you request a scan or enable the schedule.

1. Save a controlled test mailbox and send a test. Check the inbox. Mailer acceptance does not prove delivery. Staging systems may intercept email.
2. Run checks with product 0. The monitor checks published page assignments, orders created in the past hour currently marked failed (default 3), and optionally paid-order inactivity. Choose a quiet window longer than your usual overnight or weekend gap. This measure excludes custom statuses and offline orders without payment dates.
3. For the optional guest check, use the numeric ID of a simple product available to guests in quantity one. Save and run. The monitor starts a fresh guest cart, adds one item, inspects payment options if required, fetches checkout HTML and attempts to remove the item. No order submission or payment. Plugins may record a session, trigger automations or retain carts. Disable those on staging. A failed request can leave a session until expiry.
4. On staging only, try an invalid product ID to verify the warning email. Restore the valid ID and check for a recovery message when all enabled checks pass. Unchanged warnings are suppressed. Changing settings can also clear a warning.
5. Enable hourly checks and verify the scan history after an hour. WP-Cron depends on visits or a server cron job. For low traffic stores use a server cron. Deactivation clears the schedule. Local settings and up to 60 scan records remain after deactivation or deletion (options prefixed tssc_).

== Limitations ==

Guest requests originate from the web server. Restricted staging, private networks, firewalls, cache, redirects, custom checkout templates, wholesale logins, location rules and minimum spends can cause warnings. No browser JavaScript execution, payment authorisation, shipping quote validation or end-to-end purchase. No automatic repairs. WordPress cannot report its own complete outage. Use an independent uptime service too.

== External services ==

On WordPress 7.0 or later, administrators can optionally select Explain with AI. This sends warning labels and descriptions, including thresholds and HTTP codes, to the text provider configured through the WordPress AI Client. Review your chosen provider's terms, retention policy and fees before using it. No provider is bundled or required. No automatic AI requests are made. Advice is for review only.

== Screenshots ==

1. All enabled checks passed, including the guest cart test, with the hourly schedule and alert settings.
2. Failed orders flagged for review, with the scan history showing the earlier passing run.

== Changelog ==

= 0.1.2 =
* Fixed singular wording: "1 check needs review", "1 order" and "1 hour".

= 0.1.1 =
* Initial directory release candidate.
