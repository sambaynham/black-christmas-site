<?php

declare(strict_types=1);

namespace App\Security;

use App\Services\User\Domain\User;
use App\Services\User\Domain\UserPermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, null> */
final class PlaylistPermissionVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject === null && in_array($attribute, [
            UserPermissionEnum::SuggestTrack->value,
            UserPermissionEnum::AddPlaylistTrack->value,
            UserPermissionEnum::CreatePlaylist->value,
            UserPermissionEnum::AdministerPlaylist->value,
        ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->hasPermission(permission: UserPermissionEnum::from($attribute));
    }
}
