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
use Carbon\CarbonImmutable;
use EliteDevSquad\SidecarLaravel\Sidecar;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Telescope\TelescopeServiceProvider as LaravelTelescopeServiceProvider;
use Opcodes\LogViewer\Facades\LogViewer;
use Opcodes\LogViewer\LogViewerServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GenerateAvatarUrl::class);

        $this->configureTelescope();
        $this->configureLogViewer();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(!app()->isProduction());

        $this->configureDefaults();
        $this->configureMail();
        $this->registerGates();

        $this->registerApiRateLimiter();
        $this->stampSessionLogin();
        $this->resetDatabaseStickyConnection();
        $this->configureSidecar();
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
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(config()->integer('services.api.rate_limit'))->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('tracker-read', function (Request $request) {
            return Limit::perMinute(config()->integer('services.dtt_app.rate_limits.read'))
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('tracker-sync', function (Request $request) {
            return Limit::perMinute(config()->integer('services.dtt_app.rate_limits.sync'))
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('desktop-token', function (Request $request) {
            return Limit::perMinute(config()->integer('services.dtt_app.desktop_token_rate_limit'))->by($request->ip());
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

    private function configureLogViewer(): void
    {
        if ($this->app->environment('local', 'sandbox') && class_exists(LogViewerServiceProvider::class)) {
            $this->app->register(LogViewerServiceProvider::class);
        }

        if ($this->app->environment('sandbox')) {
            LogViewer::auth(function (Request $request) {
                $user = $request->user();

                return $user && str_contains($user->email, '@example.com');
            });
        }
    }
}
