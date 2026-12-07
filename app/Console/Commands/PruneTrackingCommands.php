<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Models\TrackingCommand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Stancl\Tenancy\Database\TenantScope;

#[Signature('tracking-commands:prune')]
#[Description('Delete timer commands from AI assistants older than a day')]
class PruneTrackingCommands extends Command
{
    public function handle(): int
    {
        $pruned = TrackingCommand::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('created_at', '<=', now()->subDay()->format((new TrackingCommand())->getDateFormat()))
            ->delete();

        $this->info("Pruned {$pruned} timer command(s).");

        return self::SUCCESS;
    }
}
