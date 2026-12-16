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
     * Apply the signed-in member's saved language, or the guest's language (see guestLocale()).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        App::setLocale($user instanceof User ? $user->preferredLocale() : self::guestLocale($request));

        $response = $next($request);

        $this->rememberMemberLocale($request);

        return $response;
    }

    /**
     * A guest's language: the one they picked (the cookie), then their browser's language when it is one
     * we support, then the default.
     */
    public static function guestLocale(Request $request): string
    {
        $cookie = $request->cookie(self::COOKIE);
        $chosen = is_string($cookie) ? Language::tryFrom($cookie) : null;

        if ($chosen instanceof Language) {
            return $chosen->value;
        }

        $supported = array_values(array_unique([
            Language::default()->value,
            ...array_map(fn(Language $language): string => $language->value, Language::cases()),
        ]));

        return (string) $request->getPreferredLanguage($supported);
    }

    /**
     * Keep the cookie in step with the member's saved language, so error pages rendered before the
     * session starts (e.g. an unknown URL) still use it. A guest's cookie is only written when they
     * pick a language (SwitchLanguageController), so a detected browser language is never stored.
     */
    private function rememberMemberLocale(Request $request): void
    {
        $user = $request->user();

        if (!$user instanceof User) {
            return;
        }

        $locale = $user->preferredLocale();

        if ($request->cookie(self::COOKIE) !== $locale) {
            Cookie::queue(self::COOKIE, $locale, self::COOKIE_MINUTES);
        }
    }
}
