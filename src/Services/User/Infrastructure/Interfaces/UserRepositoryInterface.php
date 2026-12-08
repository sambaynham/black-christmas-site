<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure\Interfaces;

use App\Services\User\Domain\User;

interface UserRepositoryInterface
{
    public function loadUserByIdentifier(string $identifier): ?User;

    public function save(User $user): void;
}
