<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service\Interfaces;

interface PlaylistCsvExportServiceInterface
{
    public function findBySlug(string $slug): ?string;

    public function generatePending(): int;
}
