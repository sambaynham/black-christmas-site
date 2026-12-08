<?php

declare(strict_types=1);

namespace App\Services\Playlist\Service\Interfaces;

interface AppleMusicSourceServiceInterface
{
    public function isConfigured(): bool;

    public function refreshBatch(): int;
}
