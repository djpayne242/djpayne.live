# djpayne.live — DJ Payne Live theme + plugin

The new **djpayne.live**: a modern black/white/red **theme** plus a **plugin** for packages, online booking, instant invoices, credit-card payment through WooCommerce, and the front-end admin page.

## 1.13.0 (plugin) + 1.11.0 (theme) — Speed, double bookings, banks per invoice, customer account
- **⚡ Speed** (DJ Admin → Speed): built-in page cache for visitors (or one click to install the free LiteSpeed Cache plugin), WooCommerce files only on shop pages, no unused block/emoji/jQuery Migrate files, WebP photos (theme photos converted, ~40% smaller), lazy images, only the first hero slide loads up front, database clean-up and a live speed test. Cached pages still pass the security firewall and headers.
- **Double bookings:** customers can't book a time that overlaps another booking (form explains, times only). In DJ Admin you're asked first and can **accept a double booking** — it's saved, shows on the calendar, gets a ⚠ Double booking tag and filter, and a **VIP special-attention email** goes to you.
- **Banks on each invoice:** tick which bank accounts show on an invoice, add another bank just for that invoice (or save it for next time). **ABSOLUTELY NO CHEQUES** shows in bold red under the bank details on the invoice, PDF and emails (editable in Settings). DJ Admin warns when no bank details are saved.
- **Customer account:** new **Invoices** tab (view, pay, ⬇ PDF), clickable summary boxes, and WooCommerce's My account pages (Orders, Downloads, Addresses, Account details, Payment methods) now open the matching part of the customer's DJ Payne account instead of empty shop pages.

## 1.12.1 — End date, event name, Change prices
- **End date + end time** on invoices: events can run past midnight (11:00 PM → 2:00 AM) or over several days. The end date fills in automatically when the end time is earlier than the start; hours are worked out from the real start and end. Shown on the invoice, emails, DJ Admin, customer accounts and the calendar.
- **Event name** (optional) — shown as a big heading at the top of the invoice, in emails and in DJ Admin.
- **✏️ Change prices** button on every booking (admins) opens the invoice straight at the price boxes, so you change the price itself instead of adding a discount.

## 1.12.0 — Invoice for others + edit prices
- **Invoice for others (admins only):** DJ Admin → Settings → Invoice for others. Save people or businesses with their name, logo, contact details, own invoice number prefix, bank accounts, terms and thank-you note. In **+ New invoice**, choose them under **Invoice from**.
- Those invoices, emails, texts and receipt messages show only their details — none of yours. The email sender name and Reply-To are theirs. Card payment is off unless you allow it (card money would go to your WooCommerce).
- They are hidden from DJs / hosts, never added to customer accounts, kept off your public calendar and out of your dashboard totals. Bookings has a 📄 For others filter.
- **Edit prices (admins):** tick any package, service or add-on in the invoice builder and type your own price (packages also have an extra-hour rate). Blank = price list; "Use list price" resets it. Only admins can set prices — the public booking form ignores any price sent to it.

## 1.11.0 — Bank transfers, receipts and Pay
- **Bank details on every invoice** with a balance due (and in invoice emails), with Copy buttons. Bank numbers are not stored in the code — enter them in DJ Admin → Settings → Bank transfer details.
- **Customers upload their transfer receipt** on the invoice — JPG, PNG, WebP, HEIC or PDF up to 10 MB. Files are checked to be real photos/PDFs, saved with private random names in a locked folder, and only staff can open them. You get an email alert.
- **DJ Admin → Bookings:** "🧾 N payment receipts to check" notice, a 🧾 Receipts filter, a **Pay** button on every booking with a balance, and a receipts card with the photo/PDF, **Pay with this receipt** and **Not accepted** (optional email to the customer).
- **Pay pop-up:** Bank transfer · Cheque · Cash · Other, amount (full balance / deposit / receipt amount), which account, transfer ref or cheque number, date received and a note.
- Card payment buttons only show once a WooCommerce card gateway is switched on.

