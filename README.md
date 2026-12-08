# Glut Sauna & Kaltbad

Wood-fired sauna and Elbe cold plunge in Hamburg-Altona.

[![Glut walkthrough: hero, round scene, booking and the member area](docs/demo/glut-demo.gif)](docs/demo/glut-demo.mp4)

[Watch the full walkthrough (MP4, 2 minutes, 1080p)](docs/demo/glut-demo.mp4)

A membership and class booking site for a small sauna house, built on WordPress around a custom plugin, **Glut Classes**. The plugin runs the whole booking side: a weekly timetable that fills itself, bookings with live places, a waitlist that books and charges the next person the moment someone cancels, credit packs and a month pass sold through WooCommerce, a member area, front desk tools for the owner, branded emails and a REST API, covered by 56 PHPUnit tests. A custom theme wraps it in a slow, type-led scroll story inspired by Casa Momo: a giant GLUT wordmark that hands over to the header, a pinned "one round" scene and colour chapters that the header follows.

## Features

### Booking plugin

- Weekly slots (day, time, class, host, room, places) turn into dated sessions for the next 21 days; a daily cron keeps the horizon filled and never rewrites sessions that exist.
- Booking locks the session row inside a transaction (`SELECT ... FOR UPDATE`), so two people cannot take the last place.
- A full session offers a free waitlist. When a place frees up, the first person who can pay is booked, charged and emailed in the same transaction; people without credits are skipped and told.
- Free cancellation until six hours before the start (a setting). Later cancels release the place to the waitlist but keep the credit.
- Every credit change is a ledger row (purchase, booking, refund, desk top-up, staff adjustment, revoke), so the balance always adds up and each line names its session.
- Credit packs and a 30-day month pass are WooCommerce products with two extra fields. Credits arrive when the order is placed; a refunded or cancelled order frees the place it booked before taking the credits back.
- First-timers press Book, pay for that one session at checkout (which creates their account) and are booked when the order is placed.
- Month passes never charge again by themselves: five days before the end the member gets a one-step renewal link.
- REST API (`glut/v1`) for sessions, booking, cancelling and the member's account, with nonces, ownership checks and the same 404 for someone else's booking as for a missing one.
- WP-CLI commands for generating sessions, reminders and renewal notices. Full details in the [plugin README](plugins/glut-classes/README.md).

### Member experience

- Timetable with day tabs, live places, the price on every Book button and an English gloss for each German room name. Booking and cancelling update the row and the balance in place, without a reload.
- Each class page carries its own timetable, what to bring and who hosts it.
- Member area with the credit balance, the month pass, upcoming bookings and the credit history.
- Inline cancel: the first press spells out what happens to the credit and offers "Keep it", the second press cancels. Announced in a live region, no browser `confirm()`.
- Checkout trimmed to what a virtual pass needs, paid at the front desk (WooCommerce Cash on delivery, renamed). Stripe and PayPal are installed and wait for keys.
- Booked, waitlist, moved up, cancelled, session cancelled, reminder and renewal emails in the Glut look, with a details block and a button. WooCommerce order emails use the same frame.
- Branded login page, and a 404 with four ways back in.

### Owner admin

- "Today at Glut" on the dashboard: today's sessions, places taken, the waitlist and the one running now.
- Sessions grouped by day with today marked. Each session opens its roster: attendance (attended or no show), cancel one booking with or without a refund, or cancel the whole session (everyone refunded and emailed).
- Walk-in desk on the roster: book someone by email, a new email makes an account, and "paid at the desk" tops up only the credits that are missing.
- Change places or the host for one session only; extra places promote the waitlist in order.
- Members screen with balances, pass end dates, open bookings, attended and no-show counts, and a form to add or remove credits with a reason.
- A **Front desk** role with access to the class screens, for staff who should not see the rest of the admin settings.

### Motion and UX

- Lenis smooth scrolling with GSAP ScrollTrigger, only on fine pointers. Touch devices keep native scrolling.
- The GLUT wordmark rises in on load from its CSS start pose (no snap on first paint), then hands over to the header as you scroll.
- The header takes the colour of the section under it, set before first paint so a reload mid-page never flashes the wrong colour.
- Word-by-word headline reveal, a pinned "one round, forty minutes" scene (12, 1 and 20 minutes) with photographs flying out of the sauna door, three temperature panels (90°, 4°, 21°) and a footer marquee that pauses when it leaves the screen or the tab is hidden.
- `prefers-reduced-motion` turns every effect, transition and animation off; each section is complete without them.
- Measured in a cold-load sweep of 16 pages at 1440, 768 and 390 (240 loads): CLS 0 on every load that completed (one timed out at the server), and a reload mid-scene lands at the same position on the first frame.

