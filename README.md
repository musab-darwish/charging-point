<p align="center">
  <img src="public/favicon.svg" width="72" alt="Nuqta Shahn logo: the Arabic letter nun with a red dot">
</p>

<h1 align="center">Nuqta Shahn · نقطة شحن</h1>

<p align="center">
  The accounts of a real phone-charging point, moved from two paper notebooks to a web app used every day on a phone.
</p>

<p align="center">
  <a href="https://github.com/musab-darwish/charging-point/actions/workflows/tests.yml"><img src="https://github.com/musab-darwish/charging-point/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/Laravel-13-1D2B45" alt="Laravel 13">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-1D2B45" alt="PHP 8.3+">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-1D2B45" alt="MIT license"></a>
</p>

<p align="center">
  <img src="docs/screenshots/phone-record-work.gif" width="300" alt="Recording a customer's work on the phone, tapping the sockets their two phones are on, then marking it paid">
</p>

<p align="center"><sub>One customer, start to finish: pick the name, tap what they left, tap the sockets, mark it paid.</sub></p>

---

## The story: two notebooks

I run a charging point: people leave their phones, power banks, batteries and laptops to charge, and pay when they collect them. For a long time everything lived in two notebooks.

- **The day notebook.** A date at the top of the page, then one line per customer, usually a nickname, and what they brought: a phone, two phones, a power bank, an 8-amp battery, a laptop, something to freeze, a drink. No prices, everyone knew them. A line was crossed out once it was paid, in cash or by app transfer, or once it moved to the other notebook.
- **The debt notebook.** One line per customer where the days piled up: `(2)+(3)+(6)`, then "transferred so much", then "so much left", and crossed-out amounts that had been paid.

It worked, until it didn't. Every total was added up by hand. A crossed-out line never said *why* it was crossed out. Nobody knew who had written what. And a notebook can get lost.

<p align="center">
  <img src="docs/notebooks/day.jpg" width="380" alt="A page of the day notebook: one line per customer and what they brought, almost every line crossed out">
  <img src="docs/notebooks/debt.jpg" width="380" alt="A page of the debt notebook: a column per customer with the days piling up as (2)+(3)+(6), transfers and what's left">
</p>

<p align="center"><sub>The real notebooks: a page of the day notebook, and a page of the debt notebook. The customers' names are pixelated.</sub></p>

**Nuqta Shahn** replaces both notebooks with one system: the day's work is priced as it's recorded, every item lands on the customer's account the moment it's written down, and each customer has a running balance, a statement by day, and an account message ready to send on WhatsApp. It has since grown a map of the shop's sockets, reports and expenses.

It's been in daily use at the charging point since November 2026.

## What it does

The interface is in Arabic, right to left, and works on a phone and a laptop. **Every screenshot uses made-up demo data.**

