<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Artist;

interface ArtistRepositoryInterface
{
    public function findById(int $id): ?Artist;

    public function save(Artist $artist, bool $flush = true): void;

    public function delete(Artist $artist): void;

    /** @return list<Artist> */
    public function findAllByName(): array;

    /** @return list<Artist> */
    public function findBySpotifyArtistUri(string $uri): array;

    /** @return list<Artist> */
    public function findForImportByName(string $name, bool $withoutUriOnly): array;
}
