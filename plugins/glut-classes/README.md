# Glut Classes

Class booking for a small studio: a weekly timetable, bookings with a waitlist and a cancellation cutoff, credit packs and memberships sold through WooCommerce, a member area, staff screens, emails and a REST API.

Requires WordPress 6.5+, PHP 8.1+ and InnoDB (bookings run in transactions with row locks). WooCommerce is optional: without it the timetable and the ledger still work, and staff add credits by hand.

## What it does

- **Timetable.** Class types (`glut_class`), hosts (`glut_instructor`) and rooms (`glut_room`) are content types. A weekly slot (day, time, class, host, room, capacity) creates a dated session for every week ahead. A daily cron job keeps the next 21 days filled (`horizon_days`). Changing a slot never rewrites sessions that already exist.
- **Booking.** A member books a session with one entitlement: an active membership first, then credits (each class sets its cost, 1 or 2). The session row is locked (`SELECT … FOR UPDATE`) while capacity is checked, so two people cannot take the last place.
- **Waitlist.** A full session offers "Join waitlist", which costs nothing. When a place frees up, the first person on the list who can still pay is booked, charged and emailed in the same transaction. People without credits are skipped, not dropped.
- **Cancelling.** Before the cutoff (6 hours by default) the credit goes back to the ledger. After the cutoff the place is released for the waitlist but the credit is used (`late_cancel`). Staff can cancel with or without a refund, or cancel a whole session (everyone is refunded and emailed).
- **Credits.** Every change is a ledger row (purchase, booking, refund, staff adjustment, revoke). The balance is the sum, so the history in the member area always adds up.
- **Memberships.** A product with "Membership days" adds unlimited booking until a date. Buying again extends from the current end date, not from today.
- **Renewals.** Memberships do not charge automatically. Five days before the end (`renewal_notice_days`) the member gets an email with a one-step renew link (the membership product added to the cart at checkout). Automatic charging needs WooCommerce Subscriptions or Stripe Billing; the `glut_classes_renewal_product` filter is the hook for a different renewal product.
- **Emails.** Booked, joined the waitlist, moved up from the waitlist, cancelled, session cancelled, reminder (24 hours before, hourly cron) and renewal notice. Emails are queued during a transaction and sent only after it commits.

## WooCommerce

Two fields on the General tab of a product: **Class credits** and **Membership days**. Credits and days are granted when an order reaches *processing* or *completed* (once per order) and taken back when it is *refunded* or *cancelled*. A session that the order booked is cancelled first (if it has not started), so the place goes to the waitlist and the balance does not go below zero. A cart with a pass requires an account, and the checkout drops the address fields that a virtual pass does not need. Any WooCommerce gateway works: the demo uses Cash on delivery renamed "Pay at the front desk", with Stripe and PayPal installed and waiting for keys. HPOS compatible.

## Shortcodes and block

| Shortcode | What it shows |
| --- | --- |
| `[glut_timetable days="7" class="0" level="3"]` | Day tabs and sessions with live places. `days` 1 to 14, `class` limits to one class type, `level` is the heading level of the day titles. |
| `[glut_member]` | Credits, membership, upcoming bookings with cancel buttons, credit history. Shows a login form to guests. |
| `[glut_plans]` | The pass products with prices and buy buttons. |

The block `glut/timetable` renders the same timetable (dynamic, with a "days" setting).

Every form posts to `admin-post.php` with a nonce, so booking works without JavaScript. With JavaScript, `assets/timetable.js` uses the REST API instead and updates places and credits in place.

## REST API (`glut/v1`)

| Method and route | Who | What |
| --- | --- | --- |
| `GET /sessions?from=YYYY-MM-DD&days=7&class=0` | anyone | Sessions with places left, waitlist length and, for a logged-in member, their own status. `from` must be a real date and `days` 1 to 14, otherwise 400. Guests get `public, max-age=30`, members `no-store`, both `Vary: Cookie`. |
| `POST /sessions/{id}/book` | logged in | Books, or joins the waitlist when full. |
| `POST /bookings/{id}/cancel` | the booking's owner | Cancels and refunds when in time. |
| `GET /me` | logged in | Credits, membership and upcoming bookings. |

