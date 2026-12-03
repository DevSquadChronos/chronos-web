<?php

declare(strict_types = 1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Concerns\PasswordPolicy;
use App\Http\Responses\Auth\LoginResponse;
use App\Http\Responses\Auth\LogoutResponse;
use App\Http\Responses\Auth\PasswordResetLinkFailedResponse;
use App\Http\Responses\Auth\PasswordResetLinkSentResponse;
use App\Models\OrganizationInvitation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->configureResponses();
    }

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureResponses(): void
    {
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkSentResponse::class);
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkFailedResponse::class);
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn(Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status'           => $request->session()->get('status'),
            'email'            => $this->pendingInvitationEmail($request),
        ]));

        Fortify::resetPasswordView(fn(Request $request) => Inertia::render('auth/reset-password', [
            'email'         => $request->email,
            'token'         => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn(Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn(Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn(Request $request) => Inertia::render('auth/register', [
            'passwordRules'  => Password::defaults()->toPasswordRulesString(),
            'passwordPolicy' => PasswordPolicy::describe(),
            'status'         => $request->session()->get('status'),
            'email'          => $this->pendingInvitationEmail($request),
        ]));

        Fortify::confirmPasswordView(function (Request $request) {
            if (!$request->session()->has('url.intended')) {
                $request->session()->put('url.intended', route('security.edit'));
            }

            return Inertia::render('auth/confirm-password');
        });

        Fortify::twoFactorChallengeView(fn() => Inertia::render('auth/two-factor-challenge'));
    }

    private function pendingInvitationEmail(Request $request): ?string
    {
        $token = $request->session()->get('pending_invitation_token');

        if ($token === null) {
            return null;
        }

        return OrganizationInvitation::query()->where('token', $token)->value('email');
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())) . '|' . $request->ip());

            return Limit::perMinute(config()->integer('fortify.rate_limits.login'))->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(config()->integer('fortify.rate_limits.two_factor'))->by($request->session()->get('login.id') . '|' . $request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::email())) . '|' . $request->ip());

            return Limit::perMinute(config()->integer('fortify.rate_limits.register'))->by($throttleKey);
        });

        $this->app->booted(function (): void {
            $routes = Route::getRoutes();
            $routes->refreshNameLookups();
            $routes->getByName('register.store')?->middleware('throttle:register');
        });
    }
}
