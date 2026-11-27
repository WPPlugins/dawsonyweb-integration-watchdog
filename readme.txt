=== DawsonyWeb Webhook Monitor and Alerts for WooCommerce ===
Contributors: dawsonyweb
Tags: woocommerce, webhooks, action scheduler, wp-cron, email alerts
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Monitor WooCommerce webhooks, get email alerts for delivery failures, and check Action Scheduler queues and WP-Cron health.

== Description ==

Monitor WooCommerce webhooks and receive email alerts when repeated deliveries fail or WooCommerce disables a webhook. Check Action Scheduler backlogs and WP-Cron health from one admin workspace, so you can investigate problems before more work is delayed.

WooCommerce webhooks can send order, customer and product events to warehouses, accounting systems, CRMs and automation tools. Repeated delivery failures can cause WooCommerce to disable a webhook. Your shop may still accept orders while the connected system stops receiving those events.

DawsonyWeb Webhook Monitor and Alerts for WooCommerce adds visibility to that process. Its admin workspace is called Integration Watchdog and is available under WooCommerce.

= Webhook monitoring and email alerts =

* Receive an early warning when consecutive delivery failures reach your chosen threshold.
* Receive an alert when WooCommerce disables a webhook after repeated delivery failures.
* See webhook status, destination host, consecutive failures and the last delivery result observed since activation.
* Review a disabled webhook and switch it back on after checking the receiving system. Its failure count is cleared.
* Optionally raise WooCommerce's delivery failure limit from its default of 5, up to 100. The plugin never lowers a higher limit set by other code.

= Action Scheduler and WP-Cron checks =

* View pending jobs, overdue jobs and jobs that failed within the last seven days.
* Choose how late jobs must be, and how many must be overdue, before a backlog alert is raised.
* Inspect a sample of affected background-job types and open WooCommerce's Scheduled Actions screen for further investigation.
* Check when the watchdog last ran, overdue WordPress events and whether the site can reach its own scheduler.
* View webhook, background-job and scheduler checks in Tools > Site Health.

The scheduled check runs through Action Scheduler every 15 minutes. If the scheduler stops completely, it cannot run that check or send its scheduled backlog email. The workspace and Site Health show the stale-check warning when you visit them. This is not an external uptime-monitoring service.

= Alerts without repeated notices =

Webhook alerts are deduplicated during a run of failures; a successful delivery allows a later incident to alert again. Backlog alerts are limited to once per day. The plugin sends up to 20 incident-alert emails per UTC day, followed by one limit-reached summary. Manually requested test alerts are outside that limit.

At most one dismissible alert appears on other WooCommerce admin screens. The full alert list remains in Integration Watchdog. Choose the alert recipient and turn individual alert types on or off in Alerts & settings.

= What it does not do =

The plugin monitors native WooCommerce webhooks. It does not monitor every third-party plugin's separate webhook system, create shipping integrations, replay missed events, retry failed deliveries or automatically reactivate a webhook.

Switching a webhook back on does not resend missed orders or other events. Check the receiving system and reconcile any missing records separately. Background-job inspection does not run or delete those jobs.

The dashboard and periodic disabled-webhook scan each inspect up to 200 webhooks per list. Job breakdowns use a sample of up to 100 actions. These limits keep the workspace bounded; it is not a full delivery-history archive.

= Privacy and data storage =

Settings, recent per-webhook delivery results, alert state and notices are stored in WordPress options. Scheduler diagnostics use temporary WordPress transients. The plugin does not copy order payloads or webhook signing secrets into its monitoring state.

Destination hosts are shown by default. Authorised staff can expand a delivery URL, which may contain private tokens. Review names, URLs and technical error messages before sharing screenshots or alerts.

There is no account, licence key, telemetry or external monitoring service. Alert emails use your site's configured WordPress email system. A scheduler diagnostic makes an occasional request to your own wp-cron.php; no diagnostic data is sent to DawsonyWeb.

= Included at no charge =

