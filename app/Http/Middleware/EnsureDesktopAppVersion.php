<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses desktop app requests older than the configured minimum version. A missing or
 * malformed X-Chronos-App-Version counts as too old, because releases before the header
 * existed never send it. With no minimum configured, every request passes.
 */
class EnsureDesktopAppVersion
{
    public const string HEADER = 'X-Chronos-App-Version';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $minimumVersion = config('services.chronos_app.minimum_version');

        if (blank($minimumVersion)) {
            return $next($request);
        }

        $version = (string) $request->header(self::HEADER, '');

        if (Str::isMatch('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $version) && version_compare($version, $minimumVersion, '>=')) {
            return $next($request);
        }

        return response()->json([
            'message'         => 'This version of the Chronos desktop app is no longer supported. Update to continue.',
            'minimum_version' => $minimumVersion,
            'download_url'    => config('services.chronos_app.download_url'),
        ], Response::HTTP_UPGRADE_REQUIRED);
    }
}
