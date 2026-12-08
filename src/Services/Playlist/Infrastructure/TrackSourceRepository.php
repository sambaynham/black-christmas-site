<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use App\Services\Playlist\Infrastructure\Interfaces\TrackSourceRepositoryInterface;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class TrackSourceRepository implements TrackSourceRepositoryInterface
{
    private const int LOOKUP_LOCK = 1959487482;

    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function findDueTracks(
        TrackSourceProviderEnum $provider,
        string $storefront,
        DateTimeImmutable $cutoff,
        int $limit,
    ): array {
        return $this->manager->createQuery(
            dql: 'SELECT track, album, source FROM ' . Track::class . ' track
                LEFT JOIN track.album album
                LEFT JOIN track.sources source WITH source.provider = :provider AND source.storefront = :storefront
                WHERE track.isrc IS NOT NULL AND (source.id IS NULL OR source.checkedAt <= :cutoff)
                ORDER BY track.id ASC',
        )
            ->setParameter(key: 'provider', value: $provider->value)
            ->setParameter(key: 'storefront', value: $storefront)
            ->setParameter(key: 'cutoff', value: $cutoff, type: Types::DATETIMETZ_IMMUTABLE)
            ->setMaxResults(maxResults: $limit)
            ->setHint(name: Query::HINT_REFRESH, value: true)
            ->getResult();
    }

    public function saveBatch(array $sources): void
    {
        foreach ($sources as $source) {
            $this->manager->persist(object: $source);
        }

        $this->manager->flush();
    }

    public function runWithLock(Closure $work): int
    {
        $connection = $this->manager->getConnection();
        if ((int) $connection->fetchOne(
            query: 'SELECT CASE WHEN pg_try_advisory_lock(?) THEN 1 ELSE 0 END',
            params: [self::LOOKUP_LOCK],
        ) !== 1) {
            return 0;
        }

        try {
            return $work();
        } finally {
            if ($this->manager->isOpen()) {
                $this->manager->clear();
            }
            $connection->executeQuery(sql: 'SELECT pg_advisory_unlock(?)', params: [self::LOOKUP_LOCK]);
        }
    }
}