All features described here are included. No paid add-on is required. For help with a failing integration, use the WordPress.org support forum or [DawsonyWeb WordPress and WooCommerce support](https://dawsony.com/wordpress-woocommerce-support).

== Installation ==

1. Install and activate WooCommerce 9.2 or newer. WordPress 6.6 or newer and PHP 8.0 or newer are required.
2. Find the plugin through Plugins > Add New, or upload its ZIP through Plugins > Add New > Upload Plugin.
3. Activate DawsonyWeb Webhook Monitor and Alerts for WooCommerce.
4. Open WooCommerce > Integration Watchdog.
5. In Alerts & settings, check the recipient address and use Send a test alert. A blank recipient uses the site administrator's email.
6. Review the Webhooks, Background jobs and scheduled-task checks. Existing webhooks do not need recreating.

== Frequently Asked Questions ==

= What is a WooCommerce webhook? =

A webhook sends an event, such as an order being created, from WooCommerce to a configured URL. This plugin watches WooCommerce's native webhook delivery hooks and status; it does not create the connection to the receiving system.

= Why was my webhook disabled? =

WooCommerce disables native webhooks after repeated unsuccessful deliveries. Check the destination, response code and connection error, then investigate the receiving system before switching the webhook back on.

= Why can the default failure limit of 5 disable a webhook on the seventh failure? =

WooCommerce checks whether the existing count is already greater than its configured limit before increasing the count. With the default limit of 5, that check disables the webhook on the seventh consecutive failure. The workspace reads the effective limit, including changes made by other code.

= Does reactivating a webhook resend missing orders? =

No. It changes the webhook back to active and clears its failure count. It does not replay failed deliveries or events that happened while the webhook was disabled. Reconcile missing records with the receiving system.

= Will it email me if WP-Cron stops entirely? =

The scheduled backlog check depends on WordPress and Action Scheduler running. It cannot send that scheduled email while its own job cannot execute. The admin workspace and Site Health diagnose a stale check when opened. Use an independent external monitor if you need notifications while the entire site or scheduler is unavailable.

= Does it replace Action Scheduler? =

No. It counts pending, overdue and recent failed actions and links to WooCommerce's Scheduled Actions screen. It does not process, retry or delete those jobs.

= Why have I not received an alert email? =

Use Send a test alert, check the recipient and spam folder, and verify your site's email configuration. A successful WordPress send request does not prove delivery to an inbox. Check which alert types are enabled and whether the daily incident-email limit has been reached. Notices remain available in the workspace.

= Does it support HPOS and the block checkout? =

Yes. It declares compatibility with High-Performance Order Storage and WooCommerce cart and checkout blocks. Monitoring does not read or change order records.

= Who can use the workspace? =

Accounts with the manage_woocommerce permission, normally administrators and shop managers. Changes use permission checks and nonce-protected forms.

= Does it work on multisite? =

Activate and configure it separately on each site that uses WooCommerce. Network-wide activation is not supported. Settings and monitoring state are stored separately for each site.

= What happens when I deactivate or delete it? =

Deactivation stops the plugin's scheduled check and clears its loopback diagnostic cache. Deleting it removes its own settings, monitoring state, notices, diagnostics and scheduled checks. WooCommerce webhooks, their statuses and their failure counts are retained. The plugin's failure-limit filter no longer applies after deactivation.

== Screenshots ==

1. Overview with webhook alerts, delivery status and the most recent scheduler check. Demonstration shop data.
2. Native WooCommerce webhooks with destination hosts, failure counts and recovery controls. Demonstration endpoints.
3. Action Scheduler pending, overdue and recent failed-job counts with scheduler diagnostics.
4. Alert recipient, early-warning threshold, failure limit and backlog settings, plus a manual test alert.

== Changelog ==

= 1.0.3 =
* Improved plugin directory listing and documentation.
* Added WordPress 7.2 compatibility verification and directory artwork.

= 1.0.2 =
* Updated the plugin display name with distinctive DawsonyWeb branding.
* Limited notices on other admin pages to one dismissible alert on WooCommerce screens.

= 1.0.1 =
* Updated the public plugin name. No functionality changes.

= 1.0.0 =
* Initial release with native WooCommerce webhook monitoring, alerts and background-job checks.
