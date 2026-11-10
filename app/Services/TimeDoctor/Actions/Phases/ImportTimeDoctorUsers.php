<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

class ImportTimeDoctorUsers implements ImportsTimeDoctorPhase
{
    public function __construct(
        private readonly AttemptTimeDoctorRecord $attemptRecord,
        private readonly SkipTimeDoctorRecord $skipRecord,
    ) {}

    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecording $recording): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        foreach (TimeDoctor::users()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorUser) {
                $email = trim($timeDoctorUser->email ?? '');

                if ($email === '') {
                    $this->skipRecord->handle($recording, $timeDoctorUser->id, __('Time Doctor user has no email.'), ['name' => $timeDoctorUser->name]);

                    continue;
                }

                $this->attemptRecord->handle(
                    $recording,
                    $timeDoctorUser->id,
                    fn(): TimeDoctorRecordOutcome => $this->importOne($organization, $timeDoctorUser, $email),
                    ['name'                       => $timeDoctorUser->name, 'email' => $email],
                );
            }
        }
    }

    private function importOne(Organization $organization, TimeDoctorUser $timeDoctorUser, string $email): TimeDoctorRecordOutcome
    {
        $alreadyLinked = OrganizationUser::query()
            ->where('organization_id', $organization->id)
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
                'current_organization_id' => $organization->id,
            ]);
        }

        $membership = OrganizationUser::query()->forMember($organization, $user)->first();

        if ($membership instanceof OrganizationUser) {
            if ($membership->time_doctor_id !== null) {
                throw new TimeDoctorRecordRejected(__('Member is already linked to another Time Doctor user.'));
            }

            $membership->time_doctor_id = $timeDoctorUser->id;
            $membership->save();

            return TimeDoctorRecordOutcome::Updated;
        }

        $organization->users()->attach($user, [
            'role_id'        => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $timeDoctorUser->id,
            'deactivated_at' => (!$timeDoctorUser->active || $timeDoctorUser->deletedAt instanceof CarbonImmutable) ? now() : null,
        ]);

        $user->refreshOrganizationPermissions($organization);

        return TimeDoctorRecordOutcome::Created;
    }
}
