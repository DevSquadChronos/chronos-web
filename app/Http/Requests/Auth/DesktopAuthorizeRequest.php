<?php

declare(strict_types = 1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class DesktopAuthorizeRequest extends FormRequest
{
    /**
     * An impersonation session must never mint a desktop token: it would hand a
     * support tool's reach a 30-day credential that outlives the session it came
     * from. The session key is the only tell — `ImpersonateMiddleware` has
     * already swapped `$request->user()` with `onceUsingId`, so the user object
     * looks exactly like the impersonated member's.
     *
     * This is an authorization question, not a validation one, so it belongs
     * here, and Laravel runs it before the rules below.
     *
     * No #[\Override] on this one: FormRequest does not declare authorize(), it
     * only checks whether the method exists.
     */
    public function authorize(): bool
    {
        return !$this->session()->has('impersonate');
    }

    /**
     * The desktop client proves it started the attempt with PKCE, so the
     * challenge must be a base64url SHA-256 digest (always 43 unpadded
     * characters) and the redirect target must match the one configured
     * destination exactly — a prefix check would accept chronos-app://evil/callback.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'state'                 => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9\-._~]+$/'],
            'code_challenge'        => ['required', 'string', 'size:43', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'code_challenge_method' => ['required', 'in:S256'],
            'redirect_uri'          => ['required', 'string', 'in:' . config('services.chronos_app.callback_uri')],
        ];
    }

    #[\Override]
    protected function failedAuthorization(): void
    {
        throw new HttpResponseException($this->refusal('impersonating'));
    }

    #[\Override]
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException($this->refusal('invalid_request'));
    }

    /**
     * A refused authorization request is a dead end, not something to send back
     * to a form: there is no form, and a redirect would hand the caller a URL to
     * follow. The browser gets the error page and a 400, and the reason is never
     * itemised — the response cannot be used to probe the rules.
     */
    private function refusal(string $error): Response
    {
        return Inertia::render('auth/desktop-authorized', [
            'email'       => null,
            'callbackUrl' => null,
            'error'       => $error,
        ])->toResponse($this)->setStatusCode(400);
    }
}
