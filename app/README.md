# Menu ordering app — local development

## Start

From this directory:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Open http://127.0.0.1:8000.

The app uses a local MySQL database named `raciktea` by default. Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` for your MySQL server, then initialize the schema with `php artisan migrate`. The catalog starts empty and is populated through the authenticated dashboard.

Product photos can be uploaded as JPEG, PNG, or WebP files up to 5 MB. Run `php artisan storage:link` once after deployment so uploaded photos are served from the public storage disk.

## Administrator account

The dashboard login reads its credentials from the environment, not from the database. Set them in `.env` (never commit this file):

```dotenv
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=change-me-to-a-strong-password
```

`ADMIN_PASSWORD` accepts plain text or a bcrypt/argon hash. The matching `admins` row is created automatically on the first successful login and belongs to the default store. This account is also the platform operator: only it can see database backups, which contain every store.

Open http://127.0.0.1:8000/admin/login. The dashboard and all management actions require authentication. Do not use demo credentials or commit passwords.

The dashboard lets the administrator change the WhatsApp number and delivery fee, and create, edit, remove, or mark menu items unavailable. Menu options and their additional prices are entered as JSON; the server validates option selections and calculates the order total using database prices. Add actual shop details before accepting live orders.

## Stores

Every store lives at `/{slug}` with its own catalogue, orders, settings, theme and admins. The front page (`/`) lists the active stores and takes applications from new ones. Applications create nothing by themselves: a platform admin turns them into a store in `/platform`, or from the server:

```bash
php artisan store:create kopi-senja "Kopi Senja" pemilik@example.com --whatsapp=6281234567890
php artisan store:reset-password pemilik@example.com
```

Both commands print a random password once. All admins sign in at `/admin/login`. Store admins land in their own store; platform admins (`admins.is_platform`) land in `/platform`, where they create stores, manage store admins, open any store's dashboard and download backups. The account in `ADMIN_EMAIL` / `ADMIN_PASSWORD` is a platform admin. The platform's name is `PLATFORM_NAME`.

Looking up orders by phone number is off (`ORDER_LOOKUP_ENABLED`) because `OtpService` cannot send its code yet; the tracking link of each order works without it.

Addresses without a slug (`/track/...`, `/api/...`) lead to the default store: the first one, or `STORE_DEFAULT_SLUG`.

The migration `2026_12_23_000001_add_stores` assigns existing data to the first store, named after the saved store name. `2026_12_24_000001_add_platform_admins` turns the oldest admin into the platform admin, and `2026_12_24_000002_set_up_chagow` adds a store admin and theme when the first store is `chagow`. Back up the database before running them.
