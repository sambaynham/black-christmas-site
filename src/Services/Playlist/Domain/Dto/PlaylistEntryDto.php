<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\Track;

final readonly class PlaylistEntryDto
{
    public function __construct(
        public Playlist $playlist,
        public Track $track,
        public int $position,
    ) {
    }
}
