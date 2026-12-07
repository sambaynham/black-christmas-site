<?php

declare(strict_types=1);

namespace App\Security;

interface RecaptchaVerifierInterface
{
    public function siteKey(): ?string;

    public function verify(string $token): bool;
}
