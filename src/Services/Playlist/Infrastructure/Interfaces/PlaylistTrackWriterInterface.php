<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\Track;

interface PlaylistTrackWriterInterface
{
    public function append(Playlist $playlist, Track $track): void;
}
