<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Track;

interface TrackRepositoryInterface
{
    public function findById(int $id): ?Track;

    public function save(Track $track, bool $flush = true): void;

    public function delete(Track $track): void;

    public function purge(Track $track): void;

    /** @return list<Track> */
    public function findBySpotifyTrackUri(string $uri): array;

    /** @return list<Track> */
    public function findWithoutUriByNameAndArtist(string $name, Artist $artist): array;
}
