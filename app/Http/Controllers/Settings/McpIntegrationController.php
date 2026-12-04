<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Mcp\CreateMcpToken;
use App\Actions\Mcp\ResolveMcpIntegration;
use App\Actions\Mcp\RevokeMcpOAuthConnection;
use App\Actions\Mcp\RevokeMcpToken;
use App\Http\Requests\Settings\ManageMcpTokenRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Client;

class McpIntegrationController
{
    public function show(Request $request, ResolveMcpIntegration $resolveMcpIntegration): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('organization-settings/mcp-integration', [
            'mcp' => [
                ...$resolveMcpIntegration->handle($user, $organization),
                'canManage' => !$request->session()->has('impersonate'),
            ],
        ]);
    }

    public function store(ManageMcpTokenRequest $request, CreateMcpToken $createMcpToken): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        Inertia::flash('mcpToken', $createMcpToken->handle($user, $organization)->plainTextToken);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token created')]);

        return back();
    }

    public function destroy(ManageMcpTokenRequest $request, RevokeMcpToken $revokeMcpToken): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $revokeMcpToken->handle($user, $organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token revoked')]);

        return back();
    }

    public function destroyConnection(ManageMcpTokenRequest $request, string $client, RevokeMcpOAuthConnection $revokeMcpOAuthConnection): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $connection = Client::query()
            ->whereKey($client)
            ->whereHas('tokens', fn(Builder $query): Builder => $query->where('user_id', $user->id))
            ->firstOrFail();

        $revokeMcpOAuthConnection->handle($user, $connection);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name disconnected', ['name' => $connection->name])]);

        return back();
    }
}
