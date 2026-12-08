<?php

declare(strict_types=1);

namespace App\Form;

use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Domain\Playlist;
use Symfony\Component\Validator\Constraints as Assert;

final class PlaylistDetailsInput
{
    #[Assert\NotBlank]
    public ?string $name = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[0-9]{1,4}$/D', message: 'Enter a whole year from 1 to 9999.')]
    #[Assert\Positive]
    public ?string $year = null;

    public ?string $blurb = null;

    #[Assert\Regex(
        pattern: Playlist::SPOTIFY_PLAYLIST_URL_PATTERN,
        message: 'Enter a Spotify playlist URL from open.spotify.com.',
    )]
    public ?string $spotifyPlaylistUrl = null;

    public static function fromPlaylist(Playlist $playlist): self
    {
        $input = new self();
        $input->name = $playlist->getName();
        $input->year = (string) $playlist->getYear();
        $input->blurb = $playlist->getBlurb();
        $input->spotifyPlaylistUrl = $playlist->getSpotifyPlaylistUrl();

        return $input;
    }

    public function toDto(): PlaylistDto
    {
        return new PlaylistDto(
            name: $this->name,
            year: (int) $this->year,
            blurb: $this->blurb,
            spotifyPlaylistUrl: $this->spotifyPlaylistUrl,
        );
    }
}
