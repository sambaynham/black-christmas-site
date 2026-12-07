<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Export\Storage;

use App\Services\Playlist\Domain\Playlist;

final readonly class PlaylistCsvJobDto
{
    public function __construct(public ?Playlist $playlist)
    {
    }
}
