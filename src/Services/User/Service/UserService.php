<?php

declare(strict_types=1);

namespace App\Services\User\Service;

use App\Services\User\Domain\Dto\UserDto;
use App\Services\User\Domain\User;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Infrastructure\Interfaces\UserRepositoryInterface;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class UserService implements UserServiceInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
    ) {
    }

    public function createUser(
        string $email,
        #[SensitiveParameter] string $password,
        UserRoleEnum $role = UserRoleEnum::User,
    ): User {
        $hasher = $this->passwordHasherFactory->getPasswordHasher(user: User::class);
        $user = User::make(data: new UserDto(
            email: $email,
            passwordHash: $hasher->hash(plainPassword: $password),
            role: $role,
        ));
        $this->users->save(user: $user);

        return $user;
    }
}
