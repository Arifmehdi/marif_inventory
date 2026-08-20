# Inventory & Accounting

An internal inventory management system with double-entry bookkeeping built in.
Stock movements and the general ledger are the same system, so counting stock
and closing the books stop being two separate jobs.

Laravel 13 · React 19 · Inertia · Tailwind · MySQL

## What it does

**Catalogue** — products with per-product tracking (none, batch or serial),
categories, brands and units of measure. Everything carries an optional photo.

**Stock** — quantities per warehouse, batches with expiry dates, individually
tracked serial numbers, an append-only movement history, and transfers between
warehouses. Costing is weighted average, recalculated on every receipt.

**Trading** — purchases and sales that actually move stock. Receiving a
purchase adds the goods and posts `Dr Inventory + Dr Tax, Cr Payables`.
Completing a sale issues the stock and posts both the revenue and the cost of
goods sold. Deleting either reverses both the stock and the postings.

**Accounting** — a chart of accounts, automatic journal entries behind every
document, and a trial balance. An unbalanced entry is refused at write time
rather than reconciled later.

**Access control** — six roles across 51 permissions. Every route is gated
server-side; the menu is filtered server-side to match, so a role never
receives a link it cannot open.

## Getting started

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Point `.env` at a MySQL database, then:

```bash
php artisan migrate --seed
php artisan storage:link
npm run build
```

The seed builds ninety days of trading history — products, warehouses,
suppliers, customers, purchases, sales, payments and the journal entries behind
them — so every screen has something real to show.

### Signing in

The seeder creates one account per role, all with the password `password`:

| Email | Role |
| --- | --- |
| `admin@stockledger.test` | Admin |
| `manager@stockledger.test` | Manager |
| `accountant@stockledger.test` | Accountant |
| `storekeeper@stockledger.test` | Storekeeper |
| `sales@stockledger.test` | Sales |
| `auditor@stockledger.test` | Auditor |

With `APP_ENV=local` the sign-in screen offers one-click switching between
them. This is disabled outright in production regardless of configuration.

## Working on it

```bash
composer dev          # serve, queue, logs and Vite together
composer test         # lint, static analysis and the test suite
composer test:mysql   # the same suite against MySQL rather than SQLite
```

`composer test:mysql` matters. The default suite runs on SQLite for speed,
which accepts syntax MySQL rejects — reserved words and `only_full_group_by`
among them. Run it against MySQL before shipping; it needs a database named
`inventory_test`.

## Configuration

Most behaviour is configured in the application rather than the environment
file: **Settings → Application**, under Administration.

- **Company** — business name, contact details, and the light-mode logo,
  dark-mode logo and favicon
- **Localisation** — currency, timezone, date format
- **Inventory** — expiry warning window, whether negative stock is permitted
- **Sales & tax** — tax rate, document reference prefixes
- **Accounting** — which ledger account each automatic posting uses

These drive real behaviour. Changing the tax rate changes what new documents
charge; changing the cash account changes where payments post.

## Deploying

Point the web server's document root at `public/`. If your host will not allow
that, `deploy/htaccess-project-root.txt` has a working root `.htaccess` — note
that a naive one blocks `/storage`, which serves your uploads, and every image
silently 404s.

After deploying:

```bash
php artisan migrate --force
php artisan storage:link
npm run build
```

Set `APP_ENV=production` and `APP_DEBUG=false`.

**Settings → System** reports whether the storage link, image files, PHP
extensions and environment are all in order, and can recreate the storage link
or clear stale caches — useful on hosting without terminal access. The same
checks are available as `php artisan storage:check`.
