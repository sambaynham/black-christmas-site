<?php

declare(strict_types=1);

namespace App\Services\User\Domain\Dto;

use SensitiveParameter;

final readonly class IssuedContributorInvitationDto
{
    public function __construct(public string $email, #[SensitiveParameter] public string $code)
    {
    }
}
