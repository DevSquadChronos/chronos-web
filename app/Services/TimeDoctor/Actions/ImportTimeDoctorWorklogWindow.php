<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\TimeDoctorImportRecorder;
use App\Services\TimeDoctor\TimeDoctorService;
use Carbon\CarbonImmutable;

class ImportTimeDoctorWorklogWindow
{
    public function __construct(
        private readonly TimeDoctorService $service,
        private readonly ResolveTimeDoctorToken $resolveToken,
        private readonly RefreshTimeDoctorToken $refreshToken,
        private readonly FailTimeDoctorImport $failImport,
        private readonly FailTimeDoctorWorklogWindow $failWindow,
        private readonly FinishTimeDoctorWorklogWindow $finishWindow,
        private readonly ImportTimeDoctorWorklogEntry $writeEntry,
    ) {}

    /** @throws TimeDoctorRetryableException the job releases and the window stays pending */
    public function handle(int $importId, int $windowId): void
    {
        $import = TimeDoctorImport::query()->find($importId);
        $window = TimeDoctorImportWindow::query()->where('time_doctor_import_id', $importId)->find($windowId);

        if (!$import instanceof TimeDoctorImport || $import->isFinished() || !$window instanceof TimeDoctorImportWindow) {
            return;
        }

        if ($window->status === TimeDoctorImportWindowStatus::Done) {
            // A retry after the window was written but before the import moved on must still move it on.
            $this->finishWindow->handle($import);

            return;
        }

        $window->increment('attempts');

        $connection = $import->connection;

        if (!$connection instanceof TimeDoctorConnection || !$connection->credentialsAreStored()) {
            $this->failImport->handle($import, __('The Time Doctor credentials are no longer stored. Reconnect Time Doctor and resume the import.'));

            return;
        }

        $userId = OrganizationUser::query()
            ->where('organization_id', $import->organization_id)
            ->where('time_doctor_id', $window->time_doctor_user_id)
            ->value('user_id');

        $starter = $import->startedBy;

        if (!is_numeric($userId) || !$starter instanceof User) {
            $this->failWindow->handle($import, $window, __('The Time Doctor user is no longer linked to a member.'));

            return;
        }

        $entries = $this->fetch($import, $window, $connection);

        if ($entries === null) {
            return;
        }

        $recorder = TimeDoctorImportRecorder::forWindow($import, $window);

        try {
            foreach ($entries as $entry) {
                if ($entry->isRunning()) {
                    continue;
                }

                $recorder->attempt(
                    ImportTimeDoctorWorklogEntry::keyFor($entry),
                    fn() => $this->writeEntry->handle($starter, (int) $userId, $entry, $recorder),
                    $this->writeEntry->context($entry),
                );
            }
        } finally {
            $recorder->flush();
        }

        $window->update(['status' => TimeDoctorImportWindowStatus::Done, 'last_error' => null]);

        $this->finishWindow->handle($import);
    }

    /**
     * Logging in again after an expired token fails the whole import when the login itself fails;
     * a failing fetch only fails this window. Null means the failure was already handled.
     *
     * @return ?list<TimeDoctorWorklogEntry>
     *
     * @throws TimeDoctorRetryableException
     */
    private function fetch(TimeDoctorImport $import, TimeDoctorImportWindow $window, TimeDoctorConnection $connection): ?array
    {
        try {
            $token = $this->resolveToken->handle($connection);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorException $exception) {
            $this->failImport->handle($import, $exception->getMessage());

            return null;
        }

        try {
            return $this->request($connection, $window, $token);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorTokenExpiredException) {
            // Log in again below.
        } catch (TimeDoctorException $exception) {
            $this->failWindow->handle($import, $window, $exception->getMessage());

            return null;
        }

        try {
            $token = $this->refreshToken->handle($connection);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorException $exception) {
            $this->failImport->handle($import, $exception->getMessage());

            return null;
        }

        try {
            return $this->request($connection, $window, $token);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorException $exception) {
            $this->failWindow->handle($import, $window, $exception->getMessage());

            return null;
        }
    }

    /**
     * @return list<TimeDoctorWorklogEntry>
     *
     * @throws TimeDoctorException
     */
    private function request(TimeDoctorConnection $connection, TimeDoctorImportWindow $window, string $token): array
    {
        $from = CarbonImmutable::parse($window->starts_on->toDateString(), 'UTC')->startOfDay();
        $to   = CarbonImmutable::parse($window->ends_on->toDateString(), 'UTC')->addDay()->startOfDay();

        return $this->service->worklog($token, $connection->company_id, $window->time_doctor_user_id, $from, $to->isFuture() ? now() : $to);
    }
}
