# Academic Network Platform

An independent international academic identity, membership, networking and discovery platform.

> The public brand (name, logo, colours, contact addresses, membership prefix) is **not in the code**.
> It is stored in the database and edited in Admin → Settings. Placeholder values are defined in
> `config/platform.php`, the only file allowed to contain them.

## Stack

Laravel 13 · PHP 8.4+ (8.5 local) · MySQL 8.4 LTS · Redis · Blade (public, server-rendered) · Inertia v3 + Vue 3 (member area & admin) · Tailwind CSS v4 · Vite · Pest

## Local setup (macOS / Homebrew)

Requires PHP ≥ 8.4 (the Mac default is PHP 8.5 via `php@8.5`). Production targets PHP 8.4, and CI checks code style, types and the build on 8.4. The tests run locally before each push.

```bash
composer install
npm install
cp .env.example .env          # then fill in local values yourself; never commit .env
php artisan key:generate
php artisan migrate --seed    # seeds essential settings with placeholder branding
npm run build                 # or: npm run dev

php artisan serve             # http://localhost:8000
```

### First administrator

1. Register at `/register`. Locally, e-mail goes to `storage/logs/laravel.log` (`MAIL_MAILER=log`): open the verification link from there.
2. Grant yourself the Super Administrator role:
   ```bash
   php artisan staff:grant you@example.org super_admin
   ```
3. Enable two-factor authentication under **My account → Security** (required for staff), then open `/admin`.

Branding (name, logo, colours, contact e-mails, membership prefix) is edited under **Admin → Settings & branding**.

## Quality checks

```bash
composer check     # Pint (style) + Larastan (level 6) + Pest (tests)
```

## Documentation

All project documents are in [`docs/`](docs/). Open work is in [`TODO.md`](docs/TODO.md). Start with [`PROJECT_OVERVIEW.md`](docs/PROJECT_OVERVIEW.md) and [`PROJECT_PROGRESS.md`](docs/PROJECT_PROGRESS.md).
