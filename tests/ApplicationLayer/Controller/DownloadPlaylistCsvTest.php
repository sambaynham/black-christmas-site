<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Service\Interfaces\PlaylistCsvExportServiceInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('downloads the generated CSV and regenerates affected playlists after catalogue and membership changes', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $playlists = $container->get(id: PlaylistServiceInterface::class);
    $playlist = $playlists->createPlaylist(name: 'CSV export ' . $suffix, year: 2026);
    $other = $playlists->createPlaylist(name: 'Shared CSV export ' . $suffix, year: 2025);
    $artist = $playlists->createArtist(name: 'Artist ' . $suffix);
    $spotifyUri = 'spotify:track:0123456789ABCDEFGHIJKL';
    $first = $playlists->createTrack(
        name: 'A track, with a comma',
        artist: $artist,
        spotifyTrackUri: $spotifyUri,
        durationMs: 91000,
    );
    $second = $playlists->createTrack(name: '=Text, not a formula', artist: $artist, explicit: true);
    $entry = $playlists->createPlaylistEntry(playlist: $playlist, track: $first);
    $playlists->createPlaylistEntry(playlist: $playlist, track: $second);
    $playlists->createPlaylistEntry(playlist: $other, track: $first);
    $path = '/playlists/' . $playlist->getSlug() . '/download.csv';

    try {
        $browser->request('GET', $path);
        self::assertResponseStatusCodeSame(503);

        $exports = self::getContainer()->get(id: PlaylistCsvExportServiceInterface::class);
        expect($exports->generatePending())->toBeGreaterThanOrEqual(2)
            ->and($exports->generatePending())->toBe(0);
        $browser->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=' . $playlist->getSlug() . '.csv');
        $csv = $browser->getResponse()->getContent();

        $lines = explode("\r\n", trim($csv));
        expect(str_getcsv($lines[0], escape: ''))->toBe([
            'Position', 'Track Name', 'Track URI', 'Artist Name', 'Artist URI',
            'Album Name', 'Album URI', 'Album Release Date', 'Album Image URL',
            'Track Number', 'Track Duration (ms)', 'Explicit', 'Added At',
        ])->and(str_getcsv($lines[1], escape: ''))->toBe([
            '1', 'A track, with a comma', $spotifyUri, $artist->getName(), '', '', '', '', '', '', '91000', 'false', '',
        ])->and(str_getcsv($lines[2], escape: ''))->toBe([
            '2', "'=Text, not a formula", '', $artist->getName(), '', '', '', '', '', '', '', 'true', '',
        ]);

        $container = self::getContainer();
        $playlists = $container->get(id: PlaylistServiceInterface::class);
        $exports = $container->get(id: PlaylistCsvExportServiceInterface::class);
        $managed = $playlists->findTrack(id: $first->getId());
        $managed->rename(name: 'Renamed track');
        $playlists->saveTrack(track: $managed);

        $otherSlug = $other->getSlug();
        expect($exports->findBySlug(slug: $otherSlug))->toContain('A track, with a comma');
        $exports->generatePending();
        expect($exports->findBySlug(slug: $otherSlug))->toContain('Renamed track')
            ->and($exports->findBySlug(slug: $playlist->getSlug()))->toContain('Renamed track');

        $replacement = 'spotify:track:ABCDEFGHIJKLMNOPQRSTUV';
        $playlists->updateTrack(track: $managed, data: new TrackDto(
            name: $managed->getName(),
            artist: $managed->getArtist(),
            spotifyTrackUri: $replacement,
            durationMs: $managed->getDurationMs(),
        ));
        $exports->generatePending();
        expect($exports->findBySlug(slug: $otherSlug))->toContain($replacement)
            ->and($exports->findBySlug(slug: $playlist->getSlug()))->toContain($replacement);

        $playlists->updateTrack(track: $managed, data: new TrackDto(
            name: $managed->getName(),
            artist: $managed->getArtist(),
            durationMs: $managed->getDurationMs(),
        ));
        $exports->generatePending();
        expect($exports->findBySlug(slug: $otherSlug))->not->toContain($replacement)
            ->and($connection->fetchOne(query: 'SELECT id FROM track_source WHERE track_id = ?', params: [$first->getId()]))
            ->toBeFalse();

        $playlists->deletePlaylistEntry(playlistEntry: $playlists->findPlaylistEntry(id: $entry->getId()));
        $exports->generatePending();
        expect($exports->findBySlug(slug: $playlist->getSlug()))->not->toContain('Renamed track')
            ->and($exports->findBySlug(slug: $otherSlug))->toContain('Renamed track');

        $otherId = $other->getId();
        $playlists->deletePlaylist(playlist: $playlists->findPlaylist(id: $otherId));
        $browser->request('GET', '/playlists/' . $otherSlug . '/download.csv');
        self::assertResponseStatusCodeSame(404);
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $other->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $first->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $second->getId()]);
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
    }
});
