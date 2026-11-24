<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Models\McpOAuthConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Client;
use Laravel\Passport\Token;
use Stancl\Tenancy\Database\TenantScope;

/**
 * Disconnects one AI assistant from a person's account. Its tokens are
 * deleted, not just revoked: Passport treats a missing token as revoked, and
 * the refresh tokens go with them. Connecting it again may pick another
 * organization. Other people using the same client keep their connection.
 */
class RevokeMcpOAuthConnection
{
    public function handle(User $user, Client $client): void
    {
        DB::transaction(function () use ($user, $client): void {
            AuthCode::query()->where('user_id', $user->id)->whereBelongsTo($client)->delete();
            Token::query()->where('user_id', $user->id)->whereBelongsTo($client)->delete();
            McpOAuthConnection::query()->withoutGlobalScope(TenantScope::class)->whereBelongsTo($user)->whereBelongsTo($client)->delete();
        });
    }
}
