<?php

declare(strict_types=1);

namespace App\Command;

use SensitiveParameter;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateUserInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 254)]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(min: 15, max: 1024)]
        #[SensitiveParameter]
        public string $password,
    ) {
    }
}
