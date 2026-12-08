<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure\Interfaces;

use App\Services\User\Domain\ContributorInvitation;

interface ContributorInvitationRepositoryInterface
{
    public function save(ContributorInvitation $invitation): void;

    /** @return list<ContributorInvitation> */
    public function recent(): array;

    public function lockByEmailAndHash(string $email, string $codeHash): ?ContributorInvitation;

    public function lockById(int $id): ?ContributorInvitation;

    /** @param callable(): bool $operation */
    public function transactional(callable $operation): bool;
}
