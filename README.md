# Glut Sauna & Kaltbad

Portfolio demo 3: a membership and class booking site for a fictional wood-fired sauna and cold plunge house in Hamburg-Altona. A custom theme with scroll effects, and a custom plugin (`plugins/glut-classes`) for the timetable, bookings, waitlist, credits and memberships, sold through WooCommerce.

## Run it

Needs Docker and a POSIX shell (Git Bash works on Windows).

```
cp .env.example .env        # set the passwords
sh scripts/setup.sh         # build, install WordPress, plugins, theme and sample content
```

| What | Where |
| --- | --- |
| Site | http://localhost:8097 |
| Admin | http://localhost:8097/wp-admin (user and password from `.env`) |
| Mailpit (every email the site sends) | http://localhost:8098 |

`setup.sh` can be run again; every step is idempotent. `sh scripts/wp.sh <command>` runs WP-CLI in the stack, `sh scripts/test.sh` runs the plugin tests, `node scripts/shots.mjs` takes the screenshots in `docs/shots/`.

The stack: MariaDB 11, WordPress on PHP 8.3 with Apache, Mailpit for mail, a `cron` container that runs due WP-Cron events every minute (page-load cron is off), and a WP-CLI container for setup.

## Pages

Home, Timetable, Passes, Your bookings (member area), Visit (FAQ), one page per class, Picture credits, Privacy, and the WooCommerce cart, checkout and account pages.

## Booking and payments

Members buy a pass (credit pack or a 30-day month), then book sessions on the timetable. A full session has a waitlist; when someone cancels, the first person on the list is booked and emailed. Cancelling up to six hours before the start returns the credit. Details in [the plugin README](plugins/glut-classes/README.md).

- **Pay at the front desk** (WooCommerce Cash on delivery, renamed) is on, so the whole flow works offline. Credits are granted when the order is placed (status processing).
- **Stripe** is installed and set up in test mode but switched off, because it has no keys yet (enabled with empty keys it puts red notices on every admin screen). Add test keys under WooCommerce, Settings, Payments, Stripe, then enable it.
- **PayPal Payments** is installed and off; connect a sandbox account to turn it on.
- **Renewals are manual.** A month pass never charges again by itself: five days before it ends the member gets an email with a one-step renew link. Automatic renewal would need WooCommerce Subscriptions (paid) or Stripe Billing, and a decision about consent and failed payments; the plugin has a filter for the renewal product.

## Security, speed, SEO

- Limit Login Attempts Reloaded, `DISALLOW_FILE_EDIT`, XML-RPC off, user enumeration blocked, security headers (CSP frame-ancestors, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy, HSTS over HTTPS), no PHP execution in uploads, `wp-config.php`, `debug.log` and the plugin tests denied by Apache.
- Cache Enabler page cache (timetable, member area, cart, checkout and account excluded), WebP images, self-hosted fonts with preload, emoji and unused WooCommerce assets removed outside the shop pages, Apache compression and long cache headers.
- Titles and meta descriptions, Open Graph, `HealthClub` and `Event` structured data, noindex on cart, checkout, account and member pages, sitemap without product pages.
- `WP_DEBUG` is on and logs to `wp-content/debug.log`; the log stays empty through the booking flows.

## Theme

`theme/glut`, a classic theme. GSAP 3, ScrollTrigger and Lenis are vendored in `assets/vendor`. Motion runs only when the visitor allows it (`prefers-reduced-motion` turns it all off) and every section is complete without it. The design study of the reference site is in `docs/reference-notes.md`.

## Sample content to confirm with the client

All invented for the demo: the business name, address (Grosse Elbstrasse 212), email, opening hours, the four hosts (Ines Hartwig, Joost de Vries, Frieda Lamm, Malte Sörensen), the five classes and their lengths, places and credit costs, the 22 weekly slots, the prices (single €24, five €110, ten €200, month €95), the three rooms and all page copy. There are no reviews, customer numbers or press mentions.

## Pictures

Ten photographs from Wikimedia Commons, each under a licence that allows commercial use, credited on the Picture credits page (`media-src/credits.json` holds author, licence and source). They show saunas, stoves and the Elbe, not this (fictional) business. `node scripts/fetch-media.mjs` downloads them again.
