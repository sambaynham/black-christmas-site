<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use DateTimeImmutable;

final readonly class TrackDto
{
    public function __construct(
        public string $name,
        public Artist $artist,
        public ?string $spotifyTrackUri = null,
        public ?Album $album = null,
        public ?int $trackNumber = null,
        public ?int $durationMs = null,
        public bool $explicit = false,
        public ?DateTimeImmutable $addedAt = null,
        public ?string $isrc = null,
    ) {
    }
}
