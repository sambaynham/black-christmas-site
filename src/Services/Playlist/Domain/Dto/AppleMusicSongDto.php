<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

final readonly class AppleMusicSongDto
{
    public function __construct(
        public string $id,
        public string $url,
        public ?string $albumName,
        public ?int $durationMs,
    ) {
    }
}
