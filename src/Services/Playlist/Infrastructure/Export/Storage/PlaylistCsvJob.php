<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Export\Storage;

use App\Services\Playlist\Domain\Playlist;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PlaylistCsvJob
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Playlist $playlist,
    ) {
    }

    public static function make(PlaylistCsvJobDto $data): self
    {
        return new self(playlist: $data->playlist);
    }
}
