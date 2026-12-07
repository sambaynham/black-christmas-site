<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Dto\PlaylistImportResultDto;
use App\Services\Playlist\Domain\Playlist;
use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PlaylistImportTransaction
{
    private const int ADVISORY_LOCK_ID = 1959487481;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @param Closure(): PlaylistImportResultDto $import */
    public function run(Playlist $playlist, Closure $import): PlaylistImportResultDto
    {
        return $this->entityManager->wrapInTransaction(func: static function (EntityManagerInterface $manager) use ($playlist, $import): PlaylistImportResultDto {
            // Imports share the catalogue even when they target different playlists.
            $manager->getConnection()->executeQuery(
                sql: 'SELECT pg_advisory_xact_lock(?)',
                params: [self::ADVISORY_LOCK_ID],
            );
            $manager->refresh(object: $playlist, lockMode: LockMode::PESSIMISTIC_WRITE);

            return $import();
        });
    }
}
