<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Enums\QueuePriority;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Queue(QueuePriority::LongTimeout->value)]
class ImportCsvRow implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @param array<int, string> $row */
    public function __construct(
        public array $row
    ) {}

    public function handle(): void
    {
        User::updateOrInsert(
            ['email' => $this->row[1]],
            [
                'name'              => $this->row[0],
                'password'          => bcrypt($this->row[2]),
                'remember_token'    => $this->row[3],
                'email_verified_at' => $this->row[4],
            ]
        );
    }
}
