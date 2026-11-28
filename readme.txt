=== VCR — Fiscal Receipts for Armenia (eHDM) ===
Contributors: blobsolutions
Tags: woocommerce, armenia, fiscal, receipts, ehdm
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 0.1.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Issue Armenian fiscal receipts (e-HDM) to the State Revenue Committee from WooCommerce orders. Multi-currency, refunds, async retries.

== Description ==

The official WooCommerce plugin for the [VCR.AM](https://vcr.am) Virtual Cash Register. Issues Armenian fiscal receipts (e-HDM) to the State Revenue Committee directly from WooCommerce orders and refunds — fulfilling the obligation in Tax Code Article 380.1 (HO-280-N) and Government Decision 1976-N.

= Why this plugin =

* **Direct SRC integration.** Talks to the official VCR.AM gateway, not a third-party reseller.
* **Asynchronous fiscalization.** Uses WooCommerce Action Scheduler — customer checkout is never blocked by SRC slowness; failed transmissions retry automatically.
* **Multi-currency first-class.** Orders in USD/EUR/RUB are sent in their own currency and converted to AMD by VCR, at the Central Bank of Armenia rate the law names for that day. Your store never has to reach the Central Bank itself.
* **Refund-aware.** A full refund of an order is reversed at the tax authority automatically. A partial refund is flagged for you to register by hand, because the reversal has to name the exact lines.
* **Customer-facing receipt.** A verification link to the official receipt page on the thank-you page and in transactional emails.
* **HPOS + Cart/Checkout Blocks compatible.**
* **Encrypted credentials at rest** (libsodium).

= Requirements =

* WordPress 6.7 or newer
* WooCommerce 9.4 or newer
* PHP 8.3 or newer
* A VCR.AM account and API key — sign up at [vcr.am](https://vcr.am)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install via the WordPress plugin directory.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **WooCommerce → Settings → VCR** and press **Connect to VCR.AM**. You sign in, choose which cash register this store should file its receipts to, and you are returned here connected — there is no key to find or copy. If you would rather use a key you already have, paste it into the **API Key** field instead and press **Save changes**.
4. The screen then opens with a checklist of what is ready and what is not. It names the register the key belongs to — the business, the TIN, the register number — says whether its receipts are real or test, and lists anything still missing with the one next step that applies and who can take it. Work down the list.
5. Pick the **default cashier**. The dropdown loads from your VCR account once the key is stored. If it is empty, the register has no cashier yet: add one in the VCR dashboard — owner, accountant and developer accounts can all do it — and for a one-person shop, opening the register's desk once is enough.
6. Pick a **classifier code for new catalog items**, under **Catalog**. It says what kind of thing your store sells, and it is the one answer the plugin cannot work out for you. Type a code or a word from its name and choose from the list; only codes the tax service accepts are offered. With it set, any product your register does not already have is added to its catalog as its first receipt is filed. Leave it empty and the plugin only sells what you have entered in VCR yourself, holding any other order for manual review. If your register has more than one department, pick the one new items belong to as well — that is the tax regime they will be filed under.
7. If you take cash on delivery, choose under **Cash on delivery** when its receipt is issued: when the order is placed (the default) or when you mark the order Completed. Orders paid online are always fiscalized the moment the payment clears.
8. Leave the **Advanced** tab alone unless you know you need it. It holds the Base URL, for stores pointed at a staging VCR endpoint, and an **override department**, which books every line of every order under one department regardless of the department its offer was registered with. The department determines the tax regime (VAT, VAT-exempt, turnover tax, micro-enterprise) printed on the receipt, and a fiscal receipt can only be refunded and reissued, never corrected.

== Frequently Asked Questions ==

= Do I need a VCR.AM account? =

Yes. The plugin issues receipts through the VCR.AM gateway, which talks to the State Revenue Committee on your behalf. Sign up at [vcr.am](https://vcr.am).

= The cashier dropdown is empty. What do I enter? =

Nothing — read the checklist at the top of the settings screen, which says which of four things happened: the server could not be reached, the key was rejected, the register never finished activation with the tax service, or the register simply has no cashier yet. The last one is not a settings problem: add a cashier in the VCR dashboard — owner, accountant and developer accounts can all do it, and for a one-person shop, opening the register's desk once is enough. Reload the settings screen afterwards and the cashier appears.

= Do I have to add every product to VCR by hand? =

No. Set a classifier code under **WooCommerce → Settings → VCR** and each product is added to your register's catalog the first time it is sold, with its own name on the receipt. If you have already built that catalog yourself and your products carry the same SKUs, those offers are used as they are — including the classifier code you chose for each one, which the plugin never overwrites. You can refine any code in VCR afterwards and it stays refined.

= I renamed a product. Will its receipts use the new name? =

No. A product title is as often rewritten for a category page or for search as it is to say what the buyer bought, so the plugin does not treat one as the other. What does carry through is **Name on the fiscal receipt**, under Product data → General: edit that and the catalog item is renamed to match, usually within a minute. Emptying it counts as an edit too, and puts the product name back.

Receipts already issued never change, either way. Each one froze the name it printed at the moment it was filed, so last month's receipt and tomorrow's stay exactly as the tax service received them.

One case the plugin leaves alone: if you translated an item's title in VCR into Armenian, Russian and English, editing the box here will not overwrite those. Rename it in VCR instead.

= A product name is too long for the receipt. What do I do? =

Fill in **Name on the fiscal receipt** on that product, under Product data → General; its variations use that name too unless you give one its own. A receipt line holds 50 characters. The plugin does not shorten names on its own, because that line is the one the buyer reads to recognise what they bought and the one the tax service files.

= Does it support multi-currency stores? =

Yes. Orders in non-AMD currencies go to VCR in the currency the customer paid in, and VCR converts each line to AMD at the Central Bank of Armenia rate the law names for that day — the same conversion that goes on the receipt. A refund asks VCR for the rate that governed, so it cannot drift from the sale it reverses; if VCR cannot answer, the refund is held for you to register by hand rather than filed at a made-up figure.

= What happens if SRC is down? =

Nothing customer-facing. The fiscal job is queued via Action Scheduler and retries with exponential backoff. The order is marked as `pending` until the receipt issues. Persistent failures surface in the admin as a notice.

= Is High-Performance Order Storage (HPOS) supported? =

Yes — declared compatible. Works with both the legacy `wp_posts` storage and the new `wc_orders` tables.

= Does it support the new block-based Checkout? =

Yes — declared compatible.

= Something went wrong. What do I send to support? =

Open the order and follow **Something wrong? Build a problem report** in the fiscal receipt box, or use **Report a problem** on the plugin's row on the Plugins screen. The page shows a report: plugin, WordPress, WooCommerce and PHP versions, the plugin's settings without the API key, the state of the order and of its receipt, and the plugin's own journal of what happened. It holds nothing about your customer — no name, address, phone number or email.

Opening that page sends nothing. Read the report, describe what you saw, and press **Send to VCR.AM support**; you get a reference to quote. Or **Copy** the report or **Download as a file** and email it to support@vcr.am yourself. From a shell, `wp vcr report` and `wp vcr report --order=<id>` print the same report, and adding `--send --message="..."` sends it.

= An order is paid at the bank but still "Pending payment", and there is no receipt. Why? =

The plugin requests a receipt when WooCommerce marks the order as paid. If the payment gateway took the money and never told the store, the order stays unpaid as far as WooCommerce knows, and the plugin was never asked. The fiscal receipt box on the order says so. Change the order status to **Processing** and the receipt is registered; then ask the payment gateway's support why its confirmation did not arrive.

== External services ==

This plugin connects to one external service. The connection is made server-to-server from your WordPress installation; no third-party JavaScript is loaded into your customers' browsers.

= VCR.AM gateway (vcr.am) =

When an order is paid (or, for cash-on-delivery, marked completed) the plugin transmits the order's fiscal data to the VCR.AM gateway, which forwards a fiscal receipt to the Armenian State Revenue Committee (SRC). When a refund is issued the plugin transmits a corresponding refund record.

**What is sent:** line items (product name, SKU, quantity, unit price, tax), order total, payment method (cash / non-cash split), currency, the configured cashier and department identifiers, and — for refunds — the refund amount and refund-reason text. **No customer name, email, phone number, billing address, or IP address is transmitted.**

For a multi-currency store the plugin also asks this same gateway for the AMD rate that governs a refund. That request names the currency and nothing else — no order data and no customer data.

**Why it is sent:** to fulfil the merchant's obligation under Armenian Tax Code Article 380.1 (HO-280-N) and Government Decision 1976-N to issue a fiscal receipt for every taxable sale through a registered electronic Cash Register (e-HDM).

**Classifier search, on the settings screen:** while an administrator searches for a classifier code under **WooCommerce → Settings → VCR**, the plugin sends what they typed to this same gateway and shows the codes it answers with. Saving a code, and opening the settings screen with one saved, checks it the same way. Only the search text or the code is sent.

**Problem reports, only when you send one:** the **VCR problem report** screen (and `wp vcr report --send`) can send a diagnostic report to this same gateway. It is sent only when an administrator presses **Send to VCR.AM support** on that screen, after the full report has been shown to them, or runs the command with `--send`. The plugin never sends one on its own, on a schedule, or on an error. What is sent: the text the administrator typed, the contact they entered, plugin, WordPress, WooCommerce and PHP versions, the site address, the plugin's settings without the API key, the state of the order and its receipt, and the plugin's journal of events. No customer name, email, phone number, billing address, or IP address is in it.

**Where data is sent:** `https://vcr.am/api/v1/` (default; configurable in plugin settings).

**Service Terms of Use:** https://vcr.am/terms
**Service Privacy Policy:** https://vcr.am/privacy

= What the plugin keeps on your own site =

The plugin keeps a journal in a table of its own in your WordPress database (`{prefix}vcr_journal`): which order events it saw, whether it queued a receipt and why not when it did not, and how each attempt ended, and each call it made to VCR.AM (method, path, result, and the server's id of the call; never its contents). It is what a problem report is built from. Lines hold order and refund ids, statuses and error messages; email addresses and phone numbers inside an error message are masked before the line is written. A line is deleted after 365 days, and the table is dropped when the plugin is uninstalled. The journal never leaves your site unless you send or copy a report out of it yourself.

= GDPR / data-transfer notes =

* The plugin's data flow constitutes an **EU → Armenia transfer of personal data** *only* under specific configurations. By design the plugin does not transmit customer identifiers to vcr.am — order data is pseudonymous from the SRC side. Where transfer rules apply, they apply between the merchant (controller) and VCR.AM (processor) under Standard Contractual Clauses; merchants should obtain a signed Data Processing Addendum from VCR.AM before activating the plugin in production.
* Fiscal records issued to the SRC are subject to the statutory retention period in Armenian Tax Code Article 56 (typically 5 years). The plugin's GDPR Personal Data Eraser will retain these records on legal-obligation grounds (GDPR Article 17(3)(b)) and emit an explanatory message to the data-protection officer reviewing the request.

== Changelog ==

= 0.1.16 - 2026-11-28 =
* Fixed: an order whose receipt failed or needs your attention could not be saved: a changed status or address was lost on **Update**, and the **Fiscalize now** button in its fiscal receipt box did nothing either; **Register refund now** on a refund had the same fault. Both buttons are links now, and the order saves as any other does.
* Fixed: on WooCommerce 9.4, the Plugins screen and the return from **Connect to VCR.AM** stopped with "Class WC_Settings_Page not found".
* Fixed: the badge in the **Fiscal** column of the orders list was styled with WooCommerce's order-status class, so tools that read the order status off that list could read the fiscal status instead.
* Changed: the note under **Name on the fiscal receipt** on a product is shown under the field rather than behind a question-mark tip.
* Changed: no deprecation notices on PHP 8.6.
* Tested with WooCommerce 11.3: WooCommerce's own end-to-end and REST API tests now run against a store with this plugin active.

= 0.1.15 - 2026-11-23 =
* Changed: the **classifier code for new catalog items** is now picked from a list instead of typed. Type a code or a word from its name, and only codes the tax service accepts are offered. A store had typed "47", which is not a code, and its first order with a new product was refused.
* New: the setup checklist turns red when the saved classifier code is one the tax service refuses, and names the nearest codes it accepts. A code saved by an earlier version is checked too.
* New: an order refused because of the classifier code now says which setting to fix, and that **Fiscalize now** registers it without charging the customer again. Until now it said only "Validation failed".
* Fixed: saving the settings while the cashier or department list could not be loaded no longer clears the cashier or department you had chosen.

= 0.1.14 - 2026-11-16 =
* New: **Report a problem**. From the fiscal receipt box on an order, or from the plugin's row on the Plugins screen, the plugin shows a report of what it knows: versions, settings without the API key, the state of the order and its receipt, and its own journal of what happened. Describe what you saw and press **Send to VCR.AM support**, or copy the report or download it. Nothing is sent until you press the button, and the report holds nothing about your customer. `wp vcr report` does the same from a shell.
* New: the plugin keeps a journal of its own: which order events it saw, whether it queued a receipt and why not when it did not, how each attempt ended, and each call it made to VCR.AM. It is kept for a year in a table of its own and removed when the plugin is uninstalled.
* New: an order that is still unpaid in WooCommerce and has no receipt now says why in its fiscal receipt box. The store that prompted this had a bank that charged the customer and a payment gateway that never told WooCommerce; the plugin was never asked for a receipt, and nothing on the screen said so.
* Fixed: the **Test connection** button on the settings screen was missing from every release so far. Its script was left out of the plugin's ZIP.
* Fixed: refunds are shown on an order the plugin never registered a sale for.
* Fixed: `wp vcr status` no longer prints a login and password embedded in the base URL.

= 0.1.13 - 2026-10-13 =
* New: WordPress tells you when a newer version of this plugin is out, the way it does for every other plugin — a notice on the Plugins screen, the changelog behind a link, and an Update button. The plugin is installed from a file rather than from the WordPress directory, so until now nothing told a store a release had happened: the store that prompted this was six versions behind and had no way to know.
* Automatic installation stays off unless you turn it on, under **Automatic updates** on the plugin's row. A plugin that files receipts to the tax service should not replace itself on a store without being asked.

= 0.1.12 - 2026-10-01 =
* Fixed: a variation whose own **Name on the fiscal receipt** box is empty now uses the one set on the parent product. A variation's name is the product name plus its attributes, so it is the longest name in a catalog and the likeliest to pass 50 characters — and shortening the parent, which is the obvious thing to try, used to change nothing. Its box now shows the inherited name as a placeholder.
* New: editing **Name on the fiscal receipt** renames the catalog item it was filed under, so the next receipt prints the new name. Previously the name a product was first fiscalised with was the name it kept, and the only way to change it was to rename the item in VCR. Receipts already issued are untouched. A title you have translated in VCR is left alone.
* Fixed: when a name is too long or carries a character a receipt line cannot hold, the message now names the screen the box is actually on. It used to say "the product's VCR panel", which does not exist.

= 0.1.11 - 2026-09-30 =
* New: a product your register has never seen is added to its catalog automatically, as its first receipt is filed. Set one classifier code under **WooCommerce → Settings → VCR** and that is the whole of it. Until now every product had to be entered in VCR by hand first, and an order for anything else was held for manual review after the customer had already paid.
* New: a product no longer needs a SKU. Each one is identified by its WordPress id, which is never reused — so a SKU you rename, or free up by deleting a product, cannot end up naming the wrong goods on a receipt. A SKU you already use in VCR still wins: if your register has an offer under it, that offer is used, with whatever classifier code you gave it.
* New: **Name on the fiscal receipt**, on each product and each variation. A receipt line holds 50 characters and a product name written for a category page often does not fit. The plugin will not shorten one for you — that line is what the buyer reads to recognise what they bought — so this is where you say what it should read instead.
* The settings checklist has a **Catalog** line now, so "a product I add tomorrow would hold its own order" is something you read on the screen rather than discover on an order.
* Shipping and service-fee lines are created the same way, which makes the Shipping SKU and Fee SKU fields optional. A SKU you already set keeps being used.
* `wp vcr check-catalog` no longer reports a failure over products the plugin will create itself. It still lists them, and says that is what will happen.
* Changed: a product whose only catalog item you archived in VCR is no longer filed under it. Archiving an item means you stopped selling it, and until now the receipt went out under it anyway. With a classifier code set, such a product simply gets a new catalog item; without one, the order is held and the checklist says which item to restore.

= 0.1.10 - 2026-09-30 =
* Fixed: if connecting fails, the notice now says why. VCR.AM will not accept a shop whose WordPress admin is served over plain http, and that was the most likely way for the Connect button to fail — but all you were told was "check the error log", which sent you looking for a network problem you did not have. The reason VCR.AM gives is now printed with the error.
* Fixed: the settings screen now warns when the saved department override belongs to a register this store is no longer connected to. It already warned about a stale cashier; the department is the more expensive one to get wrong, because it decides the tax regime printed on the receipt. Connecting to a different register is exactly how this happens.
* Fixed: a "Connected" message could be made to appear on any admin screen by handing an administrator a crafted link, on a store that had never been connected. The message is now only shown where the connection actually finishes.
* Security: secrets no longer travel inside error reports. When a request to VCR.AM failed, the request it carried into your error log or monitoring tool still held the body — which for a connection attempt meant the one-time code and its verifier, and for creating a cashier meant the PIN.

= 0.1.9 - 2026-09-30 =
* New: a **Connect to VCR.AM** button on the settings screen. Press it, sign in, choose which cash register this store files to, and you are connected — there is no key to find, copy or paste. Pasting a key still works for anyone who prefers it or already has one.
* Connecting again replaces the stored key, which is how you move a store to a different register or recover from a key that stopped working. The button says so before you press it.
* If the connection is not approved, or anything fails along the way, the key you already had is left exactly as it was — a store that is filing receipts keeps filing them.

= 0.1.8 - 2026-09-29 =
* New: `wp vcr check-catalog` lists the products this store cannot put on a receipt yet, before an order arrives instead of after one is stuck. It separates a product with no SKU, a SKU with no offer in your VCR catalog, and a SKU whose offer has been archived, because each needs a different fix. It exits with an error code when it finds something, so a host can run it on a schedule.
* An unexplained failure no longer retries for two and a half hours. A problem the plugin recognises — the tax service down, a network timeout — still gets the full six attempts over that window, because those do come back. A failure it cannot classify now gets one retry and then stops, because a bug does not fix itself on the sixth attempt and until it stopped, the order sat unfiscalised with nobody told.
* Requests now say which plugin and which platform sent them. Support could previously see only that "some version" of the plugin called; a stuck receipt can now be traced to a plugin, WordPress, WooCommerce and PHP version without asking you for any of them.
* The empty-cashier notice no longer says only the register's owner can add the first cashier. Accountant and developer accounts have been able to do it since the last release, and for a one-person shop simply opening the register's desk once is enough.

= 0.1.7 - 2026-09-29 =
* The VCR settings screen now opens with a checklist of what is and is not ready, instead of a form you have to already understand. It names the register your API key belongs to — the business, the TIN, the register number — and says plainly whether receipts from it are real or test.
* When the cashier list comes up empty, the screen says why. Previously it said "check your API key permissions" for every possible cause, including the most common one: a working key on a register that simply has no cashier yet. It now tells apart an unreachable server, a rejected key, a register that never finished activation with the tax service, and a register with nothing on it — each with the one next step that applies.
* The "Test mode" checkbox is gone. It wrote a setting nothing in the plugin ever read, so ticking it changed nothing while suggesting your receipts had become test receipts. Whether a register is a sandbox is the register's own property, and the checklist reports it.
* Base URL and Override department moved to an Advanced tab. For almost every store the correct value of both is "empty", and the department override silently replaces the tax regime on every line of every receipt — not something to meet on your first visit.
* If your store charges for delivery and has no Shipping SKU set, the checklist warns you now rather than letting you find out when an order is held.
* "Test connection" now answers with which register answered, whether it is a sandbox, and how many cashiers it has, instead of just a count.
* WooCommerce > Status and `wp vcr status` report the register they are actually talking to, in place of the old "Test mode" line.

= 0.1.6 - 2026-09-29 =
* Fixes a critical error that hit the moment you saved your API key, on hosting where PHP is built without the libsodium extension. WordPress substitutes its own pure-PHP version of libsodium on those servers, and the plugin was calling the one function that version refuses to perform. The key was stored, but the VCR settings tab and WooCommerce > Status stayed broken on every later visit. Nothing needs re-entering after the update — the stored key is intact and readable again.
* That bug was one of a family, so the rest of the family went with it. The settings screen is shared with every other plugin on your store, and a neighbour that misbehaves can no longer take the page down through us: the VCR tab, the receipt link in customer emails, and the connection test all survive arguments they did not expect.
* Your Base URL is no longer cleared by a save that did not include that field. Stores on a staging or self-hosted VCR endpoint were the ones at risk.
* A server the plugin genuinely cannot run on — no libsodium at all, or PHP older than 8.3 — now shows an explanatory notice in the admin and stops there, instead of taking the whole site down with it.
* WooCommerce > Status gained two lines support asks for first: which libsodium this server has, and whether the server can make outbound HTTPS calls at all. A store that cannot reach VCR used to look like an API key problem.
* Installing the wrong download now says so. GitHub's "Download ZIP" button gives you the source code, which cannot run as a plugin; the notice now names the release file to download instead of asking for Composer.

= 0.1.5 - 2026-09-27 =
* Duplicate receipts: every sale and every refund now goes out with an idempotency key tied to that order. If a request times out or the plugin retries for any other reason, VCR answers with the receipt from the first attempt instead of registering a second one. A fiscal receipt cannot be deleted once issued, only refunded, which is why this is the headline.
* Where that key tells VCR the same order is already being registered right now, the plugin waits and tries again shortly, and then picks up the first attempt's receipt. It does not treat it as a failure needing your attention.
* If an order changes between a failed attempt and a retry, the order note now explains that and points at the "Fiscalize now" button, rather than quoting an API message written for developers.
* The bundled VCR library no longer ships its own test suite and lint config inside the plugin: 55 files, 53 KB. Net of everything above, this release is about 49 KB smaller than 0.1.4.

= 0.1.4 - 2026-09-26 =
* Security: the HTTP library the plugin bundles to talk to VCR (Guzzle) was a year out of date. The copy inside 0.1.3 and every earlier release carried thirteen published advisories, one of them rated high, in how it canonicalises hosts and handles redirects. This release ships the fixed version. Anyone on 0.1.3 or earlier should update.
* Tested against WordPress 7.1 and WooCommerce 11.1, on both of WooCommerce's order storage modes.
* The release build now refuses to publish if any bundled library has a known advisory against it, which is what should have caught the above before it shipped.

= 0.1.3 - 2026-09-26 =
* Fixed: the plugin published a set of shared PHP interfaces (the PSR logging and HTTP contracts) into the global namespace instead of keeping them to itself. Nothing in this plugin misbehaved because of it, but on a site where another plugin needs a different version of those same interfaces, whichever loaded first won and the other one could fatal-error. Everything the plugin bundles is now namespaced to the plugin, so it cannot affect a neighbour. Anyone on 0.1.2 or earlier should update.
* The automated suite now installs the finished ZIP and drives it against both of WooCommerce's order storage modes, including cash on delivery, so the two defects fixed in 0.1.1 and 0.1.2 cannot return unnoticed.

= 0.1.2 - 2026-09-25 =
* Fixed: refunding a foreign-currency order never worked. The plugin looked the exchange rate up itself and called a Central Bank of Armenia method that does not exist, so every non-AMD refund was held for manual registration. The rate now comes from VCR - the same service that already converted the sale - so one rule governs both halves of the transaction and a refund cannot drift from the receipt it reverses.
* Your store no longer needs to reach api.cba.am. Refunds talk only to VCR, which the plugin contacts anyway.

= 0.1.1 - 2026-09-25 =
* Fixed: 0.1.0 could not contact the fiscalization service at all. The release ZIP was built with an autoloader that omitted the PSR HTTP contracts, so every sale failed with "Interface Psr\Http\Client\ClientInterface not found". Anyone on 0.1.0 must update.
* An order whose total was reduced by a negative fee line - how cart discount, loyalty and gift-card extensions apply a discount - is now held for manual registration instead of being reported for more money than the customer paid.
* The build now installs the finished ZIP and makes a request with it before it can be published.

= 0.1.0 - 2026-09-25 =
* First public release.
* Fiscalizes paid WooCommerce orders through the VCR.AM gateway to the State Revenue Committee, asynchronously via Action Scheduler with automatic retries.
* Cash on delivery: choose whether the receipt is issued when the order is placed or when you mark it Completed.
* Full refunds are reversed at the tax authority automatically; partial refunds are flagged for manual registration.
* Multi-currency orders (USD/EUR/RUB) are converted server-side at the Central Bank of Armenia rate.
* Customer receipt link on the thank-you page, in transactional emails and in order details.
* HPOS and Cart/Checkout Blocks compatible. Credentials encrypted at rest with libsodium.
* Not yet exercised against the live State Revenue Committee service — the automated suites run against a mock.
