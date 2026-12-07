<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Infrastructure\Interfaces\AlbumRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Album> */
final class AlbumRepository extends ServiceEntityRepository implements AlbumRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Album::class);
    }

    public function findById(int $id): ?Album
    {
        return $this->find(id: $id);
    }

    public function save(Album $album, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(object: $album);

        if ($flush) {
            $entityManager->flush();
        }
    }

    public function delete(Album $album): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove(object: $album);
        $entityManager->flush();
    }

    /** @return list<Album> */
    public function findAllByName(): array
    {
        return $this->findBy(criteria: [], orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Album> */
    public function findByAlbumUri(string $uri): array
    {
        return $this->findBy(criteria: ['albumUri' => $uri]);
    }
}
