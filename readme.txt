=== eDevRun Customer Lifecycle Automation for WooCommerce ===
Contributors: edevrun
Tags: abandoned cart, follow up emails, email automation, woocommerce, webhooks
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Follow-up emails, abandoned cart recovery, review requests, win-back and refer-a-friend coupons, and signed webhooks for WooCommerce.

== Description ==

eDevRun Customer Lifecycle Automation runs the follow-ups a shop owner would send by hand: a thank-you after the first order, a review request a week after delivery, a reminder when a cart is left behind, a personal code for a customer who has gone quiet. Each one is a **workflow**: one trigger, optional conditions, then steps in order, each with its own wait.

Everything runs inside your own WordPress site on the WooCommerce scheduler. By default it contacts no outside service. The one exception is the optional "Send webhook" step: if you add it to a workflow, your site sends data about that event to the https address you enter there.

= Ready recipes, one click =

* **Ask for a review**: seven days after an order is completed, an email with a direct "Write a review" link for each product the customer bought.
* **Win back**: when a customer has not ordered for 60 days, a 15% code only they can use, by email.
* **Refer a friend**: a week after a customer's first order, a 10% code they can share with up to 5 friends (once each), with "Share by email" and "Share on WhatsApp" links.

Each recipe is a normal workflow afterwards: change the wording, the wait or the discount whenever you like.

= Triggers =

* Order created, order status changed (from any status to any status), order paid, order refunded
* Customer's first order (by account or billing email)
* Customer account created
* Product review posted (right away, or when you approve it)
* Cart abandoned: signed-in customers, and guests who typed their email at checkout (block checkout and classic checkout)
* Customer inactive for N days: a daily check for win-back emails

Each event starts a workflow **once**. A repeated hook, a page reload or a second status change to the same value does not send a second email.

= Conditions (all or any) =

* Order or cart total: more than, less than, between
* Contains a product, or a product from a category
* Customer order count and total spent
* Billing country, payment method, coupon used
* Customer has a tag

= Steps =

