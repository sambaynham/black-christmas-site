<?php

declare(strict_types=1);

namespace App\Services\User\Domain\Dto;

use App\Services\User\Domain\UserRoleEnum;
use SensitiveParameter;

final readonly class UserDto
{
    public function __construct(
        public string $email,
        #[SensitiveParameter]
        public string $passwordHash,
        public UserRoleEnum $role = UserRoleEnum::User,
    ) {
    }
}