## 1.10.0 — Booking calendar
- New **Booking calendar** section right under Packages on the home page (also a shortcode `[djp_calendar]`, an Elementor widget and a Customizer section).
- Green = open, yellow = held by an invoice that isn't paid yet, red = booked (deposit or paid) or a day you blocked. Guests only see times, never names, venues or prices.
- Tap a date to see its time slots; open dates have a **Book this date** button that opens the booking form with that date filled in.

## Downloads (latest release)
| File | What it is | Where to upload |
|---|---|---|
| [`djpayne-live-theme-<version>.zip`](https://github.com/djpayne242/djpayne.live/releases/latest) | **Theme** — the website design (home with your banner photo, services, about, FAQ, contact, book pages, Day/Night/Auto switch) | **Appearance → Themes → Add New → Upload Theme** |
| [`djpayne-live-plugin-<version>.zip`](https://github.com/djpayne242/djpayne.live/releases/latest) | **Plugin** — packages & services, booking form, invoices, card payments, `/dj-admin/`, FAQ, Preview / Go live | **Plugins → Add New → Upload Plugin** |

Both carry the same version number and are published together in every [release](https://github.com/djpayne242/djpayne.live/releases).

Each release has **djpayne-live-plugin-<version>.zip** and **djpayne-live-theme-<version>.zip** — the number in the name is that part's version, and it's what WordPress updates to. (Releases up to 1.8.x also carry `djpayne-live.zip` / `djpayne-live-theme.zip` copies so older installs can still update — you can ignore those.)

## Install
1. **Back up the site.** If you installed the older separate *DJ Payne Bookings & Invoices* plugin or the theme from the old DJPayneLive repo, deactivate and delete them first.
2. Upload and **activate the plugin** (`djpayne-live-plugin-<version>.zip`). If an older DJ Payne Live is installed, choose **Replace current with uploaded**.
3. Upload the **theme** (`djpayne-live-theme-<version>.zip`) — you don't need to activate it yet.
4. The site starts in **Preview mode**: you (logged-in admin) and anyone with your private preview link see the new design; visitors still see the current site.
5. **DJ Bookings → Website design** → copy the preview link, or click **Go live** when you're happy. Switch back to your old theme any time.

> **Booking hours (1.4.0):** customers pick hours on each package (starting at the hours included) and on each hourly service (starting at its minimum) with − / + buttons; prices update live and the invoice matches.

> **Upgrading from 1.2.0 or older** (the all-in-one version that carried the design inside the plugin): after the plugin updates, your site safely goes back to its previous theme and shows a notice — upload the theme ZIP, then click **Go live** again.

## Updates — one click
From 1.3.0 on, the plugin and the theme check this repository and **install new releases automatically** (WordPress auto-updates are switched on for both; switch them off on the Plugins / Themes screens if you prefer). To update straight away: **Dashboard → Updates → Check again → update**. WordPress checks about twice a day.

## Edit the website — Customizer & Elementor (theme 1.8.0)

**Appearance → Customize → DJ Payne Live** has one section for every part of the site: Contact details & social, Hero slider (up to 4 slides, each with its own photo, photo focus, headline, text and buttons), Category ticker, The Dj Payne experience, Packages, Services & add-ons, How booking works, Why choose us, The team, Looking for my mix CDs?, Photo strip, Visit or call, Let's make it unforgettable and Footer. Put `*stars*` around words in a headline to make them red.

**Elementor** (free version is enough): the theme adds a **DJ Payne Live** widget group with a widget for each of those sections, plus page banner, booking form, FAQ, about story, values, contact form and map.

- **Appearance → Elementor pages → Build my pages with Elementor** rebuilds Home, Services, About, Contact, FAQ and Book with the widgets, and creates an Elementor footer template. The pages look the same afterwards. **Undo** puts the theme layouts back.
- Each widget has **Content: From Appearance → Customize (shared)** or **Custom for this widget**. Shared widgets update when you change the Customizer.
- Footer: Customize → DJ Payne Live → Footer → *Elementor footer template* (0 = built-in footer).
- Without Elementor, the theme shows the same sections using the Customizer settings.

## Log in / log out menu (1.5.0)
The header has a **Log in** button (top right, next to Book now; also in the phone menu). Once logged in it becomes the person's initial with a menu:
- **Customers:** My dashboard · My bookings & invoices · My details · Book a DJ · Log out
- **Admins and DJs:** DJ Admin · My account · Book a DJ · Log out (admins also get WordPress dashboard)

## SSL & security, SEO, emails & texts, hosts (1.9.1)

DJ Admin → **Settings** now has four parts (indented under Settings in the left menu): General & widgets, **SSL & security**, **Emails & texts** and **SEO**.

- **SSL & security**
  - Security check with a score, plus SSL status (issuer, expiry date, days left; your host's free Let's Encrypt certificate renews by itself). You get an email 14 days before expiry.
  - Always use HTTPS, HSTS, insecure-link fix, browser security headers.
  - Firewall for SQL and script injection, folder tricks and secret-file probes; blocks hacking tools.
  - Hides usernames (public user list, ?author=) and software versions. XML-RPC, the code editor and blog comments are switched off.
  - Login lockout (customer and WordPress logins), plus optional lockout emails.
  - Spam filter for the booking, contact and sign-up forms: links, blocked words, robot speed and throwaway emails.
  - Blocked IP list, and a security log with Block / Unblock buttons.
- **SEO:** Google title and description for the home page and every page, with a live Google preview; share image for Facebook / WhatsApp / X; Google business info (EntertainmentBusiness: address, phone, hours, prices from your packages, socials); FAQ rich results; sitemap and robots.txt; Google Search Console, Bing and Google Analytics (GA4). Turns itself off if Yoast, Rank Math, AIOSEO or SEOPress is active.
- **Emails & texts:** edit the invoice email, payment receipt, your booking alert, and the Text / WhatsApp invoice and reminder messages, with tap-to-insert fields and live previews. Set the sender name and address, and send a test email. Emails need an SMTP plugin (e.g. FluentSMTP) on most hosts.
- **Send invoice:** every booking has Email, Text, WhatsApp, Share and Download PDF; each send is noted in the booking history. The invoice page has Share, WhatsApp, Text, Email and Download PDF for customers.
- **Delete invoices** (DJ Admin and customer dashboard): allowed when there is **no payment** (unpaid or cancelled) or when it is **paid in full**. Part-paid invoices (deposit) can't be deleted until paid in full. A customer deleting an unpaid invoice cancels it (you get an alert and it stays in DJ Admin); deleting a paid invoice only removes it from their list.
- **Add a service** to any invoice that isn't fully paid (unpaid or deposit paid): customers use “Add a service, extras or hours” on their dashboard; admins use “＋ Add a service” on the booking.
- **Team:** Add a DJ or **Add a host**. Hosts have the same DJ Admin access as DJs and show with a 🎤 Host label.

## DJ Admin menu & Settings (1.9.0)

- **Menu position:** the DJ Admin menu now sits on the **left side** on computers. Switch it to the **top** with the button at the bottom of the menu, or in Settings → Main settings (remembered per user). On phones it's always along the top.
- **Settings** tab (owner only):
  - **Main settings:** menu position, **Open WordPress dashboard** (the WordPress link lives here now), Customizer and Elementor pages, and contact details & social links.
  - **Website widgets A–Z:** every website section — About story, Booking form, Category ticker, Contact details & form, FAQ, Footer, Hero slider, How booking works, Let's make it unforgettable, Looking for my mix CDs?, Map, Packages, Page banner (one per inner page), Photo strip, Services & add-ons, The Dj Payne experience, The team, Values, Visit or call, Why choose us.
  - Each widget has **Content** (text, photos with upload, buttons, lists you can add to, remove and reorder) and **Advanced** (show/hide, hide on phones or computers, section ID, CSS class, space above/below, background, text and accent colours, custom CSS). **Reset to original** puts a widget back.
- These are the same settings as Appearance → Customize → DJ Payne Live and the Elementor widgets set to "From Appearance → Customize (shared)". Advanced settings apply everywhere the widget is used. Needs theme 1.9.0 or newer.

## Invoices in DJ Admin (1.8.2)

In **djpayne.live/dj-admin/** click **+ New invoice**: pick an existing customer or type a new one, add the event details, tick packages, services and add-ons (set hours or quantities), add custom lines, discounts, VAT and the deposit %. The total updates as you go. Then **Create & take card payment**, **Create & email to client** or **Create only**. Open any booking to **Edit invoice** or **Email to client**. No need to go into WordPress.

## Customer accounts — djpayne.live/account/
- Customers **create an account to book** (switch this off in DJ Admin → Booking form if you want guest bookings). On step 3 of the booking form they just add a password — or tap **I have an account** to log in without losing their choices.
- They can also sign up or log in on **/account/** (with **Forgot password?**).
- **Customer dashboard:** upcoming events, balance due, paid to date; every booking with its invoice and **Pay deposit / Pay balance** buttons (secure card payment); a payments list; and **My details** (name, email, phone, password).
- **Layout (1.7.x):** a big **Your next event** card at the top (countdown, date, venue, what's booked, amount owed with **Secure my date / Pay in full**); totals (Coming up · Amount owed · Paid so far); **Coming up** events first, **Past & cancelled** folded underneath. Friendlier wording throughout (e.g. Payment needed · Date secured · All paid). On phones each card shows the money and pay button first, with the extras under a **Manage booking** menu. Requests answered more than a week ago fold into "Earlier requests".
- **Self-service on each booking (1.6.0):**
  - **Add-ons & hours** — add services/add-ons or more hours (package, MC, booth…); live price check, invoice updates instantly, you get an email.
  - **Request a change** — new date/time and/or a message. You approve or decline in DJ Admin → Bookings (approving updates the booking); the customer gets your reply by email and on their dashboard.
  - **Cancel booking…** — shows your terms first, then sends a cancel request with a reason; you approve (booking cancelled) or decline.
  - **Song requests** — must play, don't play, special moments; editable until the event day; shown in the booking in DJ Admin.
- **Your controls** (DJ Admin → Booking form → *Customer dashboard*): switch each of the above on/off, show/hide payment history, and **Close online changes** X days before the event (default 7) — after that customers see a "call us" note (song requests stay open).
- Customers never see the WordPress back end; DJs are sent to DJ Admin.
- Old bookings made without an account join the customer's account when they open that invoice link while logged in with the same email.

## Front-end admin — djpayne.live/dj-admin/
Log in, then open **/dj-admin/** (or use **DJ Admin** in the account menu). Works on phone and computer.
- **Bookings** — every booking (Upcoming, **Requests**, Balance due, Paid, Past, Cancelled, search). Customer change/cancel requests appear in the booking with **Approve / Decline** and an optional reply; song requests show there too. Open one for client & event details, the invoice, payments and history; **record a cash/bank payment**, copy the invoice link, edit, cancel or restore.
- **Customers** — everyone with an account or a booking: contact details, bookings, paid and owed; send a password-reset email.
- **Team** *(admins only)* — add a DJ by name and email (they're emailed a link to set a password) or remove their access. **DJs** see only Bookings and Customers; **admins** see everything below too.
- **Products & packages** — add, edit, duplicate, delete, hide/show, reorder; prices, hours, extra-hour rates, quantities, photos, descriptions, "what's included".
- **Categories** — main categories and subcategories; the booking form and Services page follow this order.
- **Booking form** — fields to ask, event types, intro message, deposit %, new-client discount, tax, bookings per day, minimum notice, blocked dates, terms, business details.
- **FAQ page** — add, edit, reorder and delete questions (shown on `/faq/` and the first 6 on Services).

## Before going live
- **WooCommerce → Settings → Payments**: enable a card gateway that works in The Bahamas.
- Install an SMTP plugin (e.g. WP Mail SMTP) so invoice emails reach inboxes.
- Check prices in `/dj-admin/` → Products & packages.
- Phone, hours, social links and hero text: **Appearance → Customize → DJ Payne Live** (with the theme live).

## Repository layout
- `djpayne-live/` — plugin source
- `theme/djpayne-live/` — theme source
- `dist/` — the two ZIPs

## Shortcodes (plugin)
`[djp_booking]` · `[djp_packages]` · `[djp_services kind="service,addon" limit="8"]` · `[djp_faq]`
