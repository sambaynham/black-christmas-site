<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Playlist> */
final class PlaylistRepository extends ServiceEntityRepository implements PlaylistRepositoryInterface
{
    private const array LATEST_FIRST = ['year' => 'DESC', 'id' => 'DESC'];

    public function __construct(ManagerRegistry $registry, private readonly CatalogueTrackPurger $purger)
    {
        parent::__construct(registry: $registry, entityClass: Playlist::class);
    }

    public function findById(int $id): ?Playlist
    {
        return $this->find(id: $id);
    }

    public function findBySlug(string $slug): ?Playlist
    {
        return $this->findOneBy(criteria: ['slug' => $slug]);
    }

    public function findLatest(): ?Playlist
    {
        return $this->findOneBy(criteria: [], orderBy: self::LATEST_FIRST);
    }

    /** @return list<Playlist> */
    public function findPrevious(): array
    {
        return $this->findBy(criteria: [], orderBy: self::LATEST_FIRST, offset: 1);
    }

    public function save(Playlist $playlist, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(object: $playlist);

        if ($flush) {
            $entityManager->flush();
        }
    }

    /** @return list<Playlist> */
    public function findAllByYear(): array
    {
        return $this->findBy(criteria: [], orderBy: ['year' => 'DESC', 'id' => 'ASC']);
    }

    public function purge(Playlist $playlist): void
    {
        $this->getEntityManager()->wrapInTransaction(func: function (EntityManagerInterface $manager) use ($playlist): void {
            $manager->refresh(object: $playlist, lockMode: LockMode::PESSIMISTIC_WRITE);
            $this->purger->scheduleRemoval(manager: $manager, tracks: $playlist->getTracks());
            $manager->remove(object: $playlist);
        });
    }

    public function delete(Playlist $playlist): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove(object: $playlist);
        $entityManager->flush();
    }
}
