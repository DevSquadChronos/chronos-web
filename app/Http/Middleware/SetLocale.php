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

    public const int COOKIE_MINUTES = 525_600;

    /**
     * Apply the signed-in member's saved language. Guests get the language they picked (the cookie),
     * then their browser's language when it is one we support, then the default.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);

        App::setLocale($locale);

        $response = $next($request);

        $this->rememberLocale($request);

        return $response;
    }

    private function resolveLocale(Request $request): string
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->preferredLocale();
        }

        $cookie = $request->cookie(self::COOKIE);
        $chosen = is_string($cookie) ? Language::tryFrom($cookie) : null;

        if ($chosen instanceof Language) {
            return $chosen->value;
        }

        $supported = array_map(fn(Language $language): string => $language->value, Language::cases());

        return $request->getPreferredLanguage($supported) ?? Language::default()->value;
    }

    private function rememberLocale(Request $request): void
    {
        $user   = $request->user();
        $locale = $user instanceof User ? $user->preferredLocale() : App::getLocale();

        if ($request->cookie(self::COOKIE) !== $locale) {
            Cookie::queue(self::COOKIE, $locale, self::COOKIE_MINUTES);
        }
    }
}
