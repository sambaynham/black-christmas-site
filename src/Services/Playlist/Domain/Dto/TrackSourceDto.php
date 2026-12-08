<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use DateTimeImmutable;

final readonly class TrackSourceDto
{
    public function __construct(
        public Track $track,
        public TrackSourceProviderEnum $provider,
        public string $storefront,
        public ?DateTimeImmutable $checkedAt,
        public ?string $externalId,
        public ?string $uri,
    ) {
    }
}
