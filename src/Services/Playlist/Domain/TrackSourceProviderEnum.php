<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

enum TrackSourceProviderEnum: string
{
    case Spotify = 'spotify';
    case AppleMusic = 'apple_music';
}
