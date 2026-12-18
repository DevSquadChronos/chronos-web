<?php

declare(strict_types = 1);

namespace App\Providers;

use App\Actions\Users\GenerateAvatarUrl;
use App\Concerns\PasswordPolicy;
use App\Enums\Can;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Policies\AllowedDomainPolicy;
use App\Policies\InvitationPolicy;
use App\Support\OAuthConsentPage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use EliteDevSquad\SidecarLaravel\Sidecar;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\Looping;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;
use Laravel\Telescope\TelescopeServiceProvider as LaravelTelescopeServiceProvider;
use Opcodes\LogViewer\Facades\LogViewer;
use Opcodes\LogViewer\LogViewerServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->configureTracing();

        $this->app->singleton(GenerateAvatarUrl::class);

        Passport::ignoreRoutes();

        $this->configureTelescope();
        $this->configureLogViewer();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(!app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(!app()->isProduction());

        $this->configureDefaults();
        $this->configureMail();
        $this->registerGates();

        $this->registerApiRateLimiter();
        $this->stampSessionLogin();
        $this->resetDatabaseStickyConnection();
        $this->configureSidecar();
        $this->followLocaleWithDates();
        $this->configurePassport();
    }

    /**
     * Month and day names follow the language the app is speaking, whether that is a member's request or a
     * notification being sent in its recipient's language.
     */
    private function followLocaleWithDates(): void
    {
        Event::listen(LocaleUpdated::class, fn(LocaleUpdated $event) => Date::setLocale($event->locale));
    }

    /**
     * Passport only serves MCP clients: the one scope lets them read through
     * the MCP server, and clients that ask for no scope get it by default.
     * Access tokens are short-lived; the refresh token keeps the assistant
     * connected for 30 days after its last use. The device code flow is off:
     * its table is not migrated, and passport:purge would fail on it.
     */
    private function configurePassport(): void
    {
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Read the time data you can see in Chronos, start and pause your timer, and edit your own time']);
        Passport::defaultScopes([Registrar::OAUTH_SCOPE]);
        Passport::tokensExpireIn(CarbonInterval::hour());
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));

        Passport::$deviceCodeGrantEnabled = false;

        Passport::authorizationView(fn(array $parameters): Response => OAuthConsentPage::consent(
            $parameters['request'],
            $parameters['client'],
            $parameters['user'],
            $parameters['authToken'],
        ));
    }

    private function configureMail(): void
    {
        Markdown::withSecuredEncoding();

        VerifyEmail::toMailUsing(fn(User $user, string $url): MailMessage => new MailMessage()
            ->subject(Lang::get('Verify your email address'))
            ->markdown('mail.verify-email', [
                'firstName'        => $user->firstName(),
                'url'              => $url,
                'expiresInMinutes' => (int) config('auth.verification.expire', 60),
            ]));

        ResetPassword::toMailUsing(fn(User $user, string $token): MailMessage => new MailMessage()
            ->subject(Lang::get('Reset your password'))
            ->markdown('mail.reset-password', [
                'firstName'        => $user->firstName(),
                'url'              => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
                'expiresInMinutes' => (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire'),
            ]));
    }

    private function registerGates(): void
    {
        foreach (Can::cases() as $permission) {
            Gate::define($permission->value, fn(User $user) => $user->hasPermissionTo($permission));
        }

        Gate::policy(OrganizationInvitation::class, InvitationPolicy::class);
        Gate::policy(OrganizationAllowedDomain::class, AllowedDomainPolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn(): Password => PasswordPolicy::rule());
    }

    private function registerApiRateLimiter(): void
    {
        RateLimiter::for('mcp-oauth', fn(Request $request) => $request->is('oauth/register')
            ? Limit::perMinute(120)->by('mcp-oauth-register:' . $request->ip())
            : Limit::perMinute(300)->by('mcp-oauth-discovery:' . $request->ip()));

        RateLimiter::for('mcp-oauth-token', function (Request $request) {
            $clientId = $request->input('client_id');

            return [
                Limit::perMinute(60)->by('mcp-oauth-token:' . (is_string($clientId) ? $clientId : '') . '|' . $request->ip()),
                Limit::perMinute(600)->by('mcp-oauth-token-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(config()->integer('services.api.rate_limit'))->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('tracker-read', function (Request $request) {
            return Limit::perMinute(config()->integer('services.chronos_app.rate_limits.read'))
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('tracker-sync', function (Request $request) {
            return Limit::perMinute(config()->integer('services.chronos_app.rate_limits.sync'))
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('desktop-token', function (Request $request) {
            return Limit::perMinute(config()->integer('services.chronos_app.desktop_token_rate_limit'))->by($request->ip());
        });

        RateLimiter::for('mcp', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('external-api', function (Request $request) {
            $perMinute = config()->integer('services.external_api.rate_limit');

            return [
                Limit::perMinute($perMinute)->by('external-api-key:' . hash('sha256', (string) $request->bearerToken())),
                Limit::perMinute($perMinute)->by('external-api-ip:' . $request->ip()),
            ];
        });
    }

    /**
     * Remember when this session logged in, so a newly required two-factor
     * setup only applies from the next login (see EnsureTwoFactorEnabled).
     */
    private function stampSessionLogin(): void
    {
        Event::listen(Login::class, function (): void {
            if (request()->hasSession()) {
                request()->session()->put('authenticated_at', now()->getTimestamp());
            }
        });
    }

    private function resetDatabaseStickyConnection(): void
    {
        // We should use this to reset the state of read/write connections when using sticky connections
        Event::listen(Looping::class, fn() => DB::forgetRecordModificationState());
    }

    private function configureTelescope(): void
    {
        if ($this->app->environment('local', 'sandbox') && class_exists(LaravelTelescopeServiceProvider::class)) {
            $this->app->register(LaravelTelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    private function configureSidecar(): void
    {
        if (class_exists(Sidecar::class)) {
            Sidecar::$userMap['name'] = 'name';
        }
    }

    /**
     * With tracing on, Redis commands become spans: the OpenTelemetry Laravel
     * instrumentation listens to Redis events, which are off by default. Enabled on
     * the manager's creation, so every connection opened during boot has them.
     */
    private function configureTracing(): void
    {
        if (getenv('OTEL_SDK_DISABLED') !== 'false') {
            return;
        }

        $this->app->afterResolving('redis', static function (RedisManager $redis): void {
            $redis->enableEvents();
        });
    }

    private function configureLogViewer(): void
    {
        if (!$this->app->environment('local', 'sandbox') || !class_exists(LogViewerServiceProvider::class)) {
            return;
        }

        $this->app->register(LogViewerServiceProvider::class);

        if ($this->app->environment('sandbox')) {
            LogViewer::auth(function (Request $request) {
                $user = $request->user();

                return $user && str_contains($user->email, '@example.com');
            });
        }
    }
}
