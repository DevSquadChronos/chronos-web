<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Step 1: links Time Doctor users to members by email, creating the missing ones, then queues the projects step. */
class ImportTimeDoctorUsers extends ImportTimeDoctorStep
{
    /**
     * @throws Throwable
     */
    public function handle(EnsureFreshTimeDoctorToken $ensureToken): void
    {
        $connection = TimeDoctorConnection::query()->firstOrFail();
        $token      = $this->tokenFor($connection, $ensureToken);

        $this->working(TimeDoctorImportEntity::User);

        foreach (TimeDoctor::users()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorUser) {
                $email = trim($timeDoctorUser->email ?? '');

                if ($email === '') {
                    $this->report()->skip(TimeDoctorImportEntity::User, $timeDoctorUser->id, __('Time Doctor user has no email.'), ['name' => $timeDoctorUser->name]);

                    continue;
                }

                $this->report()->record(TimeDoctorImportEntity::User, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importUser($timeDoctorUser, $email)));
            }
        }

        $this->batch()?->add(new ImportTimeDoctorProjects($this->organization));
    }

    protected function failedEntity(): TimeDoctorImportEntity
    {
        return TimeDoctorImportEntity::User;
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
            return $this->linkMembership($membership, $timeDoctorUser, $email);
        }

        $this->organization->users()->attach($user, [
            'role_id'        => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $timeDoctorUser->id,
            'deactivated_at' => (!$timeDoctorUser->active || $timeDoctorUser->deletedAt instanceof CarbonImmutable) ? now() : null,
        ]);

        $user->refreshOrganizationPermissions($this->organization);

        return TimeDoctorRecordOutcome::Created;
    }

    /** Links an existing membership, unless it is already linked to another Time Doctor user. */
    private function linkMembership(OrganizationUser $membership, TimeDoctorUser $timeDoctorUser, string $email): TimeDoctorRecordOutcome
    {
        if (!is_null($membership->time_doctor_id)) {
            $this->report()->fail(TimeDoctorImportEntity::User, $timeDoctorUser->id, __('Member is already linked to another Time Doctor user.'), ['name' => $timeDoctorUser->name, 'email' => $email]);

            return TimeDoctorRecordOutcome::Unchanged;
        }

        $membership->time_doctor_id = $timeDoctorUser->id;
        $membership->save();

        return TimeDoctorRecordOutcome::Updated;
    }
}
