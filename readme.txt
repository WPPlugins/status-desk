=== Status Desk – Custom Order Status for WooCommerce ===
Contributors: wedoingood
Donate link: https://wedoingood.com/plugins/status-desk/?utm_source=wordpress.org&utm_medium=readme-donate&utm_campaign=status-desk-pro
Tags: custom order status, order status, woocommerce order status, custom status, order statuses
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.9.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add custom order statuses to WooCommerce: colors, icons, customer emails, one-click next-status buttons and bulk status changes. Safe deletion.

== Description ==

Status Desk adds your own order statuses to WooCommerce — "Packed", "Shipped", "Ready for pickup", "Awaiting stock" — and helps your team move orders through them quickly.

= Statuses =

* Create unlimited custom order statuses with a stable slug.
* Badge color and icon in the orders list (text color is picked automatically for contrast).
* Arrange your statuses in the order process by dragging them (or with the arrows); WooCommerce's own statuses stay where they are.
* Ready-to-use example: Packed → Shipped in one click.

= Customer emails =

* Email the customer when an order moves to a custom status.
* Each email is a regular WooCommerce email (WooCommerce → Settings → Emails): edit subject, heading, text and format, or switch it off.
* Each status email goes to a customer only once per order, so an order moved back and forth does not send the same email twice. Send it again on purpose from the order actions.
* Placeholders: {site_title}, {order_number}, {order_date}, {status}. The template can be overridden in your theme.
* "Send a test email to me" shows a status email in your own inbox first; the customer gets nothing.

= Faster order handling =

* One-click next-status buttons for your statuses, in the orders list and in the order preview.
* Bulk actions: "Change status to …" for every custom status.
* Dashboard widget "Orders by status": how many orders wait in each status, linked to the orders list.

= Order behavior per status =

* Treat orders as paid.
* Let customers pay for the order (Pay button in My Account).
* Keep order items and totals editable.
* Include or exclude the status in WooCommerce Analytics and reports.
* Show or hide the status in admin lists and filters.

= Safe by design =

* A status cannot be deleted while any order still uses it — including orders in the Trash.
* Built-in WooCommerce statuses cannot be overwritten.
* Existing orders are never changed automatically.
* Switching from another custom-status plugin? Import its statuses with one click, then deactivate it.
* Copy your statuses to another shop as a settings file, for example from a test site to the live shop. A check screen shows what changes before anything is saved, and nothing is deleted.

= Compatibility =

* High-Performance Order Storage (HPOS) and legacy order storage.
* Cart and Checkout blocks (the plugin does not change checkout).
* No external requests (except an optional feedback form when you turn it off), no tracking, no custom database tables.

= Status Desk Pro =

A paid add-on for shops where more than one person handles orders. Everything in Status Desk, plus:

✔ **Orders move on by themselves** — after a set time, for all orders or for one payment method.

✔ **Team emails for each status** — the items, the address and your note, right away or once a day.

✔ **Late orders get flagged** — set a time limit for each status.

✔ **Bank transfers in their own status** — a starting status for each payment method.

✔ **Status messages in My Account** — fewer "Where is my order?" emails.

✔ **Status history on every order** — who moved an order, and when.

