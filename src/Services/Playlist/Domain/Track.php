<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

use DateTimeImmutable;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Dto\TrackSourceDto;
use App\Services\Playlist\Infrastructure\TrackRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: TrackRepository::class)]
class Track
{
    private const int ISRC_LENGTH = 12;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, TrackSource> */
    #[ORM\OneToMany(mappedBy: 'track', targetEntity: TrackSource::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $sources;

    public function __construct(
        #[ORM\Column(type: 'text')]
        private string $name,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Artist $artist,
        ?string $spotifyTrackUri = null,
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
        #[ORM\Column(length: self::ISRC_LENGTH, nullable: true)]
        private ?string $isrc = null,
    ) {
        $this->sources = new ArrayCollection();
        $this->rename(name: $name);
        $this->isrc = self::normalizeIsrc(isrc: $isrc);
        $this->replaceSpotifySource(uri: $spotifyTrackUri);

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
            isrc: $data->isrc,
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
        return $this->findSource(
            provider: TrackSourceProviderEnum::Spotify,
            storefront: TrackSource::GLOBAL_STOREFRONT,
        )?->getUri();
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

    public function getIsrc(): ?string
    {
        return $this->isrc;
    }

    public function findSource(TrackSourceProviderEnum $provider, string $storefront): ?TrackSource
    {
        foreach ($this->sources as $source) {
            if ($source->matches(provider: $provider, storefront: $storefront)) {
                return $source;
            }
        }

        return null;
    }

    public function getAppleMusicUrl(): ?string
    {
        return $this->findSource(
            provider: TrackSourceProviderEnum::AppleMusic,
            storefront: TrackSource::UK_STOREFRONT,
        )?->getUri();
    }

    public static function normalizeIsrc(?string $isrc): ?string
    {
        $isrc = strtoupper(trim($isrc ?? ''));
        if ($isrc === '') {
            return null;
        }

        if (preg_match('/\A[A-Z]{2}-[A-Z0-9]{3}-[0-9]{2}-[0-9]{5}\z/', $isrc) === 1) {
            $isrc = str_replace('-', '', $isrc);
        }

        if (preg_match('/\A[A-Z]{2}[A-Z0-9]{3}[0-9]{7}\z/', $isrc) !== 1) {
            throw new InvalidArgumentException('ISRC must be a valid 12-character recording code.');
        }

        return $isrc;
    }

    public function update(TrackDto $data): void
    {
        self::validateNumbers(trackNumber: $data->trackNumber, durationMs: $data->durationMs);
        $this->rename(name: $data->name);
        $this->artist = $data->artist;
        $this->album = $data->album;
        $this->replaceSpotifySource(uri: $data->spotifyTrackUri);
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
        ?string $isrc = null,
    ): void {
        $this->isrc ??= self::normalizeIsrc(isrc: $isrc);
        if ($this->getSpotifyTrackUri() === null) {
            $this->replaceSpotifySource(uri: $spotifyTrackUri);
        }
        $this->album ??= $album;
        $this->trackNumber ??= $trackNumber;
        $this->durationMs ??= $durationMs;
        $this->addedAt ??= $addedAt;
    }

    private function replaceSpotifySource(?string $uri): void
    {
        $provider = TrackSourceProviderEnum::Spotify;
        $storefront = TrackSource::GLOBAL_STOREFRONT;
        $source = $this->findSource(provider: $provider, storefront: $storefront);
        if ($uri === null || $uri === '') {
            if ($source !== null) {
                $this->sources->removeElement(element: $source);
            }

            return;
        }

        preg_match('/\Aspotify:track:([a-zA-Z0-9]{22})\z/', $uri, $matches);
        $externalId = $matches[1] ?? null;
        if ($source !== null) {
            $source->refresh(checkedAt: null, externalId: $externalId, uri: $uri);

            return;
        }

        $this->sources->add(TrackSource::make(data: new TrackSourceDto(
            track: $this,
            provider: $provider,
            storefront: $storefront,
            checkedAt: null,
            externalId: $externalId,
            uri: $uri,
        )));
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
