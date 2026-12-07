<?php

declare(strict_types=1);

namespace App\Services\Playlist\Domain;

enum ReleaseDatePrecisionEnum: string
{
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';
}
