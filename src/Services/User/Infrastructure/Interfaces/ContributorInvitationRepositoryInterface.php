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

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
