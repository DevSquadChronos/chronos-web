<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\UpdateUserLanguage;
use App\Http\Requests\Api\UpdateLanguageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;

class LanguageController
{
    public function update(UpdateLanguageRequest $request, UpdateUserLanguage $updateUserLanguage): RedirectResponse
    {
        $language = $request->language();

        $updateUserLanguage->handle($request->user(), $language);

        App::setLocale($language->value);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Language updated.')]);

        return to_route('language.edit');
    }
}
