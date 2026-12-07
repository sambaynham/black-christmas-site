<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Validator\Constraints as Assert;

final class RemovalConfirmationInput
{
    #[Assert\IsTrue(message: 'Confirm that you want to proceed.')]
    public bool $confirm = false;

    public bool $purge = false;
}
