# zenX Forum Pro

Paid installer upgrades for **zenX Floorum** — a separate module, so the
basic Floorum (installer finder, job classifieds, forum) stays free.
Pro adds what installers pay for:

- **Featured Listing** — profile pinned above basic listings in Find an
  Installer and marked Featured.
- **Lead Alerts** — private message + email the moment a new open job
  matches the installer's trades and is within their radius.
- **Verified Badge** — store-verified badge after the store checks
  license/insurance details.
- **Pro Bundle** — all three.

## Plans, products, and checkout
Default plans are seeded once (Featured $29/30d, Lead Alerts $19/30d,
Verified $49/365d, Pro Bundle $59/30d) and are fully editable in
**Admin > Tools > zenX Forum Pro** (title, price, days, perks, radius,
on/off). Click **Create/link plan products for checkout** to create a
normal virtual Zen Cart product per plan (model `ZENX-PRO-<CODE>`, in a
configurable category, default "Floorum Pro") so installers buy Pro
through ordinary store checkout with the same account as their profile.

Paid orders (configurable order statuses, stock Processing/Delivered)
containing a plan product are reconciled into subscriptions
automatically — the scan runs on Floorum/Pro page loads and in the Pro
admin, so activation lands without core edits. Buying again extends
expiry. Orders from customers with no installer profile wait for manual
activation.

## Manual activation
Admin > Tools > zenX Forum Pro > Manual activation grants/extends any
plan for any profile (comp, cash in store, phone sale) with days,
amount, and notes. Subscriptions can be cancelled/reactivated; expiry
is automatic. Featured/verified profile flags sync from active
subscriptions (profiles with no Pro history keep their manual flags).

## Storefront
`index.php?main_page=forum_pro` — plan cards with buy links, the
logged-in installer's Pro status/expiry, how activation works, and
currently featured installers. A "Go Pro" link is added inside the
Floorum nav only — never to the store header/catalog navigation. The
plan-products category is kept disabled (hidden) for the same reason;
plan products remain buyable from the Go Pro page.

## Install
Requires the free **zenX Floorum** (ZenxFloorum) plugin. Copy
`ZenxForumPro` into `zc_plugins/` (so the plugin lives at
`zc_plugins/ZenxForumPro/v1.0.2/`), then Admin > Modules > Plugin
Manager > Install. Then Tools > zenX Forum Pro > Create/link plan
products, and set your prices.

## Upgrade
Replace the version folder and run Plugin Manager upgrade. Plans,
subscriptions, lead-alert history, and settings are preserved (schema
is created only if missing).

## Uninstall
Plugin Manager > Uninstall removes the admin menu entry and settings.
Pro tables and any plan products already created in the catalog are
**kept** so a reinstall does not wipe paid subscriptions; disable or
delete the `ZENX-PRO-*` products in Catalog if you stop selling Pro.

### Purge (delete all Forum Pro data)
```sql
DROP TABLE IF EXISTS zenx_forum_pro_plans,
  zenx_forum_pro_subscriptions, zenx_forum_pro_lead_alerts;
```
(Use your DB_PREFIX if your store has one.) Then delete
`zc_plugins/ZenxForumPro` and the `ZENX-PRO-*` catalog products/category
if created.

## External services
None. No external calls, no tracking, no phone-home. Lead-alert email
uses your store's own mail settings; distances use zenX Floorum's
built-in ZIP table.

## Data retention
Plans, subscriptions (profile, plan, dates, source, order id, amount,
notes), and lead-alert log rows are stored in the `zenx_forum_pro_*`
tables until purged above. Customer exact addresses are never copied
into Pro tables.

## License
GPL-2.0.

## v1.0.2 (2026-12-21)

admin layout cleanup — How It Works help, sticky save bar and unsaved-changes warning on settings and plan forms. Layout only — no settings, data or behavior changes.

## v1.0.3 (2026-12-23)

Compatibility widened to Zen Cart 2.0.0-2.2.3 (PHP 8.0+). Installer configuration key writes/deletes now fall back to direct DB writes on 2.0.0; still requires zenX Floorum. No settings or data changes; upgrade via Plugin Manager as usual and delete the old version folder afterwards.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