### Performance and SEO

- Lighthouse 13.7 in a fresh headless Chrome, 9 December 2026, against the local Docker stack:

  | Page | Performance | Accessibility | Best practices | SEO | LCP | TBT | CLS |
  | --- | --- | --- | --- | --- | --- | --- | --- |
  | Home, mobile | 98 | 100 | 100 | 100 | 1.0 s | 140 ms | 0 |
  | Home, desktop | 100 | 100 | 100 | 100 | 0.3 s | 0 ms | 0 |
  | Timetable, mobile | 93 | 100 | 100 | 100 | 3.1 s | 10 ms | 0 |
  | Timetable, desktop | 100 | 100 | 100 | 100 | 0.6 s | 0 ms | 0 |

- Page cache (Cache Enabler) with the timetable, member, cart, checkout and account pages excluded; cached pages refresh their place counts from the API on load.
- WebP images, self-hosted fonts with preload, emoji and unused WooCommerce assets removed outside the shop pages, Apache compression and long cache headers.
- Titles, meta descriptions, canonical URLs and Open Graph on every page. JSON-LD: `HealthClub`, an `Event` per session (start, end, price, places left, image, organiser, host), `Product` and `Offer` per pass, `BreadcrumbList` on class pages. validator.schema.org reads 19 Events and 4 Products from the timetable and passes pages with 0 errors and 0 warnings.
- Sitemap without noindex pages, product pages or product taxonomies; cart, checkout, account and member pages are noindex.

### Security

