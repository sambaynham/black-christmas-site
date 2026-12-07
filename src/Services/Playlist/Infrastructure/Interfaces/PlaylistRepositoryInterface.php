<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Playlist;

interface PlaylistRepositoryInterface
{
    public function findById(int $id): ?Playlist;

    public function findBySlug(string $slug): ?Playlist;

    public function findLatest(): ?Playlist;

    /** @return list<Playlist> */
    public function findPrevious(): array;

    public function save(Playlist $playlist, bool $flush = true): void;

    /** @return list<Playlist> */
    public function findAllByYear(): array;

    public function delete(Playlist $playlist): void;

    public function purge(Playlist $playlist): void;
}
