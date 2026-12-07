<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use App\Services\Playlist\Domain\Dto\TrackSuggestionDto;
use App\Services\Playlist\Infrastructure\TrackSuggestionRepository;
use App\Services\User\Domain\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: TrackSuggestionRepository::class)]
class TrackSuggestion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    private function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Playlist $playlist,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true)]
        private ?User $submittedBy,
        #[ORM\Column(length: 255)]
        private string $trackName,
        #[ORM\Column(length: 255)]
        private string $artistName,
        #[ORM\Column(length: 36, nullable: true)]
        private ?string $spotifyTrackUri,
        #[ORM\Column(type: 'datetimetz_immutable')]
        private DateTimeImmutable $submittedAt,
    ) {
        if ($trackName === '' || $artistName === '') {
            throw new InvalidArgumentException('A suggestion requires a track name and artist name.');
        }
    }

    public static function make(TrackSuggestionDto $data): self
    {
        return new self(
            playlist: $data->playlist,
            submittedBy: $data->submittedBy,
            trackName: trim($data->trackName),
            artistName: trim($data->artistName),
            spotifyTrackUri: $data->spotifyTrackUri,
            submittedAt: new DateTimeImmutable(),
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrackName(): string
    {
        return $this->trackName;
    }

    public function getArtistName(): string
    {
        return $this->artistName;
    }

    public function getSpotifyTrackUri(): ?string
    {
        return $this->spotifyTrackUri;
    }

    public function getSubmittedAt(): DateTimeImmutable
    {
        return $this->submittedAt;
    }
}