[Today's work](#todays-work) · [The shop's sockets](#the-shops-sockets) · [Customers and debts](#customers-and-debts) · [Transfers and the freezer](#transfers-and-the-freezer) · [Reports and expenses](#reports-and-expenses) · [Built for a bad connection](#built-for-a-bad-connection)

### Today's work

The home screen. Every customer of the day has a card with what they left and whether it's *paid*, *not paid yet* or *partly paid*. Any past day opens the same way, like turning back the pages of the notebook.

<img src="docs/screenshots/laptop-day.png" alt="Today's work: totals for the day, and a card per customer with their items and status">

- **Recording** is a name and a few taps: search for the customer, tap the items, adjust quantity or price, record it on their account or as paid. A misspelled name is still found, in every search box. On a laptop the whole window works from the keyboard.
- **One person, two names** happens in a hurry. The owner merges the wrong name into the right one: every movement keeps its amount, date and recorder, and the old name is kept on record.
- **Quick sale** is for someone who buys a drink and pays on the spot, without a name.
- **One-time customers** leave a phone once and get an account of their own, without crowding the regulars' list.

<img src="docs/screenshots/laptop-record-work.png" alt="Recording work: the price list on one side, the chosen items and total on the other">

<p align="center">
  <img src="docs/screenshots/phone-day.png" width="240" alt="Today's work on a phone">
  <img src="docs/screenshots/phone-quick-sale.png" width="240" alt="Quick sale: two drinks and a coffee, paid in cash">
  <img src="docs/screenshots/phone-choose-socket.png" width="240" alt="Choosing the socket each device was put on, right after recording">
</p>

### The shop's sockets

A map of the real shop, so "where's my phone?" has an answer. Each socket is where it is on the wall, busy ones are filled in with the customer's name, and a red dot marks a device that's been there since yesterday.

<img src="docs/screenshots/laptop-sockets.png" alt="The map: power strips in their real places, cables between them, and a name on every busy socket">

- **Recording asks where each device went**: one tap per device. It can start from the map too, by tapping an empty socket.
- **Tapping a busy socket** shows whose device it is, since when, and what's left to pay. From there it can be moved, marked as charged, or handed over and paid.
- **Charged devices** wait in a "ready" list grouped by customer. A handover made by mistake can be undone, along with its payment.
- **On a phone** the whole shop fits the screen, and a tap zooms in.

<p align="center">
  <img src="docs/screenshots/phone-sockets.png" width="240" alt="The whole shop on a phone">
  <img src="docs/screenshots/phone-device.png" width="240" alt="A device's card: whose it is, since when, and what is left to pay">
  <img src="docs/screenshots/phone-ready.png" width="240" alt="Devices ready to collect, grouped by customer, and the ones collected today">
</p>

The owner draws the map: add power strips, drag and turn them until they match the shop, and plug one strip into another's socket by a cable or an adapter.

<img src="docs/screenshots/laptop-draw-shop.png" alt="Drawing the shop: a selected power strip, its cable, and the tools to turn, extend or unplug it">

### Customers and debts

| | |
| --- | --- |
| ![A customer's page](docs/screenshots/laptop-customer.png) | ![The account message](docs/screenshots/laptop-account-message.png) |
| **A customer**: the balance, and a statement by day with the balance after each one | **Account message**: short or in full, ready to copy, or to send on WhatsApp or by SMS |
| ![The debtors list](docs/screenshots/laptop-debtors.png) | ![The sign-in page](docs/screenshots/laptop-sign-in.png) |
| **Debtors**: highest first, with the last payment, search, and an Excel export for the owner | **Sign in**: with a password, or a fingerprint on the phone (passkeys) |

- **Corrections, not deletions**: a mistake is undone by an opposite record with a required reason, and stays visible, struck through.
- **Old debts** were carried over from the paper notebook, once per customer.
- **Users**: the owner adds workers, and every record carries the name of whoever made it. Prices, reports, expenses and confirming transfers are the owner's alone.

### Transfers and the freezer

| | |
| --- | --- |
| ![Transfers waiting to be confirmed](docs/screenshots/laptop-transfers.png) | ![The freezer](docs/screenshots/laptop-freezer.png) |
| **Transfers**: grouped by the account they were sent to, until the owner confirms they arrived | **The freezer**: things left for days, with a day counter, priced when they are collected |

### Reports and expenses

A week or a month at a glance: work done, money received, what was added to the debts, and how it compares with the same days of the period before. The month also takes off the expenses to show the profit and the cash actually left.

<img src="docs/screenshots/laptop-report.png" alt="The monthly report: work, money received, profit after expenses, a day-by-day chart, and the best-earning items">

<img src="docs/screenshots/laptop-expenses.png" alt="Expenses of the month by category, with a cancelled one struck through and its reason">

### The same pages on a phone

<p align="center">
  <img src="docs/screenshots/phone-customer.png" width="200" alt="A customer's page on a phone">
  <img src="docs/screenshots/phone-account-message.png" width="200" alt="The account message on a phone">
  <img src="docs/screenshots/phone-freezer.png" width="200" alt="The freezer on a phone">
  <img src="docs/screenshots/phone-report.png" width="200" alt="The monthly report on a phone">
</p>

### Built for a bad connection

The internet at the shop comes and goes, so the app expects it to.

- If the connection drops while saving, the form stays as it was and tries again by itself. However many times it's sent, it's recorded once.
- Recording the same thing for the same customer within five minutes asks first: is this a new one, or the same one again?
- When there's no internet at all, the notebook comes back out, and the records are entered later with their real date.

## How the accounts work

The rules are simple to say and easy to get wrong, so they live in the code and in the tests.

- **The balance is never stored.** It's the sum of a customer's debits minus their credits, worked out from the records every time (`Customer::balance()`, and one grouped query for the whole debtors list in `App\Support\Debtors`). There's nothing to fall out of sync.
- **Every item hits the account the moment it's recorded.** There's no "carry the day over to the debt notebook" step, so a balance is right at any hour.
- **A payment comes off the whole balance**, not a particular item. Paying part, paying ahead, or paying more than today's work to clear an old debt all just work.
- **A day's status comes from that day alone**: its items minus its payments (`App\Support\Movements`). A customer with an old debt who pays for today shows *paid* for today, and the old debt stays where it was.
- **Prices are stored with each item**, so changing the price list never rewrites history.
- **Records are never edited or deleted.** A mistake is fixed by a reversal: the opposite type, the same amount, on the original's moment, pointing back at it (`reverses_id`, unique, so nothing is reversed twice). The day's totals correct themselves, and who cancelled what, and why, stays on record.
- **Money is `decimal(10,2)`** in the database and `bcmath` in PHP. No floats anywhere near a shekel.
- **A form can't be recorded twice.** The save button locks after the first tap, and every form carries a token stored with a unique index, so a double tap or a retry on a slow connection records once. Anything that writes to more than one table runs in a database transaction, with row locks where two people could act at once.
- **One device per socket** is a unique index, not just a check, so two people can't put two devices on the same one.

## Tech stack

- **Laravel 13** (PHP 8.3+) with **Blade**: server-rendered pages, no API, no JavaScript framework.
- **Tailwind CSS 4**, an Arabic right-to-left layout built for the phone first and the laptop too, with design tokens for every color.
- **Plain JavaScript** in small behaviors (`resources/js/behaviors/`): the work window, the customer picker, the socket map and its editor, form checks with messages in Arabic, forgiving search (checked by the same examples as the server's).
- **MySQL / MariaDB** in production. **SQLite** works for trying it out and runs the tests.
- **Pest 4**: 437 tests covering the balance rules, reversals, double submits, the statement, the account message, the socket map, the freezer, reports, permissions and more.
- **laravel/passkeys** for fingerprint sign-in, **OpenSpout** for the Excel export.

## Run it locally

You need PHP 8.3+, Composer and Node.js.

```bash
git clone https://github.com/musab-darwish/charging-point.git
cd charging-point
composer install
npm install
npm run build
cp .env.example .env
php artisan key:generate
```

The quickest database is SQLite. In `.env`, set `DB_CONNECTION=sqlite` and remove the `DB_DATABASE` line, then create the file:

```bash
touch database/database.sqlite
```

(To use MySQL instead, keep `DB_CONNECTION=mysql` and create an empty `charging_point` database.)

Fill it with two months of made-up work up to today, a drawn shop and its expenses, and start the server:

```bash
php artisan migrate:fresh --seed --seeder=DemoSeeder
php artisan serve
```

Open http://localhost:8000 and sign in as **`demo`** / **`demo-password`**.

`DemoSeeder` refuses to run in production, on the real database, or on any database that already has records, so it can never mix made-up data with real accounts.

Run the tests:

```bash
php artisan test
```

## How it runs at the shop

The app runs on a laptop at the charging point. [Tailscale](https://tailscale.com) serves it over HTTPS to the phones on the owner's private network only, so there's no public server and no monthly bill. Scheduled tasks start it at logon and back the database up every night to a Google Drive folder, keeping the last 30 days (`php artisan backup:database`). If a day passes without a backup, the owner sees it on the home screen, by date.

## What's next

Not built yet, on purpose: drink stock with low-stock alerts, Excel exports beyond the debtors list, an editable message template, a credit limit per customer, working offline, and an English interface.

## Author

Built by **Musab Darwish** · [github.com/musab-darwish](https://github.com/musab-darwish)

## License

[MIT](LICENSE)
