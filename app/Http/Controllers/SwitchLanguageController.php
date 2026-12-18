<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Users\UpdateUserLanguage;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Api\UpdateLanguageRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;

/**
 * The language switch on the public pages. A guest's choice is kept in the language cookie;
 * a signed-in member's choice is also saved on their profile, like the settings page does.
 */
class SwitchLanguageController
{
    public function __invoke(UpdateLanguageRequest $request, UpdateUserLanguage $updateUserLanguage): RedirectResponse
    {
        $language = $request->language();
        $user     = $request->user();

        if ($user instanceof User) {
            $updateUserLanguage->handle($user, $language);
        }

        App::setLocale($language->value);
        Cookie::queue(SetLocale::COOKIE, $language->value, SetLocale::COOKIE_MINUTES);

        return back();
    }
}
