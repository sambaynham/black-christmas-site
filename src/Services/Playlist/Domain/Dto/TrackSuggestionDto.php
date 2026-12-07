<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\Playlist;
use App\Services\User\Domain\User;

final readonly class TrackSuggestionDto
{
    public function __construct(
        public Playlist $playlist,
        public ?User $submittedBy,
        public string $trackName,
        public string $artistName,
        public ?string $spotifyTrackUri = null,
    ) {
    }
}
