<?php

declare(strict_types=1);

namespace App\Services\User\Domain;

enum ContributorInvitationRequestStatusEnum: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Denied = 'denied';
}
