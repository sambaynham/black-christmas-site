<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\Playlist\Domain\PlaylistEntry;

enum PlaylistAdminSortEnum: string
{
    case Position = 'position';
    case Track = 'track';
    case Artist = 'artist';
    case Album = 'album';
    case TrackNumber = 'track_number';
    case Duration = 'duration';
    case Explicit = 'explicit';
    case Added = 'added';

    public function label(): string
    {
        return match ($this) {
            self::Position => 'Position',
            self::Track => 'Track',
            self::Artist => 'Artist',
            self::Album => 'Album',
            self::TrackNumber => 'Track no.',
            self::Duration => 'Duration',
            self::Explicit => 'Explicit',
            self::Added => 'Added',
        };
    }

    public function compare(PlaylistEntry $left, PlaylistEntry $right, bool $descending): int
    {
        $leftValue = $this->valueFor(entry: $left);
        $rightValue = $this->valueFor(entry: $right);

        if ($leftValue === null || $rightValue === null) {
            $result = ($leftValue === null) <=> ($rightValue === null);

            return $result ?: $left->getPosition() <=> $right->getPosition();
        }

        $result = is_string($leftValue) && is_string($rightValue)
            ? strnatcasecmp($leftValue, $rightValue)
            : $leftValue <=> $rightValue;

        return ($descending ? -$result : $result) ?: $left->getPosition() <=> $right->getPosition();
    }

    private function valueFor(PlaylistEntry $entry): string|int|bool|null
    {
        $track = $entry->getTrack();

        return match ($this) {
            self::Position => $entry->getPosition(),
            self::Track => $track->getName(),
            self::Artist => $track->getArtist()->getName(),
            self::Album => $track->getAlbum()?->getName(),
            self::TrackNumber => $track->getTrackNumber(),
            self::Duration => $track->getDurationMs(),
            self::Explicit => $track->isExplicit(),
            self::Added => $track->getAddedAt()?->getTimestamp(),
        };
    }
}
