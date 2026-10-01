<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Actions\Tracking\DeleteScreenshot;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteScreencasts
{
    public function __construct(private readonly DeleteScreenshot $deleteScreenshot) {}

    /** @param array<int, int> $ids */
    public function handle(User $actor, array $ids): void
    {
        $screenshots = Screenshot::query()->with('timeEntry')->whereIn('id', $ids)->get();

        foreach ($screenshots as $screenshot) {
            abort_unless(Gate::forUser($actor)->allows('manage', $screenshot), 404);
        }

        DB::transaction(function () use ($screenshots): void {
            foreach ($screenshots as $screenshot) {
                $this->deleteScreenshot->handle($screenshot);
            }
        });
    }
}