- Every form and REST write checks a capability and a nonce, input is sanitised on the way in and escaped on the way out, and every query is prepared.
- Security headers: `Content-Security-Policy` (frame-ancestors, base-uri, object-src, form-action), `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, and HSTS over HTTPS.
- Limit Login Attempts Reloaded, `DISALLOW_FILE_EDIT`, XML-RPC off, user enumeration blocked, no PHP execution in uploads, and `wp-config.php`, `debug.log` and the plugin tests denied by Apache.
- `WP_DEBUG` logs to `debug.log`, which stays empty through every booking flow.

### Tests

56 PHPUnit tests, 196 assertions, run inside the WordPress container against the real database. Each test creates its own users, sessions and orders and removes them.

| Suite | Tests | Covers |
| --- | --- | --- |
| Policy | 5 | Cutoff, cancel windows, entitlement order, capacity, closing at the start |
| Booking rules | 31 | Credits taken and returned, waitlist promotion and skipping, double booking, late cancels, memberships, reminders, order credits |
| REST | 8 | 401 for guests, 404 for other people's bookings, 400 for bad input, cache headers |
| Commerce | 5 | Refunds free the place before taking credits back, crafted add-to-cart links |
| Front desk | 7 | Walk-ins, desk top-ups, waitlist order when places are added, host changes |

## Screenshots

| | |
| --- | --- |
| ![Hero with the GLUT wordmark at 1440 px](docs/demo/shots/01-hero.webp) Hero, 1440 px | ![The pinned one-round scene](docs/demo/shots/02-round-scene.webp) One round, forty minutes |
| ![Three temperature panels](docs/demo/shots/03-rooms.webp) Three temperatures | ![Timetable with credits, day tabs and a waitlist place](docs/demo/shots/04-timetable-waitlist.webp) Timetable: credits, day tabs, Book and Waitlist #1 |
| ![Class page after booking, credits down to 2](docs/demo/shots/05-booked.webp) Booked from the class page, credits 3 to 2 | ![Member area with the inline cancel armed](docs/demo/shots/06-member-cancel.webp) Member area: inline cancel with Keep it |
| ![Checkout with pay at the front desk](docs/demo/shots/07-checkout.webp) Checkout, pay at the front desk | ![404 page](docs/demo/shots/08-404.webp) 404 with four ways back in |
| ![Four phone screens at 390 px](docs/demo/shots/09-phone-390.webp) Phone, 390 px: home, round scene, timetable, member area | ![Booking email](docs/demo/shots/10-email-booked.webp) Booking email |
| ![Admin roster with attendance and the walk-in desk](docs/demo/shots/11-admin-roster.webp) Roster: attendance, walk-in desk, one-off changes | ![Today at Glut and member balances](docs/demo/shots/12-admin-today-members.webp) Today at Glut and member balances |
| ![Lighthouse scores](docs/demo/shots/13-lighthouse.png) Lighthouse, home page on mobile, fresh headless run | ![Event and Offer JSON-LD with validator result](docs/demo/shots/14-schema.png) Event and Offer JSON-LD, validated |
| ![SEO meta tags and sitemap](docs/demo/shots/15-seo-sitemap.png) Meta tags and sitemap | ![PHPUnit run and security headers](docs/demo/shots/16-tests-headers.png) PHPUnit run and security headers |

## Stack

- WordPress 7.1 on PHP 8.3 and Apache, MariaDB 11, WooCommerce 11.3
- Glut Classes plugin (PHP 8.1+, namespaced, one class per file, a small service container)
- Classic theme `glut` with GSAP 3.15, ScrollTrigger and Lenis 1.3 vendored
- Docker Compose: WordPress, MariaDB, Mailpit for mail, a cron container that runs due WP-Cron events every minute, and WP-CLI
- PHPUnit 11

## Run it locally

Needs Docker and a POSIX shell (Git Bash works on Windows).

```sh
cp .env.example .env        # set the passwords
sh scripts/setup.sh         # build, install WordPress, plugins, theme and sample content
sh scripts/test.sh          # run the 56 plugin tests
```

| What | Where |
| --- | --- |
| Site | http://localhost:8097 |
| Admin | http://localhost:8097/wp-admin (user and password from `.env`) |
| Mailpit (every email the site sends) | http://localhost:8098 |

`setup.sh` can be run again; every step is idempotent. `sh scripts/wp.sh <command>` runs WP-CLI in the stack, for example `sh scripts/wp.sh glut generate`.

Payments: "Pay at the front desk" works offline. Stripe and PayPal Payments are installed and switched off until they get test keys (WooCommerce, Settings, Payments).

## Structure

```
plugins/glut-classes/   booking plugin: src/ (Admin, Cli, Commerce, Content, Data, Domain, Front, Install, Rest, Service), tests/, assets/, blocks/
theme/glut/             classic theme: templates, assets/css, assets/js, vendored GSAP and Lenis, self-hosted fonts
mu-plugins/             hardening, mail, performance and SEO
docker/                 WordPress image, Apache and PHP config
scripts/                setup, WP-CLI and test wrappers, media fetch, screenshot script
media-src/              the ten source photographs and credits.json
docs/                   demo video and screenshots, review notes, reference study
```

## Photo credits

Ten photographs from Wikimedia Commons, each under a licence that allows commercial use. They show saunas, stoves and the Elbe, not this business. The site credits them on its Picture credits page; `node scripts/fetch-media.mjs` downloads them again.

| Photo | Author | Licence |
| --- | --- | --- |
| [Leil in an Estonian smoke sauna](https://commons.wikimedia.org/wiki/File:Leil_in_an_Estonian_smoke_sauna.jpg) | Estoniansaunas | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Sauna stones on heater](https://commons.wikimedia.org/wiki/File:Sauna_stones_on_heater.jpg) | Santeri Viinamäki | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Wood stove of smoke sauna of Kuusijärvi, Kuninkaanmäki, Vantaa, Finland, 2023 April - 2](https://commons.wikimedia.org/wiki/File:Wood_stove_of_smoke_sauna_of_Kuusij%C3%A4rvi,_Kuninkaanm%C3%A4ki,_Vantaa,_Finland,_2023_April_-_2.jpg) | Ximonic (Simo Räsänen) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Making of sauna birch whisks](https://commons.wikimedia.org/wiki/File:Making_of_sauna_birch_whisks_1960_(JOKAMT2Ku01-1).tif) | Erkki Voutilainen | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0) |
| [Sauna bucket and vihta 20180814](https://commons.wikimedia.org/wiki/File:Sauna_bucket_and_vihta_20180814.jpg) | Santeri Viinamäki | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Sauna ladle and bucket 2016](https://commons.wikimedia.org/wiki/File:Sauna_ladle_and_bucket_2016.jpg) | Santeri Viinamäki | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Barrel sauna in Lahälla 5](https://commons.wikimedia.org/wiki/File:Barrel_sauna_in_Lah%C3%A4lla_5.jpg) | W.carter | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Trappa Ribergsborgsstranden brygga 10 vinterbad februari 2021 01](https://commons.wikimedia.org/wiki/File:Trappa_Ribergsborgsstranden_brygga_10_vinterbad_februari_2021_01.jpg) | Johan Jönsson (Julle) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |
| [Köhniönjärvi3](https://commons.wikimedia.org/wiki/File:K%C3%B6hni%C3%B6nj%C3%A4rvi3.JPG) | Vesahjr | [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0) |
| [HADAC Fähre Altona (4)](https://commons.wikimedia.org/wiki/File:HADAC_F%C3%A4hre_Altona_(4).jpg) | Dkvtig | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0) |

## A note on the brand

Glut Sauna & Kaltbad is fictional, made for this portfolio piece. The name, the address (Grosse Elbstrasse 212), the hosts, classes, prices, opening hours and all copy are invented. There are no real reviews, customer numbers or press mentions, and the members and emails in the screenshots are sample data.
