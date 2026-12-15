# Chronos Admin

Web portal and Desktop API for Chronos, built with Laravel 13, Inertia v3, React 19 and Tailwind CSS 4.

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
cd dtt-admin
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

> **Multitenancy note:** All organizations share one MySQL database. Organization data is isolated by an `organization_id` column, which `stancl/tenancy` (single-database mode) fills and filters automatically. No extra database privileges are needed, and `php artisan migrate` is the only deploy step.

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

## License

Chronos is source-available under the Apache License 2.0 with the Commons Clause. See [LICENSE](LICENSE).

Anyone can install Chronos, use it inside their own organization, customize it and share customized versions for
free. Nobody may sell or commercialize it, including charging for hosting, consulting or support services built
around Chronos.

Chronos is provided "as is", as stated in the license.

## Notice for organizations that install Chronos

An organization that installs Chronos is responsible for how it monitors its own people.

What Chronos collects on the devices where it runs:

- Timer sessions, manual time entries and target hours
- Activity level: counts of mouse clicks and keystrokes
- Apps and web pages in use, to classify time as productive or not
- Screenshots captured randomly
- External device connections and commands identified as suspicious, for security alerts
- Data from integrations the organization or its users connect

Each organization that installs Chronos must:

- Inform the people it monitors, before tracking starts, what is collected and why.
- Have a lawful basis for the monitoring under the employment and data protection laws that apply to it, such as
  LGPD or GDPR.
- Set how long it keeps the data, and delete it after that.
- Publish its own terms of use for its users. The Chronos Terms and Conditions can be adapted as a template.

The Chronos authors do not operate other organizations' installations and have no access to their data.

**No support.** DEVSQUAD, LLC does not provide support, maintenance, updates or any other services to organizations
that install Chronos. Questions and bug reports can be shared through the public repository, with no guarantee of a
response.

## Name and logo

Anyone may use the Chronos name and logo, including for installations and customized versions. Selling Chronos is
still not allowed under the license.

---

_Keep this README updated as packages and instructions change._
