<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure\Export;

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Domain\TrackSource;
use App\Services\Playlist\Domain\TrackSourceProviderEnum;
use App\Services\Playlist\Infrastructure\Export\Storage\PlaylistCsvJob;
use App\Services\Playlist\Infrastructure\Export\Storage\PlaylistCsvJobDto;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

#[AsDoctrineListener(event: Events::onFlush)]
final class QueuePlaylistCsvChanges
{
    public function onFlush(OnFlushEventArgs $event): void
    {
        $manager = $event->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();
        $inserted = $unitOfWork->getScheduledEntityInsertions();
        $updated = $unitOfWork->getScheduledEntityUpdates();
        $deleted = $unitOfWork->getScheduledEntityDeletions();
        $deletedPlaylists = [];
        $targets = [];

        foreach ($deleted as $entity) {
            if ($entity instanceof Playlist) {
                $deletedPlaylists[spl_object_id($entity)] = true;
            }
        }

        // Catalogue edits can affect multiple playlists. Resolve them in the worker after commit.
        foreach ($updated as $entity) {
            if ($entity instanceof Track || $entity instanceof Artist || $entity instanceof Album) {
                $targets[] = null;
                break;
            }
        }

        if ($targets === []) {
            foreach (array_merge($inserted, $updated, $deleted) as $entity) {
                if ($entity instanceof TrackSource && $entity->getTrack()->getId() !== null
                    && $entity->matches(provider: TrackSourceProviderEnum::Spotify, storefront: TrackSource::GLOBAL_STOREFRONT)) {
                    $targets[] = null;
                    break;
                }
            }
        }

        if ($targets === []) {
            foreach (array_merge($inserted, $updated, $deleted) as $entity) {
                $playlist = match (true) {
                    $entity instanceof Playlist => $entity,
                    $entity instanceof PlaylistEntry => $entity->getPlaylist(),
                    default => null,
                };

                if ($playlist !== null && !isset($deletedPlaylists[spl_object_id($playlist)])) {
                    $targets[spl_object_id($playlist)] = $playlist;
                }
            }
        }

        foreach ($targets as $playlist) {
            // Store the job in the same transaction as the original change.
            $job = PlaylistCsvJob::make(data: new PlaylistCsvJobDto(playlist: $playlist));
            $manager->persist(object: $job);
            $unitOfWork->computeChangeSet(class: $manager->getClassMetadata(className: PlaylistCsvJob::class), entity: $job);
        }
    }
}
