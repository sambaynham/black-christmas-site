<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

final readonly class PlaylistDto
{
    public function __construct(
        public string $name,
        public int $year,
        public ?string $slug = null,
        public ?string $blurb = null,
        public ?string $spotifyPlaylistUrl = null,
    ) {
    }
}
