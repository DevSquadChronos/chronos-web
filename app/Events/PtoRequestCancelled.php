<?php

declare(strict_types = 1);

namespace App\Events;

use App\Models\PtoRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PtoRequestCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public PtoRequest $ptoRequest) {}
}
