<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;

test('logout revokes the current token and it then fails on me', function () {
    $user  = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $logoutResponse = $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/auth/logout');
    $logoutResponse->assertOk();

    Auth::forgetGuards();

    $meResponse = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/auth/me');
    $meResponse->assertStatus(401);
});
