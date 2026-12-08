<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use Doctrine\ORM\QueryBuilder;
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
        return $this->queryWithSpotifySource()
            ->where('spotify.uri = :uri')
            ->setParameter(key: 'uri', value: $uri)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Track> */
    public function findWithoutUriByNameAndArtist(string $name, Artist $artist): array
    {
        return $this->queryWithSpotifySource()
            ->where('track.name = :name AND track.artist = :artist AND spotify.uri IS NULL')
            ->setParameter(key: 'name', value: $name)
            ->setParameter(key: 'artist', value: $artist)
            ->getQuery()
            ->getResult();
    }

    private function queryWithSpotifySource(): QueryBuilder
    {
        return $this->createQueryBuilder(alias: 'track')
            ->leftJoin(
                join: 'track.sources',
                alias: 'spotify',
                conditionType: 'WITH',
                condition: 'spotify.provider = :provider AND spotify.storefront = :storefront',
            )
            ->setParameter(key: 'provider', value: TrackSourceProviderEnum::Spotify->value)
            ->setParameter(key: 'storefront', value: TrackSource::GLOBAL_STOREFRONT);
    }
}
