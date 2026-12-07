<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use DateTimeImmutable;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Infrastructure\TrackRepository;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: TrackRepository::class)]
class Track
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $name,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Artist $artist,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $spotifyTrackUri = null,
        #[ORM\ManyToOne]
        private ?Album $album = null,
        #[ORM\Column(nullable: true)]
        private ?int $trackNumber = null,
        #[ORM\Column(nullable: true)]
        private ?int $durationMs = null,
        #[ORM\Column(options: ['default' => false])]
        private bool $explicit = false,
        #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
        private ?DateTimeImmutable $addedAt = null,
    ) {
        $this->rename(name: $name);

        self::validateNumbers(trackNumber: $trackNumber, durationMs: $durationMs);
    }

    public static function make(TrackDto $data): self
    {
        return new self(
            name: $data->name,
            artist: $data->artist,
            spotifyTrackUri: $data->spotifyTrackUri,
            album: $data->album,
            trackNumber: $data->trackNumber,
            durationMs: $data->durationMs,
            explicit: $data->explicit,
            addedAt: $data->addedAt,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getArtist(): Artist
    {
        return $this->artist;
    }

    public function getSpotifyTrackUri(): ?string
    {
        return $this->spotifyTrackUri;
    }

    public function getAlbum(): ?Album
    {
        return $this->album;
    }

    public function getTrackNumber(): ?int
    {
        return $this->trackNumber;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function isExplicit(): bool
    {
        return $this->explicit;
    }

    public function getAddedAt(): ?DateTimeImmutable
    {
        return $this->addedAt;
    }

    public function update(TrackDto $data): void
    {
        self::validateNumbers(trackNumber: $data->trackNumber, durationMs: $data->durationMs);
        $this->rename(name: $data->name);
        $this->artist = $data->artist;
        $this->album = $data->album;
        $this->spotifyTrackUri = $data->spotifyTrackUri;
        $this->trackNumber = $data->trackNumber;
        $this->durationMs = $data->durationMs;
        $this->explicit = $data->explicit;
        $this->addedAt = $data->addedAt;
    }

    public function fillMissingMetadata(
        string $spotifyTrackUri,
        ?Album $album,
        ?int $trackNumber,
        ?int $durationMs,
        ?DateTimeImmutable $addedAt,
    ): void {
        $this->spotifyTrackUri ??= $spotifyTrackUri;
        $this->album ??= $album;
        $this->trackNumber ??= $trackNumber;
        $this->durationMs ??= $durationMs;
        $this->addedAt ??= $addedAt;
    }

    private static function validateNumbers(?int $trackNumber, ?int $durationMs): void
    {
        if ($trackNumber !== null && $trackNumber < 1) {
            throw new InvalidArgumentException('A track number must be positive.');
        }

        if ($durationMs !== null && $durationMs < 0) {
            throw new InvalidArgumentException('A track duration must not be negative.');
        }
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('A track name must not be blank.');
        }

        $this->name = $name;
    }
}
