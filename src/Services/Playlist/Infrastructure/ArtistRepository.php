<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Infrastructure\Interfaces\ArtistRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Artist> */
final class ArtistRepository extends ServiceEntityRepository implements ArtistRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: Artist::class);
    }

    public function findById(int $id): ?Artist
    {
        return $this->find(id: $id);
    }

    public function save(Artist $artist, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(object: $artist);

        if ($flush) {
            $entityManager->flush();
        }
    }

    public function delete(Artist $artist): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove(object: $artist);
        $entityManager->flush();
    }

    /** @return list<Artist> */
    public function findAllByName(): array
    {
        return $this->findBy(criteria: [], orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Artist> */
    public function findBySpotifyArtistUri(string $uri): array
    {
        return $this->findBy(criteria: ['spotifyArtistUri' => $uri]);
    }

    /** @return list<Artist> */
    public function findForImportByName(string $name, bool $withoutUriOnly): array
    {
        return $this->findBy(criteria: $withoutUriOnly ? ['name' => $name, 'spotifyArtistUri' => null] : ['name' => $name]);
    }
}
