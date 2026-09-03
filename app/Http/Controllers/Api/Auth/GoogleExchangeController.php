<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\ResolveGoogleUser;
use App\Http\Requests\Api\Auth\GoogleExchangeRequest;
use App\Http\Resources\Api\Auth\MemberResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Throwable;

class GoogleExchangeController
{
    private const string CALLBACK_URI = 'dtt-app://auth/callback';

    public function __construct(private readonly ResolveGoogleUser $resolveGoogleUser) {}

    public function redirect(Request $request): RedirectResponse
    {
        session(['dtt_app_google_state' => $request->query('state')]);

        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('google');

        return $provider
            ->redirectUrl(config('services.google.app_redirect'))
            ->scopes(['openid', 'email', 'profile'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = session()->pull('dtt_app_google_state');

        if ($request->has('error')) {
            return $this->redirectWithError('cancelled', $state);
        }

        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('google');

        try {
            $googleUser = $provider
                ->redirectUrl(config('services.google.app_redirect'))
                ->user();
        } catch (Throwable $e) {
            report($e);

            return $this->redirectWithError('cancelled', $state);
        }

        try {
            $user = $this->resolveGoogleUser->handle($googleUser, createIfMissing: false);
        } catch (Throwable $e) {
            report($e);

            return $this->redirectWithError('cancelled', $state);
        }

        if (!$user instanceof User) {
            return $this->redirectWithError('no_account', $state);
        }

        $code = Str::random(64);

        Cache::put($code, ['user_id' => $user->id, 'state' => $state], now()->addMinutes(2));

        return redirect()->away(self::CALLBACK_URI . '?' . http_build_query([
            'code'  => $code,
            'state' => $state,
        ]));
    }

    public function exchange(GoogleExchangeRequest $request): JsonResponse
    {
        /** @var array{user_id: int, state: mixed}|null $entry */
        $entry = Cache::pull($request->string('code')->toString());

        if ($entry === null) {
            return response()->json(['error' => 'invalid_or_expired_code'], 400);
        }

        $user = User::query()->find($entry['user_id']);

        if (!$user instanceof User) {
            return response()->json(['error' => 'invalid_or_expired_code'], 400);
        }

        $token = $user->createToken('dtt-app')->plainTextToken;

        return response()->json([
            'token'  => $token,
            'member' => new MemberResource($user),
        ]);
    }

    private function redirectWithError(string $error, mixed $state): RedirectResponse
    {
        return redirect()->away(self::CALLBACK_URI . '?' . http_build_query([
            'error' => $error,
            'state' => $state,
        ]));
    }
}
