<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Album;
use App\Services\Playlist\Domain\Artist;
use App\Services\Playlist\Domain\Playlist;
use App\Services\Playlist\Domain\PlaylistEntry;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Infrastructure\Interfaces\AlbumRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\ArtistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistEntryRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\PlaylistRepositoryInterface;
use App\Services\Playlist\Infrastructure\Interfaces\TrackRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

uses(KernelTestCase::class);

it('persists and reloads the catalogue and ordered playlist entries', function (): void {
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $connection = $manager->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $artists = $container->get(id: ArtistRepositoryInterface::class);
    $albums = $container->get(id: AlbumRepositoryInterface::class);
    $tracks = $container->get(id: TrackRepositoryInterface::class);
    $playlists = $container->get(id: PlaylistRepositoryInterface::class);
    $entries = $container->get(id: PlaylistEntryRepositoryInterface::class);

    $artist = new Artist(name: 'Joni Mitchell');
    $album = new Album(
        name: 'Blue',
        albumUri: 'spotify:album:0123456789ABCDEFGHIJKL',
        releaseDate: new DateTimeImmutable('1971-06-22'),
    );
    $river = new Track(name: 'River', artist: $artist, album: $album);
    $blue = new Track(name: 'Blue', artist: $artist, album: $album);
    $playlist = new Playlist(name: 'Black Christmas', year: 2026);

    expect($entries->findForPlaylist(playlist: $playlist))->toBe([]);

    $connection->beginTransaction();

    try {
        $artists->save(artist: $artist, flush: false);
        $albums->save(album: $album, flush: false);
        $tracks->save(track: $river, flush: false);
        $tracks->save(track: $blue, flush: false);

        $playlist->addTrack(track: $river);
        $playlist->addTrack(track: $blue);
        $playlist->addTrack(track: $river);
        $playlists->save(playlist: $playlist);

        $manager->clear();

        expect($artists->findById(id: $artist->getId())?->getName())->toBe('Joni Mitchell')
            ->and($albums->findById(id: $album->getId())?->getName())->toBe('Blue')
            ->and($tracks->findById(id: $river->getId())?->getAlbum()?->getId())->toBe($album->getId());

        $loaded = $playlists->findById(id: $playlist->getId());
        expect($loaded)->toBeInstanceOf(Playlist::class);

        $ordered = $entries->findForPlaylist(playlist: $loaded);
        expect(array_map(static fn (PlaylistEntry $entry): int => $entry->getPosition(), $ordered))
            ->toBe([1, 2, 3])
            ->and(array_map(static fn (PlaylistEntry $entry): string => $entry->getTrack()->getName(), $ordered))
            ->toBe(['River', 'Blue', 'River'])
            ->and($manager->getRepository(className: PlaylistEntry::class))->toBe($entries);
    } finally {
        $connection->rollBack();
    }
});
