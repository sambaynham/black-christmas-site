<?php

declare(strict_types=1);

namespace App\Services\User\Domain\Dto;

use DateTimeImmutable;

final readonly class ContributorInvitationDto
{
    public function __construct(public string $email, public string $codeHash, public DateTimeImmutable $expiresAt)
    {
    }
}
