<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\TrackSuggestion;

interface TrackSuggestionRepositoryInterface
{
    public function save(TrackSuggestion $suggestion): void;

    /** @return list<TrackSuggestion> */
    public function findForPlaylist(Playlist $playlist): array;
}
