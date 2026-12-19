# djpayne.live — DJ Payne Live (all-in-one WordPress plugin)

One plugin with the complete new **djpayne.live**: the modern black/white/red design, online booking for packages and services, instant invoices, and credit-card payment through WooCommerce.

**Download:** [`dist/djpayne-live.zip`](dist/djpayne-live.zip) (or the latest Release).

## Install and preview safely
1. WordPress admin → **Plugins → Add New → Upload Plugin** → choose `djpayne-live.zip` → **Install** → **Activate**.
2. The plugin starts in **Preview mode**:
   - **You** (logged-in admin) see the new design when you visit the site, with a small red "PREVIEW" badge.
   - **Your visitors still see the current site** — nothing changes for them.
3. Go to **DJ Bookings → Website design** to:
   - copy your **private preview link** (open it on your phone or send it to someone — no login needed; works for 14 days on that device; add `?djl_preview=off` to stop),
   - click **Go live** when you're happy (your current theme is remembered), or
   - switch back to **Off / Preview** at any time — your old theme comes straight back.
4. Deactivating the plugin always restores your previous theme.

> Using LiteSpeed Cache: preview pages are never cached, and the cache is purged automatically when you go live or switch back.

## Front-end admin — djpayne.live/dj-admin/
Log in as an admin, then open **/dj-admin/** (or click **🎛 DJ Admin** in the top bar). Works on phone and computer.
- **Products & packages** — add, edit, duplicate, delete, hide/show, reorder; change prices, hours, extra-hour rates, quantities, photos (upload from your phone), descriptions and "what's included" lists. Live preview of what customers will see.
- **Categories** — main categories and subcategories (e.g. Lighting › Uplighting). The booking form and Services page are grouped in this order.
- **Booking form** — which fields to ask (guests, venue/address, notes), event types, intro message, deposit %, new-client discount, tax, bookings per day, minimum notice, blocked dates, terms, business details.
- **FAQ page** — add, edit, reorder and delete questions. Shown on **/faq/** (created automatically) and the first 6 on the Services page.

## Updates
Every change is published here as a new **Release** with `djpayne-live.zip`.
From version **1.2.0** the plugin updates itself from this repository: WordPress shows **"Update available"** under Plugins (click **update now**), or use **Check for updates** on the plugin row.
If your site is on 1.1.0 or older, upload 1.2.0 once (Plugins → Add New → Upload Plugin → Replace current); after that updates are one click.

## What's inside
- **Design** (bundled theme, shown in Preview/Live): Home with your hero photo, Services & Packages, About & team, Book, Contact — bold hip-hop headlines, works on phones and tablets. Old `/request-quote/` and `/pricing/` links redirect to the new pages.
- **Online booking** at `/book/` (created automatically): choose a package or build your own → event date/times/venue → details → **invoice created instantly** and emailed → **pay 50% deposit or in full by card**, balance later from the same link.
- **DJ dashboard** (**DJ Bookings**): bookings & invoices, outstanding balance, **New invoice on the spot** (take card payment right away, email it, or share the link), record cash/transfer payments, edit **Packages & Services** prices, and **Settings** (deposit %, 25% new-client discount, VAT, blocked dates, bookings per day).

## Before going live
- **WooCommerce → Settings → Payments**: enable a card gateway that works in The Bahamas (e.g. PayPal Payments or your bank's gateway). Invoices are paid on WooCommerce's secure pay page.
- Install an SMTP plugin (e.g. WP Mail SMTP) so invoice emails reach inboxes.
- Review starter prices in **Packages & Services** (MC/Host, Low Fog, Uplighting, Party Lighting, Bistro Lights, Staging and the three packages are starting values).
- Phone, hours, social links and hero text: **Appearance → Customize → DJ Payne Live** (while live).

## Shortcodes
`[djp_booking]` booking form · `[djp_packages]` package cards · `[djp_services kind="service,addon" limit="8"]` service cards

## Tested
Local WordPress + WooCommerce (test card gateway): Preview for admins and via private link, visitors unaffected, Go live, Off and deactivation restore the old theme, booking → invoice → deposit + balance card payments, on-the-spot admin invoices, block and classic themes, 390–1440 px layouts.
