<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistEntryRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PlaylistEntry> */
final class PlaylistEntryRepository extends ServiceEntityRepository implements PlaylistEntryRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(registry: $registry, entityClass: PlaylistEntry::class);
    }

    public function findById(int $id): ?PlaylistEntry
    {
        return $this->find(id: $id);
    }

    /** @return list<PlaylistEntry> */
    public function findForPlaylist(Playlist $playlist): array
    {
        if ($playlist->getId() === null) {
            return [];
        }

        return $this->createQueryBuilder(alias: 'entry')
            ->addSelect('track', 'artist', 'album', 'source')
            ->innerJoin(join: 'entry.track', alias: 'track')
            ->innerJoin(join: 'track.artist', alias: 'artist')
            ->leftJoin(join: 'track.album', alias: 'album')
            ->leftJoin(join: 'track.sources', alias: 'source')
            ->where('entry.playlist = :playlist')
            ->setParameter(key: 'playlist', value: $playlist)
            ->orderBy(sort: 'entry.position', order: 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(PlaylistEntry $playlistEntry, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(object: $playlistEntry);

        if ($flush) {
            $entityManager->flush();
        }
    }

    public function delete(PlaylistEntry $playlistEntry): void
    {
        $playlistEntry->getPlaylist()->removeEntry(entry: $playlistEntry);

        $entityManager = $this->getEntityManager();
        $entityManager->remove(object: $playlistEntry);
        $entityManager->flush();
    }
}
