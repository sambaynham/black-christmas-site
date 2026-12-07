<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Infrastructure\Interfaces\TrackRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Track> */
final class TrackRepository extends ServiceEntityRepository implements TrackRepositoryInterface
{
    public function __construct(ManagerRegistry $registry, private readonly CatalogueTrackPurger $purger)
    {
        parent::__construct(registry: $registry, entityClass: Track::class);
    }

    public function findById(int $id): ?Track
    {
        return $this->find(id: $id);
    }

    public function save(Track $track, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(object: $track);

        if ($flush) {
            $entityManager->flush();
        }
    }

    public function delete(Track $track): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove(object: $track);
        $entityManager->flush();
    }

    public function purge(Track $track): void
    {
        $this->getEntityManager()->wrapInTransaction(func: function (EntityManagerInterface $manager) use ($track): void {
            $this->purger->scheduleRemoval(manager: $manager, tracks: [$track]);
        });
    }

    /** @return list<Track> */
    public function findBySpotifyTrackUri(string $uri): array
    {
        return $this->findBy(criteria: ['spotifyTrackUri' => $uri]);
    }

    /** @return list<Track> */
    public function findWithoutUriByNameAndArtist(string $name, Artist $artist): array
    {
        return $this->findBy(criteria: ['name' => $name, 'artist' => $artist, 'spotifyTrackUri' => null]);
    }
}
