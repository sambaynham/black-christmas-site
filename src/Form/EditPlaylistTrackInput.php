<?php

declare(strict_types=1);

namespace App\Form;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Track;
use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;

final class EditPlaylistTrackInput
{
    #[Assert\NotBlank]
    public ?string $name;
    #[Assert\Regex(pattern: '/^spotify:track:[a-zA-Z0-9]{22}$/D', message: 'Enter a Spotify track URI.')]
    public ?string $spotifyTrackUri;
    #[Assert\NotNull]
    public ?Artist $artist;
    public ?Album $album;
    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $trackNumber;
    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $durationMs;
    public bool $explicit;
    private readonly ?DateTimeImmutable $addedAt;

    public function __construct(Track $track)
    {
        $this->name = $track->getName();
        $this->spotifyTrackUri = $track->getSpotifyTrackUri();
        $this->artist = $track->getArtist();
        $this->album = $track->getAlbum();
        $this->trackNumber = $track->getTrackNumber();
        $this->durationMs = $track->getDurationMs();
        $this->explicit = $track->isExplicit();
        $this->addedAt = $track->getAddedAt();
    }

    public function toDto(): TrackDto
    {
        return new TrackDto(
            name: $this->name,
            artist: $this->artist,
            spotifyTrackUri: $this->spotifyTrackUri,
            album: $this->album,
            trackNumber: $this->trackNumber,
            durationMs: $this->durationMs,
            explicit: $this->explicit,
            addedAt: $this->addedAt,
        );
    }
}
