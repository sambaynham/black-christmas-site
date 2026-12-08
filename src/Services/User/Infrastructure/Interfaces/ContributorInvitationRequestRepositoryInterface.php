<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure\Interfaces;

use App\Services\User\Domain\ContributorInvitationRequest;
use App\Services\User\Domain\ContributorInvitationRequestStatusEnum;

interface ContributorInvitationRequestRepositoryInterface
{
    public function save(ContributorInvitationRequest $request): void;

    public function findByEmail(string $email): ?ContributorInvitationRequest;

    public function lockByEmail(string $email): ?ContributorInvitationRequest;

    public function lockById(int $id): ?ContributorInvitationRequest;

    /** @return list<ContributorInvitationRequest> */
    public function findByStatus(ContributorInvitationRequestStatusEnum $status): array;
}
