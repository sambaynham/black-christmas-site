<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;

final readonly class AddPlaylistTrackDto
{
    public function __construct(
        public string $name,
        public Artist|ArtistDto $artist,
        public Album|AlbumDto|null $album,
        public ?string $spotifyTrackUri,
        public ?int $trackNumber,
        public ?int $durationMs,
        public bool $explicit,
    ) {
    }
}
