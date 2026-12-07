<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

final readonly class ArtistDto
{
    public function __construct(
        public string $name,
        public ?string $spotifyArtistUri = null,
    ) {
    }
}
