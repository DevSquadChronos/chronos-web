<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Models\McpOAuthConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Passport\Client;

/**
 * AI assistants register a public client (no owner, no secret) each time
 * someone starts connecting one. Such a client with no codes, no tokens and
 * no connection after a day was never used. A client that reached an
 * organization is kept even after its tokens expire, so the assistant can
 * sign in again with the client_id it stored.
 */
#[Signature('mcp:prune-oauth-clients')]
#[Description('Delete OAuth clients of AI assistants that have no codes or tokens left')]
class PruneMcpOAuthClients extends Command
{
    public function handle(): int
    {
        $pruned = Client::query()
            ->whereNull('owner_id')
            ->whereNull('secret')
            ->where('created_at', '<', now()->subDay())
            ->whereDoesntHave('authCodes')
            ->whereDoesntHave('tokens')
            ->whereNotIn('id', McpOAuthConnection::query()->select('client_id'))
            ->delete();

        $this->info("Pruned {$pruned} OAuth client(s).");

        return self::SUCCESS;
    }
}
