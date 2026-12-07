<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

uses(KernelTestCase::class);

it('creates, saves, finds and deletes playlist data through the service interface', function (): void {
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $connection = $manager->getConnection();
    $service = $container->get(id: PlaylistServiceInterface::class);

    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $connection->beginTransaction();

    try {
        $artist = $service->createArtist(name: 'Joni Mitchell');
        $album = $service->createAlbum(
            name: 'Blue',
            albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
            releaseDate: new DateTimeImmutable('1971-06-22'),
        );
        $river = $service->createTrack(name: 'River', artist: $artist, album: $album);
        $blue = $service->createTrack(name: 'Blue', artist: $artist, album: $album);
        $olderPlaylist = $service->createPlaylist(name: 'Black Christmas', year: 2025);
        $playlist = $service->createPlaylist(name: 'Black Christmas', year: 2026);

        $first = $service->createPlaylistEntry(playlist: $playlist, track: $river);
        $middle = $service->createPlaylistEntry(playlist: $playlist, track: $blue);
        $third = $playlist->addTrack(track: $river);
        $service->savePlaylistEntry(playlistEntry: $third);

        $middleId = $middle->getId();
        $service->deletePlaylistEntry(playlistEntry: $middle);
        $fourth = $service->createPlaylistEntry(playlist: $playlist, track: $blue);

        expect($fourth->getPosition())->toBe(4)
            ->and($playlist->getTracks())->toBe([$river, $river, $blue]);

        $artist->rename(name: 'Joni Mitchell Updated');
        $service->saveArtist(artist: $artist);
        $album->rename(name: 'Blue Updated');
        $service->saveAlbum(album: $album);
        $river->rename(name: 'River Updated');
        $service->saveTrack(track: $river);
        $playlist->rename(name: 'Black Christmas Updated');
        $service->savePlaylist(playlist: $playlist);

        $manager->clear();

        $loadedArtist = $service->findArtist(id: $artist->getId());
        $loadedAlbum = $service->findAlbum(id: $album->getId());
        $loadedRiver = $service->findTrack(id: $river->getId());
        $loadedBlue = $service->findTrack(id: $blue->getId());
        $loadedOlderPlaylist = $service->findPlaylist(id: $olderPlaylist->getId());
        $loadedPlaylist = $service->findPlaylist(id: $playlist->getId());
        $loadedFirst = $service->findPlaylistEntry(id: $first->getId());
        $createdPlaylistIds = [$playlist->getId(), $olderPlaylist->getId()];
        $listIds = array_map(static fn (Playlist $item): ?int => $item->getId(), $service->findAllPlaylists());

        expect($loadedArtist?->getName())->toBe('Joni Mitchell Updated')
            ->and($loadedAlbum?->getName())->toBe('Blue Updated')
            ->and($loadedRiver?->getName())->toBe('River Updated')
            ->and($loadedPlaylist?->getName())->toBe('Black Christmas Updated')
            ->and($loadedPlaylist?->getTracks())->toBe([$loadedRiver, $loadedRiver, $loadedBlue])
            ->and($loadedFirst?->getTrack())->toBe($loadedRiver)
            ->and($service->findPlaylistEntry(id: $middleId))->toBeNull()
            ->and(array_values(array_intersect($listIds, $createdPlaylistIds)))->toBe($createdPlaylistIds);

        $service->deletePlaylist(playlist: $loadedPlaylist);
        $service->deletePlaylist(playlist: $loadedOlderPlaylist);
        $service->deleteTrack(track: $loadedRiver);
        $service->deleteTrack(track: $loadedBlue);
        $service->deleteAlbum(album: $loadedAlbum);
        $service->deleteArtist(artist: $loadedArtist);

        expect($service->findPlaylistEntry(id: $first->getId()))->toBeNull()
            ->and($service->findPlaylist(id: $playlist->getId()))->toBeNull()
            ->and($service->findTrack(id: $river->getId()))->toBeNull()
            ->and($service->findAlbum(id: $album->getId()))->toBeNull()
            ->and($service->findArtist(id: $artist->getId()))->toBeNull();
    } finally {
        $connection->rollBack();
    }
});

it('assigns distinct slugs to playlists with the same name and year', function (): void {
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $connection = $manager->getConnection();
    $service = $container->get(id: PlaylistServiceInterface::class);
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $connection->beginTransaction();

    try {
        $suffix = bin2hex(random_bytes(4));
        $name = 'Noël Playlist ' . $suffix;
        $first = $service->createPlaylist(name: $name, year: 2026);
        $second = $service->createPlaylist(name: $name, year: 2026);
        $originalSlug = $first->getSlug();

        $first->rename(name: 'A new display name');
        $service->savePlaylist(playlist: $first);
        $manager->clear();

        expect($originalSlug)->toBe('noel-playlist-' . $suffix)
            ->and($second->getSlug())->toBe($originalSlug . '-2')
            ->and($service->findPlaylistBySlug(slug: $originalSlug)?->getName())->toBe('A new display name')
            ->and($service->findPlaylistBySlug(slug: $second->getSlug())?->getId())->toBe($second->getId());
    } finally {
        $connection->rollBack();
    }
});
