<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\SigningKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ValidatePayloadSignature
{
    private const SIGNED_TEXT_FIELDS = ['captured_at', 'client_id', 'display_index'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $bodyType = 'json'): Response
    {
        $failure = $this->failureCode($request, $bodyType);

        if ($failure === null) {
            return $next($request);
        }

        $this->logRejection($request, $failure['code']);

        if (config('signing.enforce')) {
            return $this->reject($failure['code'], $failure['status']);
        }

        return $next($request);
    }

    /**
     * @return array{code: string, status: int}|null
     */
    private function failureCode(Request $request, string $bodyType): ?array
    {
        $signature = $request->header('X-Signature');

        if (!is_string($signature) || $signature === '') {
            return ['code' => 'signature_missing', 'status' => 400];
        }

        $key = $this->currentKey($request);

        if ($key === null) {
            return ['code' => 'signature_key_outdated', 'status' => 409];
        }

        $expected = 'v1=' . hash_hmac('sha256', $this->signedString($request, $bodyType), $key);

        if (!hash_equals($expected, $signature)) {
            return ['code' => 'signature_invalid', 'status' => 400];
        }

        return null;
    }

    private function currentKey(Request $request): ?string
    {
        $keyId = $request->header('X-Signature-Key-Id');

        $signingKey = SigningKey::query()->where('user_id', $request->user()->getAuthIdentifier())->first();

        if (!is_string($keyId) || !$signingKey instanceof SigningKey || !hash_equals($signingKey->key_id, $keyId)) {
            return null;
        }

        return $signingKey->keyBytes();
    }

    private function signedString(Request $request, string $bodyType): string
    {
        return implode("\n", [
            'v1',
            $request->getMethod(),
            Str::before($request->getRequestUri(), '?'),
            $bodyType === 'screenshot' ? $this->screenshotBodyDigest($request) : $this->jsonBodyDigest($request),
        ]);
    }

    private function jsonBodyDigest(Request $request): string
    {
        return hash('sha256', $request->getContent());
    }

    private function screenshotBodyDigest(Request $request): string
    {
        $fields = [];

        foreach (self::SIGNED_TEXT_FIELDS as $name) {
            $value = $request->post($name);

            $fields[$name] = is_scalar($value) ? "{$name}={$value}" : "{$name}=";
        }

        ksort($fields);

        $image = $request->file('image');

        $imageHash = $image !== null && !is_array($image) && $image->getRealPath() !== false
            ? (string) hash_file('sha256', $image->getRealPath())
            : 'missing';

        return hash('sha256', implode("\n", [...array_values($fields), "image_sha256={$imageHash}"]));
    }

    private function logRejection(Request $request, string $code): void
    {
        $keyId = $request->header('X-Signature-Key-Id');

        Log::warning('Payload signature rejected', array_filter([
            'code'     => $code,
            'user_id'  => $request->user()->getAuthIdentifier(),
            'endpoint' => $request->route()?->getName(),
            'key_id'   => is_string($keyId) ? Str::limit((string) preg_replace('/[^\x20-\x7E]/', '', $keyId), 64, '') : null,
            'enforced' => (bool) config('signing.enforce'),
        ], fn(mixed $value): bool => $value !== null));
    }

    private function reject(string $code, int $status): Response
    {
        return response()->json(['code' => $code], $status);
    }
}
