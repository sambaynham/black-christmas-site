<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

enum UserPermissionEnum: string
{
    case SuggestTrack = 'playlist.suggest_track';
    case AddPlaylistTrack = 'playlist.add_track';
    case CreatePlaylist = 'playlist.create';
    case AdministerPlaylist = 'playlist.admin';
}
