<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\TrackSuggestion;
use App\Services\Playlist\Infrastructure\Interfaces\TrackSuggestionRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TrackSuggestion> */
final class TrackSuggestionRepository extends ServiceEntityRepository implements TrackSuggestionRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: TrackSuggestion::class);
    }

    public function save(TrackSuggestion $suggestion): void
    {
        $manager = $this->getEntityManager();
        $manager->persist(object: $suggestion);
        $manager->flush();
    }

    public function findForPlaylist(Playlist $playlist): array
    {
        return $this->findBy(criteria: ['playlist' => $playlist], orderBy: ['id' => 'DESC']);
    }
}
