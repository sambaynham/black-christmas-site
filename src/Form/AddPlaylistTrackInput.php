<?php

declare(strict_types=1);

namespace App\Form;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Dto\AddPlaylistTrackDto;
use App\Services\Playlist\Domain\Dto\AlbumDto;
use App\Services\Playlist\Domain\Dto\ArtistDto;
use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class AddPlaylistTrackInput
{
    #[Assert\NotBlank]
    public ?string $name = null;
    #[Assert\Regex(pattern: '/^spotify:track:[a-zA-Z0-9]{22}$/D', message: 'Enter a Spotify track URI.')]
    public ?string $spotifyTrackUri = null;
    #[Assert\Range(min: 1, max: 2147483647)]
    public ?int $trackNumber = null;
    #[Assert\Range(min: 0, max: 2147483647)]
    public ?int $durationMs = null;
    public bool $explicit = false;
    public ?string $existingArtist = null;
    public ?string $artistName = null;
    #[Assert\Regex(pattern: '/^spotify:artist:[a-zA-Z0-9]{22}$/D', message: 'Enter a Spotify artist URI.')]
    public ?string $artistUri = null;
    public ?string $existingAlbum = null;
    public ?string $albumName = null;
    #[Assert\Regex(pattern: '/^spotify:album:[a-zA-Z0-9]{22}$/D', message: 'Enter a Spotify album URI.')]
    public ?string $albumUri = null;
    public ?DateTimeImmutable $albumReleaseDate = null;
    #[Assert\Url(protocols: ['http', 'https'])]
    public ?string $albumImageUrl = null;

    #[Assert\Callback]
    public function validateSelections(ExecutionContextInterface $context): void
    {
        if ($this->existingArtist !== null) {
            if ($this->artistName !== null || $this->artistUri !== null) {
                $context->buildViolation(message: 'Choose an existing artist or enter a new artist.')
                    ->atPath(path: 'existingArtist')->addViolation();
            }
        } elseif ($this->artistName === null) {
            $context->buildViolation(message: 'Choose an existing artist or enter an artist name.')
                ->atPath(path: 'artistName')->addViolation();
        }

        $hasAlbumDetails = $this->albumName !== null || $this->albumUri !== null
            || $this->albumReleaseDate !== null || $this->albumImageUrl !== null;

        if (!$hasAlbumDetails) {
            return;
        }

        if ($this->existingAlbum !== null) {
            $context->buildViolation(message: 'Choose an existing album or enter a new album.')
                ->atPath(path: 'existingAlbum')->addViolation();

            return;
        }

        foreach ([
            'albumName' => $this->albumName,
            'albumUri' => $this->albumUri,
            'albumReleaseDate' => $this->albumReleaseDate,
        ] as $field => $value) {
            if ($value === null) {
                $context->buildViolation(message: 'This is required when adding an album.')
                    ->atPath(path: $field)->addViolation();
            }
        }
    }

    public function toDto(?Artist $artist, ?Album $album): AddPlaylistTrackDto
    {
        $artist ??= new ArtistDto(name: $this->artistName, spotifyArtistUri: $this->artistUri);

        if ($album === null && $this->albumName !== null) {
            $album = new AlbumDto(
                name: $this->albumName,
                albumUri: $this->albumUri,
                releaseDate: $this->albumReleaseDate,
                imageUrl: $this->albumImageUrl,
            );
        }

        return new AddPlaylistTrackDto(
            name: $this->name,
            artist: $artist,
            album: $album,
            spotifyTrackUri: $this->spotifyTrackUri,
            trackNumber: $this->trackNumber,
            durationMs: $this->durationMs,
            explicit: $this->explicit,
        );
    }
}
