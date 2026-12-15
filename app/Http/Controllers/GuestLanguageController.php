<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Http\Requests\Api\UpdateLanguageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;

/**
 * Lets a guest pick the language of the public pages. Members keep the language saved on their profile.
 */
class GuestLanguageController
{
    public function __invoke(UpdateLanguageRequest $request): RedirectResponse
    {
        $language = $request->language()->value;

        App::setLocale($language);
        Cookie::queue(SetLocale::COOKIE, $language, SetLocale::COOKIE_MINUTES);

        return back();
    }
}
