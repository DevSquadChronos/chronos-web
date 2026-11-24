<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Passport\Client;

/**
 * AI assistants register a client each time someone starts connecting one.
 * A client with no codes or tokens left after a day was never connected, or
 * its connection ended and passport:purge removed its tokens.
 */
#[Signature('mcp:prune-oauth-clients')]
#[Description('Delete OAuth clients of AI assistants that have no codes or tokens left')]
class PruneMcpOAuthClients extends Command
{
    public function handle(): int
    {
        $pruned = Client::query()
            ->whereNull('owner_id')
            ->where('created_at', '<', now()->subDay())
            ->whereDoesntHave('authCodes')
            ->whereDoesntHave('tokens')
            ->delete();

        $this->info("Pruned {$pruned} OAuth client(s).");

        return self::SUCCESS;
    }
}
