<?php

declare(strict_types=1);

namespace App\Services\User\Service\Interfaces;

use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;
use SensitiveParameter;

interface UserServiceInterface
{
    public function createUser(
        string $email,
        #[SensitiveParameter] string $password,
        UserRoleEnum $role = UserRoleEnum::User,
    ): User;
}
