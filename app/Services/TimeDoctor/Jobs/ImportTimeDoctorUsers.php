<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\FlushTimeDoctorRecording;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\StartTimeDoctorPhaseRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Makes every Time Doctor user a member of the organization, linking the ones that already exist by email. */
class ImportTimeDoctorUsers implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The import failed unexpectedly. Please try again.';

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function () use ($exception): void {
            $import = TimeDoctorImport::query()->find($this->importId);

            if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
                return;
            }

            $import->update([
                'status'      => TimeDoctorImportStatus::Failed,
                'last_error'  => $exception instanceof TimeDoctorException ? $exception->getMessage() : self::UNEXPECTED_FAILURE_MESSAGE,
                'finished_at' => now(),
            ]);
        });
    }

    public function handle(
        StartTimeDoctorImportPhase $startPhase,
        ResolveTimeDoctorConnection $resolveConnection,
        ResolveTimeDoctorToken $resolveToken,
        StartTimeDoctorPhaseRecording $startRecording,
        FlushTimeDoctorRecording $flushRecording,
        AttemptTimeDoctorRecord $attemptRecord,
        SkipTimeDoctorRecord $skipRecord,
    ): void {
        $import = $startPhase->handle($this->importId, TimeDoctorImportPhase::Users);

        if ($import === null) {
            return;
        }

        $connection = $resolveConnection->handle($import);
        $token      = $resolveToken->handle($connection);
        $recording  = $startRecording->handle($import, TimeDoctorImportPhase::Users);

        try {
            foreach (TimeDoctor::users()->list($token, $connection->company_id) as $page) {
                foreach ($page as $timeDoctorUser) {
                    $email = trim($timeDoctorUser->email ?? '');

                    if ($email === '') {
                        $skipRecord->handle($recording, $timeDoctorUser->id, __('Time Doctor user has no email.'), ['name' => $timeDoctorUser->name]);

                        continue;
                    }

                    $attemptRecord->handle(
                        $recording,
                        $timeDoctorUser->id,
                        fn(): TimeDoctorRecordOutcome => $this->importUser($timeDoctorUser, $email),
                        ['name'                       => $timeDoctorUser->name, 'email' => $email],
                    );
                }
            }
        } finally {
            $flushRecording->handle($recording);
        }
    }

    private function importUser(TimeDoctorUser $timeDoctorUser, string $email): TimeDoctorRecordOutcome
    {
        $alreadyLinked = OrganizationUser::query()
            ->where('organization_id', $this->organization->id)
            ->where('time_doctor_id', $timeDoctorUser->id)
            ->exists();

        if ($alreadyLinked) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $user = User::query()->where('email', $email)->first();

        if (!$user instanceof User) {
            $user = User::query()->create([
                'name'                    => $timeDoctorUser->name,
                'email'                   => $email,
                'current_organization_id' => $this->organization->id,
            ]);
        }

        $membership = OrganizationUser::query()->forMember($this->organization, $user)->first();

        if ($membership instanceof OrganizationUser) {
            if ($membership->time_doctor_id !== null) {
                throw new TimeDoctorRecordRejected(__('Member is already linked to another Time Doctor user.'));
            }

            $membership->time_doctor_id = $timeDoctorUser->id;
            $membership->save();

            return TimeDoctorRecordOutcome::Updated;
        }

        $this->organization->users()->attach($user, [
            'role_id'        => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $timeDoctorUser->id,
            'deactivated_at' => (!$timeDoctorUser->active || $timeDoctorUser->deletedAt instanceof CarbonImmutable) ? now() : null,
        ]);

        $user->refreshOrganizationPermissions($this->organization);

        return TimeDoctorRecordOutcome::Created;
    }
}
