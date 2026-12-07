<?php

declare(strict_types=1);

namespace App\Form;

use App\Services\Playlist\Domain\Dto\TrackSuggestionDto;
use App\Services\Playlist\Domain\Playlist;
use App\Services\User\Domain\User;
use Symfony\Component\Validator\Constraints as Assert;

final class TrackSuggestionInput
{
    private const string SPOTIFY_TRACK_PATTERN = '~\A(?:spotify:track:|https://open\.spotify\.com/(?:intl-[a-z]{2}/)?track/)([A-Za-z0-9]{22})(?:\?[^\s#]*)?\z~';

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $trackName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $artistName = null;

    #[Assert\Length(max: 2048)]
    #[Assert\Regex(pattern: self::SPOTIFY_TRACK_PATTERN, message: 'Enter a Spotify track link or URI.')]
    public ?string $spotifyTrack = null;

    public function toDto(Playlist $playlist, ?User $submittedBy): TrackSuggestionDto
    {
        preg_match(self::SPOTIFY_TRACK_PATTERN, $this->spotifyTrack ?? '', $matches);

        return new TrackSuggestionDto(
            playlist: $playlist,
            submittedBy: $submittedBy,
            trackName: $this->trackName,
            artistName: $this->artistName,
            spotifyTrackUri: isset($matches[1]) ? 'spotify:track:' . $matches[1] : null,
        );
    }
}
