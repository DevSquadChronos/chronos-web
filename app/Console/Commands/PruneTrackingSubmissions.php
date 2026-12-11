<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Models\TrackingSubmission;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Stancl\Tenancy\Database\TenantScope;

#[Signature('tracking-submissions:prune')]
#[Description('Delete processed and failed tracking submissions older than their retention window')]
class PruneTrackingSubmissions extends Command
{
    public function handle(): int
    {
        $pruned = TrackingSubmission::query()
            ->withoutGlobalScope(TenantScope::class)
            ->pastRetention()
            ->delete();

        $this->info("Pruned {$pruned} tracking submission(s).");

        return self::SUCCESS;
    }
}