Write routes need the `wp_rest` nonce (`X-WP-Nonce`). Refusals come back as `glut_no_credits`, `glut_closed`, `glut_duplicate`, `glut_not_cancellable` or `glut_not_found` (also for someone else's booking, so a booking id gives nothing away), with the right HTTP status and a readable message.

## Staff screens

Menu **Classes**, capability `glut_manage` (administrators and the added **Front desk** role):

- **Dashboard**: a "Today at Glut" box with today's sessions, places taken, the waitlist and the one running now.
- **Sessions** (where the menu opens): the next 14 days with places and waitlist counts. A session opens its roster: attendance (attended or no show), book a walk-in by email (a new customer gets an account; "paid at the desk" tops up only the credits that are missing), change places or host for this one session (more places promote the waitlist in order; fewer than the people booked is refused), cancel one booking with or without refund, cancel the session.
- **Weekly timetable**: add, edit and remove slots, "Create sessions now".
- **Members**: balance, membership end, open bookings, attended and no-show counts, and a form to add or remove credits with a reason.
- **Class types**, **Hosts** and **Rooms** for the content, and **Settings** (administrators only): cutoff hours, reminder hours, horizon days and renewal notice days.

## WP-CLI

```
wp glut generate [--days=21]   create sessions from the weekly slots
wp glut remind                 send due reminders
wp glut renewals               send due renewal notices
```

The cron hooks are `glut_generate_sessions` (daily), `glut_send_reminders` (hourly) and `glut_renewal_notices` (daily). On a server, turn off page-load cron (`DISABLE_WP_CRON`) and run `wp cron event run --due-now` every minute.

## Data

Four tables, created and upgraded with `dbDelta` (version in `glut_classes_db_version`): `glut_slots`, `glut_sessions` (unique on slot and start, so generating twice is harmless), `glut_bookings` (one row per member and session, reused on rebooking) and `glut_ledger`. Times are stored in UTC and shown in the site time zone. Uninstalling removes tables and options only when the option `glut_classes_delete_data` is set.

## Code

Namespace `Glut\Classes`, one class per file under `src/`, a small service container in `Plugin.php`. The rules (open for booking, refund window, entitlement order, who can be promoted) live in `Domain/Policy.php` as pure functions. Every write checks a capability and a nonce, input is sanitised on the way in and escaped on the way out, every query is prepared. Strings use the `glut-classes` text domain; the template is `languages/glut-classes.pot`.

## Tests

```
sh scripts/test.sh
```

PHPUnit 11 runs inside the WordPress container against the real database, 56 tests in five suites. Each test creates its own users, sessions and orders and removes them.

- **Policy** (5): the cutoff, cancel windows, entitlement order, capacity, closing at the start.
- **Booking rules** (31): credits taken and returned, refusal without credits, membership booking, an expired membership falling back to credits, waitlist without charge, leaving the waitlist, no double booking, cancel before and after the cutoff, cancelling twice, a late cancel still promoting, no promotion after the start, promotion charging credits or using a membership, skipping and emailing a waitlister without credits, someone else's booking answered as not found, rebooking, cancelling a session once only, one reminder per booking, order credits granted once and revoked, membership extension, paying for a session at checkout, impossible timetable dates.
- **REST** (8, through `rest_do_request`): 401 for guests on book, cancel and `/me`, the same 404 for someone else's booking and a missing one, 400 for impossible dates and out-of-range `days`, `class` and ids, `Cache-Control` and `Vary` on the public timetable, `no-store` on member responses, `/me` limited to the caller.
- **Commerce** (5): a refunded or cancelled session order frees the place (promoting the waitlist) before taking the credits back, the member is told the refund released the place rather than returned a credit, and a crafted add-to-cart link only carries an open, future session on the single-session product.
- **Front desk** (7): a walk-in who paid at the desk is booked without credit left over, the desk tops up only what is missing, without payment the walk-in still needs credits, a waitlist place is never charged, adding places moves the waitlist up in order, places cannot drop below the people booked, and changing the host keeps every booking.
