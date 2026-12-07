<?php

declare(strict_types=1);

namespace App\Services\Playlist\Infrastructure;

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistTrackWriterInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PlaylistTrackWriter implements PlaylistTrackWriterInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function append(Playlist $playlist, Track $track): void
    {
        $this->entityManager->wrapInTransaction(func: static function (EntityManagerInterface $manager) use ($playlist, $track): void {
            $manager->refresh(object: $playlist, lockMode: LockMode::PESSIMISTIC_WRITE);

            $artist = $track->getArtist();
            $album = $track->getAlbum();

            if ($artist->getId() === null) {
                $manager->persist(object: $artist);
            }

            if ($album !== null && $album->getId() === null) {
                $manager->persist(object: $album);
            }

            $manager->persist(object: $track);
            $playlist->addTrack(track: $track);
        });
    }
}
