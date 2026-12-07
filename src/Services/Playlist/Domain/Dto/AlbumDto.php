<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain\Dto;

use App\Services\Playlist\Domain\ReleaseDatePrecisionEnum;
use DateTimeImmutable;

final readonly class AlbumDto
{
    public function __construct(
        public string $name,
        public string $albumUri,
        public DateTimeImmutable $releaseDate,
        public ?string $imageUrl = null,
        public ReleaseDatePrecisionEnum $releaseDatePrecision = ReleaseDatePrecisionEnum::Day,
    ) {
    }
}
