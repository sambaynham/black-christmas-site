<?php

declare(strict_types=1);

namespace App\Services\User\Infrastructure;

use App\Services\User\Domain\ContributorInvitationRequest;
use App\Services\User\Domain\ContributorInvitationRequestStatusEnum;
use App\Services\User\Infrastructure\Interfaces\ContributorInvitationRequestRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ContributorInvitationRequest> */
final class ContributorInvitationRequestRepository extends ServiceEntityRepository implements
    ContributorInvitationRequestRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: ContributorInvitationRequest::class);
    }

    public function save(ContributorInvitationRequest $request): void
    {
        $manager = $this->getEntityManager();
        $manager->persist(object: $request);
        $manager->flush();
    }

    public function findByEmail(string $email): ?ContributorInvitationRequest
    {
        return $this->findOneBy(criteria: ['email' => $email]);
    }

    public function lockByEmail(string $email): ?ContributorInvitationRequest
    {
        return $this->createQueryBuilder(alias: 'request')
            ->where('request.email = :email')
            ->setParameter(key: 'email', value: $email)
            ->getQuery()
            ->setLockMode(lockMode: LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function lockById(int $id): ?ContributorInvitationRequest
    {
        return $this->getEntityManager()->find(
            className: ContributorInvitationRequest::class,
            id: $id,
            lockMode: LockMode::PESSIMISTIC_WRITE,
        );
    }

    public function findByStatus(ContributorInvitationRequestStatusEnum $status): array
    {
        return array_values($this->findBy(criteria: ['status' => $status], orderBy: ['id' => 'DESC']));
    }
}
