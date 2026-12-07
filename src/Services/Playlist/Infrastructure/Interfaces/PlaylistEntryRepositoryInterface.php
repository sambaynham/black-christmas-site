<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;

interface PlaylistEntryRepositoryInterface
{
    public function findById(int $id): ?PlaylistEntry;

    /** @return list<PlaylistEntry> */
    public function findForPlaylist(Playlist $playlist): array;

    public function save(PlaylistEntry $playlistEntry, bool $flush = true): void;

    public function delete(PlaylistEntry $playlistEntry): void;
}
