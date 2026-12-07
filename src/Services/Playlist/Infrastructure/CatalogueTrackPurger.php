<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class CatalogueTrackPurger
{
    /** @param list<Track> $tracks */
    public function scheduleRemoval(EntityManagerInterface $manager, array $tracks): void
    {
        $tracksById = [];
        foreach ($tracks as $track) {
            $id = $track->getId();

            if ($id !== null) {
                $tracksById[$id] = $track;
            }
        }

        if ($tracksById === []) {
            return;
        }

        // Use the same lock order when two purges include some of the same tracks.
        ksort($tracksById, SORT_NUMERIC);
        foreach ($tracksById as $track) {
            $manager->lock(entity: $track, lockMode: LockMode::PESSIMISTIC_WRITE);
        }

        $entries = $manager->createQuery(
            dql: 'SELECT entry FROM ' . PlaylistEntry::class . ' entry WHERE IDENTITY(entry.track) IN (:trackIds)',
        )->setParameter(key: 'trackIds', value: array_keys($tracksById))->getResult();

        foreach ($entries as $entry) {
            $entry->getPlaylist()->removeEntry(entry: $entry);
            $manager->remove(object: $entry);
        }

        foreach ($tracksById as $track) {
            $manager->remove(object: $track);
        }
    }
}
