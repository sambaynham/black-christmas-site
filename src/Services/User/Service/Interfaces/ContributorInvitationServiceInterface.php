<?php

declare(strict_types=1);

namespace App\Services\User\Service\Interfaces;

use App\Services\User\Domain\ContributorInvitation;
use App\Services\User\Domain\ContributorInvitationRequest;
use App\Services\User\Domain\Dto\IssuedContributorInvitationDto;
use SensitiveParameter;

interface ContributorInvitationServiceInterface
{
    public function issue(string $email): ?IssuedContributorInvitationDto;

    public function requestInvitation(string $email): void;

    /** @return list<ContributorInvitationRequest> */
    public function pendingRequests(): array;

    /** @return list<ContributorInvitationRequest> */
    public function blockedEmails(): array;

    public function approveRequest(int $id): ?IssuedContributorInvitationDto;

    public function denyRequest(int $id): bool;

    /** @return list<ContributorInvitation> */
    public function recent(): array;

    public function register(
        string $email,
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $password,
    ): bool;

    public function revoke(int $id): bool;
}
