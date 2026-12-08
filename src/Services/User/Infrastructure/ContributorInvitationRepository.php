<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure;

use App\Services\User\Domain\ContributorInvitation;
use App\Services\User\Infrastructure\Interfaces\ContributorInvitationRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ContributorInvitation> */
final class ContributorInvitationRepository extends ServiceEntityRepository implements ContributorInvitationRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ContributorInvitation::class);
    }

    public function save(ContributorInvitation $invitation): void
    {
        $manager = $this->getEntityManager();
        $manager->persist(object: $invitation);
        $manager->flush();
    }

    public function recent(): array
    {
        return array_values($this->findBy(criteria: [], orderBy: ['id' => 'DESC']));
    }

    public function lockByEmailAndHash(string $email, string $codeHash): ?ContributorInvitation
    {
        return $this->createQueryBuilder(alias: 'invite')
            ->where('invite.email = :email AND invite.codeHash = :codeHash')
            ->setParameter(key: 'email', value: $email)
            ->setParameter(key: 'codeHash', value: $codeHash)
            ->getQuery()
            ->setLockMode(lockMode: LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function lockById(int $id): ?ContributorInvitation
    {
        return $this->getEntityManager()->find(
            className: ContributorInvitation::class,
            id: $id,
            lockMode: LockMode::PESSIMISTIC_WRITE,
        );
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function transactional(callable $operation): mixed
    {
        return $this->getEntityManager()->wrapInTransaction(func: $operation);
    }
}
