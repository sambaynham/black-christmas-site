<?php

declare(strict_types=1);

namespace App\Services\User\Service\Interfaces;

use App\Services\User\Domain\ContributorInvitation;
use SensitiveParameter;

interface ContributorInvitationServiceInterface
{
    public function issue(string $email): string;

    /** @return list<ContributorInvitation> */
    public function recent(): array;

    public function register(
        string $email,
        #[SensitiveParameter] string $code,
        #[SensitiveParameter] string $password,
    ): bool;

    public function revoke(int $id): bool;
}
