<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Interfaces;

use App\Services\Playlist\Domain\Dto\AppleMusicSongDto;

interface AppleMusicCatalogInterface
{
    public const int MAX_ISRC_BATCH = 25;

    public function isConfigured(): bool;

    /** @param list<string> $isrcs
     *  @return array<string, list<AppleMusicSongDto>>
     */
    public function findSongs(array $isrcs): array;
}
