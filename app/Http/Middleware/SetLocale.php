<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Enums\Language;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** Plain cookie holding the language, so error pages thrown before the session starts can still use it. */
    public const string COOKIE = 'language';

    private const int COOKIE_MINUTES = 525_600;

    /**
     * Apply the signed-in member's saved language; guests keep the default locale.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            App::setLocale($user->preferredLocale());
        }

        $response = $next($request);

        $this->rememberLocale($request);

        return $response;
    }

    /** Guests, and members whose language is not known yet, are remembered as English. */
    private function rememberLocale(Request $request): void
    {
        $user   = $request->user();
        $locale = $user instanceof User ? $user->preferredLocale() : Language::default()->value;

        if ($request->cookie(self::COOKIE) !== $locale) {
            Cookie::queue(self::COOKIE, $locale, self::COOKIE_MINUTES);
        }
    }
}
