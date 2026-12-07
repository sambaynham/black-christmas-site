<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Export\Storage;

use App\Services\Playlist\Domain\Playlist;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PlaylistCsvExport
{
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Playlist $playlist;

    #[ORM\Column(type: 'text')]
    private string $contents;
}
