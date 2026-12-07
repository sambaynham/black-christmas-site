<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

final readonly class PlaylistImportResultDto
{
    /** @param list<string> $warnings */
    public function __construct(
        public int $added,
        public int $retained,
        public array $warnings,
    ) {
    }
}
