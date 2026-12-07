<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveTimeboxRequest;
use App\Http\Resources\Api\TimeboxResource;
use App\Models\Organization;
use App\Models\Timebox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class StoreTimeboxController
{
    public function __invoke(SaveTimeboxRequest $request, Organization $organization): JsonResponse
    {
        try {
            $timebox = Timebox::query()->create([
                ...$request->validated(),
                'user_id' => $request->user()->id,
                'task_id' => $request->task()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['task_id' => __(SaveTimeboxRequest::ALREADY_EXISTS)]);
        }

        return response()->json(['timebox' => TimeboxResource::make($timebox)], 201);
    }
}
