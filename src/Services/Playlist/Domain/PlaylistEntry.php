<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use App\Services\Playlist\Domain\Dto\PlaylistEntryDto;
use App\Services\Playlist\Infrastructure\PlaylistEntryRepository;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: PlaylistEntryRepository::class)]
#[ORM\UniqueConstraint(name: 'playlist_entry_position_unique', columns: ['playlist_id', 'position'])]
class PlaylistEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'entries')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Playlist $playlist,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Track $track,
        #[ORM\Column]
        private int $position,
    ) {
        if ($position < 1) {
            throw new InvalidArgumentException('A playlist position must be positive.');
        }
    }

    public static function make(PlaylistEntryDto $data): self
    {
        return new self(
            playlist: $data->playlist,
            track: $data->track,
            position: $data->position,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlaylist(): Playlist
    {
        return $this->playlist;
    }

    public function getTrack(): Track
    {
        return $this->track;
    }

    public function getPosition(): int
    {
        return $this->position;
    }
}