* **Send email**: a clean, phone-friendly template with your accent colour, merge tags such as `{customer.first_name}`, `{order.number}`, `{order.items}`, `{order.total}`, `{coupon.code}`, `{cart.link}`, `{review.link}`, `{review.links}`, `{share.links}`, `{shop.name}` and `{unsubscribe.link}`. Preview it with a real order, and send a test to yourself.
* **Create unique coupon**: percent or fixed amount, expiry, minimum spend. Either a personal code (single use, only valid for that customer's email) or a code to share with friends (each person once, up to the number you set). Use `{coupon.code}` in the next email.
* **Add order note** (private or to the customer) and **change order status**
* **Add or remove a customer tag**
* **Send webhook**: POST JSON to your own https address, signed with HMAC-SHA256, retried with growing waits (1 minute, 5 minutes, 30 minutes, 2 hours), every attempt logged.

Any step can wait minutes, hours or days. Waiting steps are listed in the Queue, where you can cancel them.

= Abandoned cart recovery =

* Guests' emails are captured while they type at checkout, in the block checkout (Store API) and the classic checkout (AJAX with a security token, rate limited).
* Only the email, the cart hash, product ids, quantities and the total are stored. No names, addresses or payment details.
* `{cart.link}` brings the saved cart back on any device: the shopper taps "Restore cart" on the cart page and goes to the checkout with the email filled in. Opening the link alone never changes a cart.
* When the shopper orders, waiting reminders stop by themselves. Orders placed through the link are marked "recovered" and counted on the overview, with the revenue they brought.

= Marketing emails and unsubscribing =

* Marketing emails carry a one-click unsubscribe link, signed so it cannot be guessed, plus a List-Unsubscribe header.
* People who unsubscribe never get marketing workflows again. Workflows you mark as "order-related messages only" still reach them.
* An optional consent checkbox for the block and classic checkout: while it is on, marketing workflows only reach customers who ticked it.

= Admin that stays out of your way =

* Overview: recovered revenue, emails sent, abandoned carts, webhook failures
* Workflow editor with searchable pickers, drag-free reordering, merge-tag buttons, preview, test email and a dry run against a real order
* Queue, searchable logs, carts list, unsubscribed customers
* Works with HPOS (custom order tables) on or off
* An optional "Powered by eDevRun Lifecycle Automation" line at the bottom of the emails, off until you switch it on in Settings

= AI assistants (Abilities API / MCP) =

On WordPress 6.9 and newer, Lifecycle Automation registers three abilities with the WordPress Abilities API, so an AI assistant connected to your site (for example through the WordPress MCP adapter) can work with your automations. Only users who can manage WooCommerce can run them.

* `edevrun-customer-lifecycle-automation/list-workflows` (read-only): every workflow with its status, trigger, steps and run count.
* `edevrun-customer-lifecycle-automation/get-workflow-stats` (read-only): emails sent, carts abandoned and recovered, recovered revenue and webhook failures for a period, or the numbers of one workflow.
* `edevrun-customer-lifecycle-automation/set-workflow-active`: switch one workflow on or off, exactly like the switch in the Workflows list. Nothing is deleted.

On older WordPress versions the plugin works the same, without these abilities.

= More features =

A paid add-on adds if/else branches inside a workflow, SMS through your own Twilio account, and two more templates (a three-step abandoned cart series and a VIP thank-you with a branch). The free plugin above, ready recipes included, is complete without it.

== Installation ==

1. Install WooCommerce 8.2 or newer.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Go to WooCommerce > Lifecycle Automation and click "New workflow".
4. Pick a trigger, add steps, switch the workflow on and save.

== Frequently Asked Questions ==

= How is this different from the official AutomateWoo extension? =

Both run workflows on WooCommerce events. Lifecycle Automation adds signed outgoing webhooks with retries (so you can connect any service yourself), a dry run against a real order, a built-in carts list with recovered revenue, and a free version that covers triggers, conditions, emails, coupons, tags and webhooks without a licence key.

= Do emails send right away or later? =

Each step can wait minutes, hours or days. The wait counts from the step before it. WooCommerce's scheduler (Tools > Scheduled Actions, group "edevrun-customer-lifecycle-automation") runs waiting steps in the background.

= Will a customer get the same email twice? =

No. Each event starts a workflow once, even if WooCommerce fires the same hook again. A status change counts once per "from > to" pair.

= Which carts count as abandoned? =

A cart whose owner we can email (a signed-in customer, or a guest who typed an email at checkout) and that has no order after the time set in Settings (60 minutes by default).

= Does it work with the block checkout? =

Yes. Email capture uses the WooCommerce Store API in the block checkout and a secured AJAX request in the classic checkout. The optional consent checkbox appears in both.

= How do I check a webhook really came from my shop? =

Every request has `X-Edevrun-Timestamp` and `X-Edevrun-Signature: sha256=<hex>`. Compute HMAC-SHA256 of `timestamp + "." + raw body` with the secret from Settings and compare. Only https addresses are accepted, and private or local network addresses are refused.

= Can I send coupons that only one customer can use? =

Yes. The coupon step makes a new code for each run, valid once and only for that customer's email, with optional expiry and minimum spend.

= What happens when someone unsubscribes? =

They stop getting marketing workflows from that moment, also from workflows you create later. Order-related workflows still run. You can undo it in Settings if the customer asks.

= Does Lifecycle Automation send data anywhere? =

Only if you add a "Send webhook" step to a workflow. Then, each time that step runs, your site sends a JSON message to the https address you typed in. It contains the event and workflow name, your site address, the customer's email, first name, user ID and tags, and, when they belong to the event, the order (number, status, total, payment method, billing country, coupons, items), the cart, the coupon or the review rating. Choose a receiver you trust and mention it in your shop's privacy policy.

Without a webhook step the plugin contacts no outside service. Nothing is ever sent to eDevRun. Emails go through your site's normal mail setup.

= What do the ready recipes do? =

They create a normal workflow in one click: "Ask for a review" (7 days after completion, a review link for each product), "Win back" (after 60 days without an order, a personal 15% code) and "Refer a friend" (a week after the first order, a 10% code up to 5 friends can use, with share links). Open the workflow to change anything.

= Does Lifecycle Automation add a link to my shop or emails? =

Not unless you ask for it. Settings has a switch "Show a small 'Powered by eDevRun Lifecycle Automation' link to help others find it". It is off by default; when on, one small line appears at the bottom of Lifecycle Automation's emails. Nothing is ever added to your storefront.

= Which AI assistant abilities are there? =

Three, on WordPress 6.9 and newer: `edevrun-customer-lifecycle-automation/list-workflows` and `edevrun-customer-lifecycle-automation/get-workflow-stats` (both read-only) and `edevrun-customer-lifecycle-automation/set-workflow-active` (switches a workflow on or off). They are available to users who can manage WooCommerce, through the Abilities API, its REST endpoints (`/wp-json/wp-abilities/v1/`) and MCP clients connected through the WordPress MCP adapter. Visitors and customers cannot run them.

= Does it support HPOS? =

Yes. Order data is read only through WooCommerce's order functions, and the plugin is tested with custom order tables on and off.

== Screenshots ==

1. Overview: revenue from recovered carts, emails sent, abandoned carts and webhook failures at a glance.
2. Ready recipes: ask for a review, win back and refer a friend, each turned on with one click.
3. Workflow editor: trigger, conditions and steps on one line, each step with its own wait.
4. The cart reminder email on a phone, with the items and a link that refills the cart.
5. Carts: who left what, which carts came back and which turned into orders.
6. Block checkout with the optional, unticked consent checkbox.
7. Searchable picker for triggers, statuses, products and countries, usable with the keyboard.
8. Email preview with sample data and the coupon made by the step before.
9. Dry run: check a workflow against a real order before you switch it on.
10. The refer-a-friend email with the shared code and share links.

== Privacy ==

Lifecycle Automation stores, in its own database tables: workflows; a run log (dates, order numbers, email addresses, what each step did); carts (email, cart hash, product ids, quantities, total, a random restore token); contacts (email, tags, unsubscribe date, consent date); webhook deliveries (address, payload, response code). Carts that never became orders are deleted after the number of days you set (60 by default); log lines after 90 days by default.

Lifecycle Automation sends data to an outside address only when the shop owner adds a "Send webhook" step to a workflow, and only to the https address entered in that step. The FAQ "Does Lifecycle Automation send data anywhere?" lists what a webhook contains. Nothing is sent to eDevRun. Uninstalling removes Lifecycle Automation's data only when "Delete all Lifecycle Automation data" is ticked in Settings; orders, products and coupons are never touched.

== Changelog ==

= 1.0.0 =
* First release: workflows with 9 triggers, 9 conditions and 7 step types, ready recipes (ask for a review, win back, refer a friend), abandoned cart recovery with attribution, personal and shareable coupons, signed webhooks with retries, unsubscribe and consent handling, queue, logs, dry run, and abilities for AI assistants (WordPress 6.9+).

== Upgrade Notice ==

= 1.0.0 =
First release.
