<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service;

use App\Services\Playlist\Domain\Dto\AppleMusicSongDto;
use App\Services\Playlist\Domain\Dto\TrackSourceDto;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use App\Services\Playlist\Infrastructure\Interfaces\AppleMusicCatalogInterface;
use App\Services\Playlist\Infrastructure\Interfaces\TrackSourceRepositoryInterface;
use App\Services\Playlist\Service\Interfaces\AppleMusicSourceServiceInterface;
use DateTimeImmutable;

final readonly class AppleMusicSourceService implements AppleMusicSourceServiceInterface
{
    private const string REFRESH_INTERVAL = '-7 days';

    public function __construct(
        private AppleMusicCatalogInterface $catalog,
        private TrackSourceRepositoryInterface $sources,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->catalog->isConfigured();
    }

    public function refreshBatch(): int
    {
        return $this->sources->runWithLock(work: function (): int {
            $provider = TrackSourceProviderEnum::AppleMusic;
            $storefront = TrackSource::UK_STOREFRONT;
            $tracks = $this->sources->findDueTracks(
                provider: $provider,
                storefront: $storefront,
                cutoff: new DateTimeImmutable(self::REFRESH_INTERVAL),
                limit: AppleMusicCatalogInterface::MAX_ISRC_BATCH,
            );
            if ($tracks === []) {
                return 0;
            }

            $isrcs = array_map(static fn (Track $track): string => (string) $track->getIsrc(), $tracks);
            $matches = $this->catalog->findSongs(isrcs: array_values(array_unique($isrcs)));
            $checkedAt = new DateTimeImmutable();

            $updates = [];
            foreach ($tracks as $index => $track) {
                $match = self::chooseSong(track: $track, songs: $matches[$isrcs[$index]] ?? []);
                $source = $track->findSource(provider: $provider, storefront: $storefront);

                if ($source === null) {
                    $source = TrackSource::make(data: new TrackSourceDto(
                        track: $track,
                        provider: $provider,
                        storefront: $storefront,
                        checkedAt: $checkedAt,
                        externalId: $match?->id,
                        uri: $match?->url,
                    ));
                } else {
                    $source->refresh(checkedAt: $checkedAt, externalId: $match?->id, uri: $match?->url);
                }

                $updates[] = $source;
            }
            $this->sources->saveBatch(sources: $updates);

            return count($tracks);
        });
    }

    /** @param list<AppleMusicSongDto> $songs */
    private static function chooseSong(Track $track, array $songs): ?AppleMusicSongDto
    {
        $album = $track->getAlbum()?->getName();
        $duration = $track->getDurationMs();
        $rank = static fn (AppleMusicSongDto $song): array => [
            $duration === null || $song->durationMs === null ? PHP_INT_MAX : abs($duration - $song->durationMs),
            $album === null || $song->albumName === null || mb_strtolower($album) !== mb_strtolower($song->albumName),
            $song->id,
        ];
        usort($songs, static fn (AppleMusicSongDto $left, AppleMusicSongDto $right): int => $rank($left) <=> $rank($right));

        return $songs[0] ?? null;
    }
}
