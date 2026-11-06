<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Http\Client\Response;

readonly class TimeDoctorAuthorization
{
    /** @param list<TimeDoctorCompany> $companies */
    public function __construct(
        public string $userId,
        public ?string $email,
        public ?string $name,
        public array $companies,
    ) {}

    /** @throws TimeDoctorException */
    public static function fromResponse(Response $response): self
    {
        $data = $response->json('data');

        if (!is_array($data)) {
            throw TimeDoctorException::unexpectedResponse();
        }

        $rows = $data['companies'] ?? [];

        if (!is_array($rows)) {
            throw TimeDoctorException::unexpectedResponse();
        }

        $companies = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw TimeDoctorException::unexpectedResponse();
            }

            $companies[] = TimeDoctorCompany::fromArray($row);
        }

        return new self(
            TimeDoctorValue::id($data['id'] ?? null),
            TimeDoctorValue::nullableString($data['email'] ?? null),
            TimeDoctorValue::nullableString($data['name'] ?? null),
            $companies,
        );
    }

    public function company(string $companyId): ?TimeDoctorCompany
    {
        foreach ($this->companies as $company) {
            if ($company->id === $companyId) {
                return $company;
            }
        }

        return null;
    }

    public function isAdminOf(string $companyId): bool
    {
        return $this->company($companyId)?->isAdmin() ?? false;
    }
}
