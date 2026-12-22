<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Reports\BuildEstimatesReport;
use App\Actions\Reports\WriteEstimatesCsv;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\EstimateGroup;
use App\Enums\QueueConnection;
use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\EstimatesExportFailed;
use App\Notifications\EstimatesExportReady;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

class ExportEstimatesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public readonly Organization $organization,
        public readonly User $user,
        public readonly ReportQueryDTO $query,
        public readonly EstimateGroup $group,
        public readonly string $uuid,
    ) {
        $this->onConnection(QueueConnection::LongTimeout->value);
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public static function path(Organization $organization, string $uuid): string
    {
        return "exports/{$organization->getTenantKey()}/estimates/$uuid.csv";
    }

    public function handle(BuildEstimatesReport $buildEstimatesReport, WriteEstimatesCsv $writeEstimatesCsv): void
    {
        $path   = self::path($this->organization, $this->uuid);
        $buffer = tmpfile();

        throw_if($buffer === false, RuntimeException::class, 'Unable to open a temporary file for the estimates export.');

        $locale = App::getLocale();

        App::setLocale($this->user->preferredLocale());

        try {
            $writeEstimatesCsv->handle($buildEstimatesReport->handle($this->query, $this->group), $buffer);
        } finally {
            App::setLocale($locale);
        }

        rewind($buffer);
        Storage::writeStream($path, $buffer);
        fclose($buffer);

        $expiresAt = now()->addDays((int) config('reports.estimates_export.link_days'));

        $this->user->notify(new EstimatesExportReady(
            URL::temporarySignedRoute('reports.estimates.download', $expiresAt, [
                'organization' => $this->organization->slug,
                'export'       => $this->uuid,
                'group'        => $this->group->value,
                'user'         => $this->user->id,
            ]),
            $expiresAt,
        ));

        dispatch(fn() => Storage::delete($path))->onQueue(QueuePriority::LowPriority->value)->delay($expiresAt);
    }

    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function (): void {
            Storage::delete(self::path($this->organization, $this->uuid));

            $this->user->notify(new EstimatesExportFailed($this->organization));
        });
    }
}
