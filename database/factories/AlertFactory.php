<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Alert> */
class AlertFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'name'            => Str::headline(fake()->unique()->slug(2)) . ' check-in',
            'type'            => AlertType::Hourly,
            'every_hours'     => '1.0',
            'project_ids'     => [],
            'audience'        => AlertAudience::Everyone,
            'role_ids'        => [],
            'member_ids'      => [],
            'recipients'      => [AlertRecipient::Member],
            'message'         => 'You have added {hours} to {task}. Check the description is still accurate.',
            'active'          => true,
        ];
    }

    public function hourly(float $everyHours = 1): static
    {
        return $this->state(fn() => [
            'type'             => AlertType::Hourly,
            'every_hours'      => $everyHours,
            'thresholds'       => null,
            'idle_percent'     => null,
            'idle_after_hours' => null,
            'message'          => 'You have added {hours} to {task}. Check the description is still accurate.',
        ]);
    }

    /** @param array<int, int> $thresholds */
    public function estimate(array $thresholds = [50, 80, 100]): static
    {
        return $this->state(fn() => [
            'type'             => AlertType::Estimate,
            'every_hours'      => null,
            'thresholds'       => $thresholds,
            'idle_percent'     => null,
            'idle_after_hours' => null,
            'message'          => 'You have used {percent} of the {estimate} estimate for {task}.',
        ]);
    }

    public function idle(int $percent = 20, float $afterHours = 2): static
    {
        return $this->state(fn() => [
            'type'             => AlertType::Idle,
            'every_hours'      => null,
            'thresholds'       => null,
            'idle_percent'     => $percent,
            'idle_after_hours' => $afterHours,
            'message'          => 'Your idle time today is {idle}. Pause the timer when you step away.',
        ]);
    }

    public function translated(): static
    {
        return $this->state(fn() => [
            'name_translations'    => ['pt' => 'Verificação de horas', 'es' => 'Revisión de horas'],
            'message_translations' => [
                'pt' => 'Você registrou {hours} em {task}. Confira se a descrição ainda está correta.',
                'es' => 'Has registrado {hours} en {task}. Comprueba que la descripción sigue siendo correcta.',
            ],
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn() => ['active' => false]);
    }

    public function forProjects(Project ...$projects): static
    {
        return $this->state(fn() => ['project_ids' => array_map(fn(Project $project) => $project->id, $projects)]);
    }

    public function forTeams(Role ...$roles): static
    {
        return $this->state(fn() => [
            'audience' => AlertAudience::Teams,
            'role_ids' => array_map(fn(Role $role) => $role->id, $roles),
        ]);
    }

    public function forPeople(User ...$users): static
    {
        return $this->state(fn() => [
            'audience'   => AlertAudience::People,
            'member_ids' => array_map(fn(User $user) => $user->id, $users),
        ]);
    }

    public function notifying(AlertRecipient ...$recipients): static
    {
        return $this->state(fn() => ['recipients' => $recipients]);
    }
}
