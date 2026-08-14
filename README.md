# Base Inertia React

### Platform Requirements

_Please, enter the current project requirements and keep it updated if something changes._

```text
Laravel Version: 13.x
PHP Version: 8.5
DB Version: MySQL
Composer Version: 2.10.1
Node Version: 24.3.0
PNPM Version: 11.5.2
```

_Remember to use **redis** for the CACHE_STORE, QUEUE_CONNECTION, SESSION_DRIVER settings._

---

## Setup Instructions

1. **Clone the repository**
```sh
git clone <repo-url>
cd base-inertia-react
```
2. **Install PHP dependencies**
```sh
composer install
```
3. **Install JS dependencies**
```sh
pnpm install
```
4. **Copy and configure environment files**
```sh
cp .env.example .env
# Edit .env as needed
```

> **Multitenancy note:** This application provisions a dedicated physical MySQL database for each organization at creation time (`tenant_{id}`). The MySQL user configured in `.env` (`DB_USERNAME`/`DB_PASSWORD`) **must have the `CREATE DATABASE` privilege** on the MySQL server, or organization creation will fail when it attempts to provision the tenant database.

5. **Generate application key**
```sh
php artisan key:generate
```
6. **Run migrations and seeders**
```sh
php artisan migrate --seed
```
7. **Build frontend assets**
```sh
pnpm run build
```
8. **Start development servers**
```sh
composer run dev
```
> Starts Laravel serve + Horizon + Vite concurrently. Alternatively use `composer run dev:serve` for Laravel serve + queue + pail + Vite.

---

## Useful Commands

- **Run tests:**
```sh
php artisan test --compact
```
- **Run Pint (code style):**
```sh
./vendor/bin/pint
```
- **Run Rector (refactor):**
```sh
./vendor/bin/rector
```
- **Run Larastan (static analysis):**
```sh
./vendor/bin/phpstan analyse
```
- **Run Telescope (debugging):**
```sh
php artisan telescope:install && php artisan migrate
```
- **Run Horizon (queues):**
```sh
php artisan horizon
```
- **Lint JS/TS:**
```sh
pnpm run lint
```
- **Format code:**
```sh
pnpm run format
```
- **Type check (TypeScript):**
```sh
pnpm run types:check
```
- **Generate Wayfinder routes:**
```sh
php artisan wayfinder:generate
```

---

## Third-party Dependencies

### PHP/Laravel packages
- Laravel Framework 13.x (`laravel/framework`)
- Inertia Laravel v3 (`inertiajs/inertia-laravel`)
- Laravel Fortify (`laravel/fortify`)
- Laravel Horizon (`laravel/horizon`)
- Laravel Pennant (`laravel/pennant`)
- Laravel Wayfinder (`laravel/wayfinder`)
- Laravel Tinker (`laravel/tinker`)
- Laravel Chisel (`laravel/chisel`)
- Laravel Auditing (`owen-it/laravel-auditing`)
- Sentry (`sentry/sentry-laravel`)
- Spatie Browsershot (`spatie/browsershot`)
- Spatie Laravel PDF (`spatie/laravel-pdf`)

### Dev tools (require-dev)
- Laravel Sail (`laravel/sail`)
- Laravel Telescope (`laravel/telescope`)
- Laravel Pail (`laravel/pail`)
- Laravel Boost (`laravel/boost`)
- Laravel Pao (`laravel/pao`)
- Larastan (`larastan/larastan`)
- Pest + Laravel plugin (`pestphp/pest`, `pestphp/pest-plugin-laravel`)
- Nunomaduro Collision (`nunomaduro/collision`)
- Mockery (`mockery/mockery`)
- Laravel Pint (`laravel/pint`)
- Rector (`rector/rector`)
- Clockwork (`itsgoingd/clockwork`)
- Log Viewer (`opcodesio/log-viewer`)
- Spatie Ray (`spatie/laravel-ray`)
- FakerPHP (`fakerphp/faker`)

### Frontend/JS
- Vite 8 (`vite`) + Laravel Vite Plugin (`laravel-vite-plugin`)
- React 19 (`react`, `react-dom`)
- Inertia React v3 (`@inertiajs/react`, `@inertiajs/vite`)
- TypeScript (`typescript`)
- Tailwind CSS v4 (`tailwindcss`) + `@tailwindcss/vite`
- daisyUI v5 (`daisyui`)
- Radix UI Slot (`@radix-ui/react-slot`)
- Lucide React (`lucide-react`)
- Sonner (`sonner`)
- clsx + tailwind-merge + tw-animate-css
- Wayfinder Vite plugin (`@laravel/vite-plugin-wayfinder`)
- ESLint v9 + Prettier v3
- Husky (`husky`)
- Concurrently (`concurrently`)

---

## Additional Notes

- Use Redis for cache, queue, and session drivers.
- For browser automation, use Browsershot (PHP) or Puppeteer (JS).
- For code quality, use Pint, Rector, and Larastan.
- For debugging, use Clockwork, Ray, Telescope, and Log Viewer.
- For feature flags, use Laravel Pennant.
- For typed route/controller bindings in frontend, use Laravel Wayfinder (`@/actions/`, `@/routes/`).
- For PDF generation, use `spatie/laravel-pdf`.

---

_Keep this README updated as packages and instructions change._
