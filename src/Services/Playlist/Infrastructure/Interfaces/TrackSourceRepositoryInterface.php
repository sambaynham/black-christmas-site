<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use Closure;
use DateTimeImmutable;

interface TrackSourceRepositoryInterface
{
    /** @return list<Track> */
    public function findDueTracks(TrackSourceProviderEnum $provider, string $storefront, DateTimeImmutable $cutoff, int $limit): array;

    /** @param list<TrackSource> $sources */
    public function saveBatch(array $sources): void;

    /** @param Closure(): int $work */
    public function runWithLock(Closure $work): int;
}
