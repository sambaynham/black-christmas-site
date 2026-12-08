<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\ReleaseDatePrecisionEnum;
use DateTimeImmutable;

final readonly class ExportifyTrackDto
{
    /** @param non-empty-list<ArtistDto> $artists */
    public function __construct(
        public string $uri,
        public string $name,
        public array $artists,
        public ?string $albumUri,
        public ?string $albumName,
        public ?DateTimeImmutable $albumReleaseDate,
        public ?ReleaseDatePrecisionEnum $albumDatePrecision,
        public ?string $albumImageUrl,
        public ?int $trackNumber,
        public ?int $durationMs,
        public ?bool $explicit,
        public ?DateTimeImmutable $addedAt,
        public ?string $isrc = null,
    ) {
    }
}
