<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class WorklogsEndpoint extends Endpoint
{
    /**
     * Single, unpaginated request; rows live in `data[0]`. Check `isRunning()` on each entry.
     *
     * @return list<TimeDoctorWorklogEntry>
     *
     * @throws TimeDoctorException
     */
    public function list(string $token, string $companyId, string $userId, CarbonInterface $from, CarbonInterface $to): array
    {
        $response = $this->get('/api/1.0/activity/worklog', $token, [
            'company'            => $companyId,
            'user'               => $userId,
            'from'               => $this->formatDate($from),
            'to'                 => $this->formatDate($to),
            'task-project-names' => 'true',
        ]);

        return $this->mapRows($response->json('data.0'), TimeDoctorWorklogEntry::fromArray(...));
    }

    private function formatDate(CarbonInterface $date): string
    {
        return CarbonImmutable::instance($date)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
