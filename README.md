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

Chronos is source-available under the Apache License 2.0 with the Commons Clause. It is not an OSI-approved open
source license. See [LICENSE](LICENSE).

This section is a summary. Where it differs from [LICENSE](LICENSE), the license prevails.

Anyone can install Chronos, use it inside their own organization, customize it and share customized versions for
free. Nobody may sell Chronos: offer to others, for a fee, a product or service whose value comes entirely or
substantially from Chronos. This includes charging for hosting, consulting or support services built around Chronos.

Chronos is provided "as is", as stated in the license.

## Notice for organizations that install Chronos

An organization that installs Chronos is responsible for how it monitors its own people.

What the Chronos desktop app records on the devices where it runs, while a timer runs:

- Timer sessions
- Activity level: counts of keystrokes and mouse movements. It never records which keys are pressed.
- Apps and web pages in use, to classify time as productive or not
- The meeting app in use during a call, such as Zoom, Microsoft Teams or Google Meet
- Screenshots of each screen, at the interval the organization sets, unless the organization turns them off
- Terminal commands that match a list of risky commands, for security alerts. The app reads the shell history
  (`~/.zsh_history`, `~/.bash_history`) to find them, keeps only the matching commands and masks secrets in them.
- Keyboard or mouse input that looks automated, for security alerts. The app detects it from pointer position and
  click timing.

What it records whenever the person is signed in, even when no timer runs. Both are on by default and the
organization can turn them off:

- USB drives: when a drive is connected, its vendor, model, IDs, volume name, UUID, capacity and file system, and the
  name, folder path and size of each file on it. It never reads what is inside the files.
- Git remote changes: when a Git repository in the person's home folder changes where it sends code, the project
  folder and the old and new remote URLs.

The organization's Chronos server also holds manual time entries, target hours and data from integrations the
organization or its users connect, such as calendar events.

The page [What the app records](resources/docs/system/03-desktop-app/desktop-monitoring.md) describes each item in
detail and is kept up to date with the app.

Each organization that installs Chronos must:

- Inform the people it monitors, before tracking starts, what is collected and why.
- Have a lawful basis for the monitoring under the employment and data protection laws that apply to it, such as
  LGPD or GDPR.
- Set how long it keeps the data, and delete it after that. Chronos does not delete screenshots, activity, app usage,
  or USB and Git events automatically, so the organization must do this itself.
- Publish its own terms of use for its users.

The Chronos authors do not operate other organizations' installations and have no access to their data.

**No support.** DEVSQUAD, LLC does not provide support, maintenance, updates or any other services to organizations
that install Chronos. Questions and bug reports can be shared through the public repository, with no guarantee of a
response.

## Name and logo

Anyone may use the Chronos name and logo, including for installations and customized versions, as long as they do
not imply that DEVSQUAD, LLC endorses or supports them. Selling Chronos is still not allowed. See
[TRADEMARKS.md](TRADEMARKS.md) for the full terms.

---

_Keep this README updated as packages and instructions change._
