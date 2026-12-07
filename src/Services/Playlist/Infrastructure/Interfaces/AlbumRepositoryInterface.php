<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Album;

interface AlbumRepositoryInterface
{
    public function findById(int $id): ?Album;

    public function save(Album $album, bool $flush = true): void;

    public function delete(Album $album): void;

    /** @return list<Album> */
    public function findAllByName(): array;

    /** @return list<Album> */
    public function findByAlbumUri(string $uri): array;
}
