<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Requests\Api\Auth\UpdatePreferencesRequest;
use App\Http\Resources\Api\Auth\PreferencesResource;
use App\Models\MemberPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class UpdatePreferencesController
{
    /**
     * Merge the validated partial update into the member's preferences.
     *
     * A member without a row only gets one once a value differs from the defaults.
     */
    public function __invoke(UpdatePreferencesRequest $request): JsonResponse
    {
        $columns = Arr::mapWithKeys(
            Arr::dot($request->validated()),
            fn(bool | int $value, string $key): array => [str_replace('.', '_', $key) => $value],
        );

        $preference = MemberPreference::query()
            ->firstOrNew(['user_id' => $request->user()->id])
            ->syncOriginal()
            ->fill($columns);

        if ($preference->isDirty()) {
            $preference->save();
        }

        return response()->json(new PreferencesResource($preference));
    }
}
