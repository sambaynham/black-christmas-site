<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

enum UserRoleEnum: string
{
    case User = 'ROLE_USER';
    case Contributor = 'ROLE_CONTRIBUTOR';
    case Admin = 'ROLE_ADMIN';

    /** @return list<UserPermissionEnum> */
    public function permissions(): array
    {
        return match ($this) {
            self::User => [],
            self::Contributor => [
                UserPermissionEnum::SuggestTrack,
                UserPermissionEnum::AddPlaylistTrack,
                UserPermissionEnum::CreatePlaylist,
            ],
            self::Admin => [...self::Contributor->permissions(), UserPermissionEnum::AdministerPlaylist],
        };
    }
}
