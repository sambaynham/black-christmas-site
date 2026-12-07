<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure;

use App\Services\User\Domain\User;
use App\Services\User\Infrastructure\Interfaces\UserRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SensitiveParameter;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/** @extends ServiceEntityRepository<User> */
final class UserRepository extends ServiceEntityRepository implements
    UserRepositoryInterface,
    UserLoaderInterface,
    PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: User::class);
    }

    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findOneBy(criteria: ['email' => User::normalizeEmail(email: $identifier)]);
    }

    public function save(User $user): void
    {
        $manager = $this->getEntityManager();
        $manager->persist(object: $user);
        $manager->flush();
    }

    public function upgradePassword(
        PasswordAuthenticatedUserInterface $user,
        #[SensitiveParameter] string $newHashedPassword,
    ): void {
        if (!$user instanceof User) {
            throw new UnsupportedUserException();
        }

        $user->replacePasswordHash(passwordHash: $newHashedPassword);
        $this->save(user: $user);
    }
}
