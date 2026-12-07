<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service\Exceptions;

use RuntimeException;

abstract class ExportifyImportException extends RuntimeException
{
    private const string MESSAGE_PATTERN = '%s';

    public function __construct(string $reason)
    {
        parent::__construct(message: sprintf(self::MESSAGE_PATTERN, $reason));
    }
}
