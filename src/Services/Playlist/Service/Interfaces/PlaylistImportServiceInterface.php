<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service\Interfaces;

use App\Services\Playlist\Domain\Dto\PlaylistImportResultDto;
use App\Services\Playlist\Domain\Playlist;

interface PlaylistImportServiceInterface
{
    /** @param resource $stream */
    public function import(Playlist $playlist, $stream): PlaylistImportResultDto;
}
