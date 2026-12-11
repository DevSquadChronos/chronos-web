<?php

declare(strict_types = 1);

namespace App\Exceptions\Handlers;

use App\Enums\Language;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Inertia\ExceptionResponse;

/**
 * Renders the Chronos error page for failed browser requests.
 *
 * API and MCP calls, OAuth discovery, JSON requests and third-party tooling
 * (Telescope, Horizon, Log Viewer, health check, broadcasting) keep their
 * default responses. The OAuth consent page shows its own messages.
 */
class RenderErrorPage
{
    /** Statuses that get the Chronos error page. */
    private const array STATUSES = [403, 404, 419, 429, 500, 503];

    public function __invoke(ExceptionResponse $response): ?ExceptionResponse
    {
        $status = $response->statusCode();

        if (!in_array($status, self::STATUSES, true) || $this->isExcluded($response)) {
            return null;
        }

        if ($status >= 500 && config('app.debug')) {
            return null;
        }

        return $response->render('errors/error', [
            'status'  => $status,
            'locale'  => $this->locale($response->request),
            'message' => $this->messageFor($response, $status),
        ]);
    }

    /** The shared `locale` prop is missing when the error is thrown early, so it is read from the plain language cookie. */
    private function locale(Request $request): string
    {
        $cookie = $request->cookie(SetLocale::COOKIE);

        return (Language::tryFrom(is_string($cookie) ? $cookie : '') ?? Language::default())->value;
    }

    /**
     * A 403 raised with a deliberate reason (e.g. a policy denial message)
     * keeps that reason; Laravel's stock text is replaced by the page copy.
     */
    private function messageFor(ExceptionResponse $response, int $status): ?string
    {
        if ($status !== 403) {
            return null;
        }

        $message = $response->exception->getMessage();

        return $message === '' || $message === 'This action is unauthorized.' ? null : $message;
    }

    private function isExcluded(ExceptionResponse $response): bool
    {
        $request = $response->request;

        if (!$request->inertia() && !$request->acceptsHtml()) {
            return true;
        }

        return $request->is($this->excludedPaths());
    }

    /** @return list<string> */
    private function excludedPaths(): array
    {
        $paths = ['api', 'api/*', 'mcp', 'mcp/*', '.well-known/*', 'oauth/*', 'up', 'broadcasting/*', 'log-viewer', 'log-viewer/*'];

        foreach ([config('telescope.path'), config('horizon.path')] as $toolPath) {
            if (is_string($toolPath)) {
                array_push($paths, $toolPath, "{$toolPath}/*");
            }
        }

        return $paths;
    }
}
