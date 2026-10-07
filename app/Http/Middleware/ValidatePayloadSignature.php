<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\SigningKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ValidatePayloadSignature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $failure = $this->failureCode($request);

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
    private function failureCode(Request $request): ?array
    {
        $signature = $request->header('X-Signature');

        if (!is_string($signature) || $signature === '') {
            return ['code' => 'signature_missing', 'status' => 400];
        }

        $key = $this->currentKey($request);

        if ($key === null) {
            return ['code' => 'signature_key_outdated', 'status' => 409];
        }

        $expected = 'v1=' . hash_hmac('sha256', $this->signedString($request), $key);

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

    private function signedString(Request $request): string
    {
        return implode("\n", [
            'v1',
            $request->getMethod(),
            Str::before($request->getRequestUri(), '?'),
            $this->bodyDigest($request),
        ]);
    }

    private function bodyDigest(Request $request): string
    {
        return $this->isMultipart($request)
            ? $this->multipartDigest($request)
            : hash('sha256', $request->getContent());
    }

    private function isMultipart(Request $request): bool
    {
        return str_starts_with((string) $request->header('Content-Type'), 'multipart/') || $request->allFiles() !== [];
    }

    private function multipartDigest(Request $request): string
    {
        $fields = Arr::dot($request->post());
        $files  = Arr::dot($request->allFiles());

        ksort($fields, SORT_STRING);
        ksort($files, SORT_STRING);

        $lines = [];

        foreach ($fields as $name => $value) {
            $lines[] = $name . '=' . (is_scalar($value) ? $value : '');
        }

        foreach ($files as $name => $file) {
            $hash = $file instanceof UploadedFile && $file->getRealPath() !== false
                ? (string) hash_file('sha256', $file->getRealPath())
                : 'missing';

            $lines[] = "{$name}_sha256={$hash}";
        }

        return hash('sha256', implode("\n", $lines));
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