And many more features: [see the full list of Status Desk Pro features →](https://wedoingood.com/plugins/status-desk/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=status-desk-pro)

More about Status Desk: [wedoingood.com/plugins/status-desk](https://wedoingood.com/plugins/status-desk/?utm_source=wordpress.org&utm_medium=readme-more&utm_campaign=status-desk-pro)

== External services ==

Status Desk contacts no outside service while it works.

**Feedback form when you turn Status Desk off (wedoingood.com, run by us, the authors of Status Desk).** When you click "Deactivate" for Status Desk or its Pro add-on on the Plugins screen, a short form asks why. Nothing is sent unless you pick a reason and press "Send & turn off"; "Skip & turn off" and "Just for a while" send nothing. When you send it, your server sends to wedoingood.com: the reason you picked and what you typed, the Status Desk, WordPress, WooCommerce and PHP versions and the language of your dashboard, and your email address only if you tick "You may reply to me". Your site address is not sent. Like any web request, it shows wedoingood.com your server's IP address; only a scrambled form of it is kept, for one hour, to stop floods. [Privacy policy](https://wedoingood.com/privacy-policy/), [legal notice](https://wedoingood.com/legal-notice/). The review request on the plugin's own screen is only a link to its review page on wordpress.org; nothing is sent.

== Installation ==

1. Install and activate WooCommerce.
2. Upload and activate Status Desk.
3. Open WooCommerce → Status Desk and add your first status.

== Frequently Asked Questions ==

= Is there a paid version? =

Yes: Status Desk Pro, a separate add-on that runs next to the free plugin. The free plugin stays complete on its own. [What Pro adds](https://wedoingood.com/plugins/status-desk/?utm_source=wordpress.org&utm_medium=readme-faq&utm_campaign=status-desk-pro)

= Can I hide the notes about Status Desk Pro? =

Yes. Click "Hide Pro notes" under a note: the notes stay hidden until you log in again. They are never shown while Status Desk Pro is active, and site builders can turn them off with the `status_desk_show_pro_notes` filter.

= Where do I find Status Desk after installing it? =

In the admin menu, go to WooCommerce → Status Desk. You can also click "Settings" under the plugin's name on the Plugins screen.

= Will deleting a status break my orders? =

No. A status that is used by any order, including trashed orders, cannot be deleted. Reassign those orders first.

= Can I change a slug later? =

No. The slug is stored on every order in that status, so it is locked after creation. Create a new status and move the orders instead.

= Does it work without HPOS? =

Yes. Both order storage modes are supported, and links to filtered order lists adapt automatically.

= What happens to my orders if I turn off or delete Status Desk? =

Orders are never deleted. While Status Desk is off, WooCommerce can't show its statuses, so orders with a Status Desk status move to a standard status (for example Packed → Processing). Customers are not emailed, and a note is added to each order. You choose the standard status for each status under "If Status Desk is turned off"; Automatic uses the standard status it is shown after. Apps connected to your store, for example for shipping or accounting, see the standard status while Status Desk is off. When you turn Status Desk on again, the orders move back, unless you changed their status in the meantime.

= What happens to my statuses if I delete the plugin? =

They stay, unless you enable "Delete all Status Desk data when the plugin is deleted" in Settings. Orders themselves are never deleted.

= I don't see the next-status buttons in the orders list =

They are in the Actions column, which WooCommerce hides by default. Status Desk shows a "Show the Actions column" button when that is the case, or enable it under Screen Options → Columns on the orders screen. The buttons are always available in the order preview (eye icon).

= Are status emails sent for bulk actions? =

Yes. A status email is sent when an order enters the status — by hand, by a button, by a bulk action or by another plugin — once per order: if the order comes back to that status later, the customer is not emailed again (switch this off in Settings → Notifications). Bulk actions on many orders send the emails in the background. Developers can skip individual emails with the status_desk_send_status_email filter.

= How do I edit the text of a status email? =

Check "Email the customer" on the status, save, then click "Edit customer email". It opens the email in WooCommerce → Settings → Emails.

= I use another custom status plugin. Can I switch? =

Yes. Keep the other plugin active, open the Import & export tab, import its statuses, then deactivate the other plugin. Orders keep their status.

= Where can I get help? =

Ask in the support forum of this plugin on WordPress.org. Support is free and best effort: we read the forum regularly and fix confirmed bugs in the next release. Please describe the steps and what you expected instead; never post passwords or other private data.

= How do I report a security issue? =

Please email office@wedoingood.com and do not post it in the support forum. We confirm the report, fix it and release an update.

== Screenshots ==

1. Managed statuses with colors and icons.
2. Add or edit a status.
3. Next-status buttons and bulk actions in the orders list.
4. A customer email in WooCommerce → Settings → Emails.
5. Import statuses from another plugin.

== Upgrade Notice ==

= 1.9.1 =
The dashboard widget shows your statuses in their colors. Settings don't change.

= 1.9.0 =
Status order by drag and drop, test emails, a dashboard widget and settings import & export. Fixes for shops with Germanized or a deposits plugin. Settings don't change.

= 1.7.7 =
German (Germany) and Ukrainian now come from translate.wordpress.org as language packs. No changes to statuses, orders or emails.

= 1.7.6 =
Readme only. No changes to statuses, orders or emails.

= 1.7.5 =
German translation (de_DE, de_DE_formal, de_AT, de_CH), including the customer status email.

= 1.7.4 =
Security hardening. Recommended update.

= 1.7.3 =
New plugin name and readme text. No code changes.

= 1.7.0 =
Short notes about Status Desk Pro on the Status Desk screen, which you can hide. No changes to statuses, orders or emails.

= 1.6.10 =
Readme: a section about Status Desk Pro. No code changes.

= 1.6.9 =
Support and plugin page links. No functional changes.

= 1.6.8 =
Improved handling of orders when Status Desk is turned off or deleted.

= 1.6.6 =
Form values are read in the request handlers. Readme and code tidy-up. No functional changes.

= 1.6.4 =
Plugin homepage and author links. No functional changes.

= 1.6.3 =
First release on WordPress.org.

== Changelog ==

= 1.9.1 =
* Fix: the dashboard widget "Orders by status" shows your own statuses in their colors again; before, their badges were grey.

= 1.9.0 =
* New: arrange your statuses by dragging them or with the arrows ("Change order" on the Statuses screen). WooCommerce's own statuses stay where they are; the order is used in the orders list, its filters and the status dropdown.
* New: "Send a test email to me" next to a status's customer email. It uses a recent order and goes only to you.
* New: dashboard widget "Orders by status" with the orders waiting in Pending payment, On hold, Processing and your own statuses.
* New: Import & export. Download your statuses with their colors, icons, buttons and emails as a file and upload it in another shop. A check screen shows what will be added or changed; nothing is deleted and orders are never part of it.
* With Germanized, customers no longer get the order confirmation twice when a new order goes straight into a paid Status Desk status (for example with Status Desk Pro's status per payment method).
* Turning Status Desk off no longer moves orders whose status still belongs to another active plugin, for example "Partially Paid" of a deposits plugin that was imported. On the Import & export tab, "Statuses of another plugin" marks such statuses and leaves them unchecked.
* The next-status buttons in the orders list show the status name next to the icon, in the status color, and status badges use a softer shade of their color, like WooCommerce's own badges.
* German for Austria and Switzerland is now loaded the same way as in the other wedoingood plugins. Nothing changes for you.

= 1.8.0 =
* Two weeks after you install Status Desk, its own screen asks once for a review on WordPress.org. "Later" asks again in 30 days; "Don't ask again" and "Leave a review" end it. A short "Rate Status Desk" line with five stars sits in the footer of Status Desk's screens.
* When you deactivate Status Desk or Status Desk Pro, a short form asks why; for Status Desk it comes after the warning about orders in Status Desk statuses. It is optional: nothing is sent unless you press "Send & turn off" (see External services).
* Code comments removed, so the plugin files are smaller. No changes to how the plugin works.

= 1.7.8 =
* Tested with WordPress 7.2 and WooCommerce 11.3.

= 1.7.7 =
* Translations: German (Germany, informal and formal) and Ukrainian come from translate.wordpress.org as language packs, which WordPress installs on its own. The German files for Germany are no longer in the plugin; Austria and Switzerland keep theirs for now.
* German: the words of the WordPress glossary (Button, individuell, Titelform, Page-Builder) and German typography (non-breaking spaces); plugin names stay English.
* No changes to statuses, orders or emails.

= 1.7.6 =
* Readme: donate link to the plugin page; the short description and a tag say "order statuses" too.
* No changes to statuses, orders or emails.

= 1.7.5 =
* German translation in four variants (Germany informal and formal, Austria, Switzerland): screens, notices and the customer status email. A language pack from translate.wordpress.org, when there is one, is used first.

= 1.7.4 =
* Security hardening.
* Status labels and help tips are always shown as plain text.

= 1.7.3 =
* The plugin is now called "Status Desk – Custom Order Status for WooCommerce". New short description and tags. No changes to statuses, orders or emails.

= 1.7.2 =
* The card about Status Desk Pro on the Statuses tab ends with a line that Pro does more than these five features, with a link to the full list on the plugin page. No changes to statuses, orders or emails.
* Readme: the Status Desk Pro section ends with a link to the full list of features.

= 1.7.1 =
* The card about Status Desk Pro on the Statuses tab now shows from the first day, across the full width, with five Pro features. Its heading counts days, then weeks, months and years. "Hide Pro notes" hides it until your next log-in.
* The "Status Desk Pro" tab: every feature has a picture, and all cards have the same size.
* No changes to statuses, orders or emails.

= 1.7.0 =
* Short notes about Status Desk Pro on the Status Desk screen only: in Settings → Notifications, in the status form, once on the Statuses tab after two weeks of use, and a "Status Desk Pro" tab. "Hide Pro notes" or × hides them until your next log-in. They are not shown while Status Desk Pro is active.
* Links to wedoingood.com carry fixed utm labels that name the place of the link. Nothing is sent from your site.
* No changes to statuses, orders or emails.

= 1.6.10 =
* Readme: a section about Status Desk Pro and an FAQ entry. No code changes.

= 1.6.9 =
* Support forum link in the plugin row; plugin page and support forum links in the Help tab. No functional changes.

= 1.6.8 =
* Improved handling of orders when Status Desk is turned off or deleted: they move to a standard status and back when Status Desk is turned on again. No customer emails; a note is added to each order.
* New setting per status: "If Status Desk is turned off".
* The Plugins screen shows where orders move before Status Desk is turned off.
* "Delete all Status Desk data" also cleans up settings from earlier versions.

= 1.6.6 =
* Form values are read in the request handlers, after the security checks.
* Readme text and code tidy-up. No functional changes.

= 1.6.4 =
* Plugin homepage and author links point to wedoingood.com. No functional changes.

= 1.6.3 =
* First release on WordPress.org.
