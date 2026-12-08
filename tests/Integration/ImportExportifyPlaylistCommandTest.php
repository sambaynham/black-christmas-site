<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\ReleaseDatePrecisionEnum;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

uses(KernelTestCase::class);

it('preflights headers, skips invalid records and merges the export without replacing catalogue values', function (): void {
    $application = new Application(kernel: self::bootKernel());
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $service = $container->get(id: PlaylistServiceInterface::class);
    $connection = $manager->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $path = tempnam(sys_get_temp_dir(), 'exportify-test-');
    $connection->beginTransaction();
    try {
        $artistUri = 'spotify:artist:' . str_repeat('A', 22);
        $guestUri = 'spotify:artist:' . str_repeat('B', 22);
        $existingAlbumUri = 'spotify:album:' . str_repeat('C', 22);
        $newAlbumUri = 'spotify:album:' . str_repeat('D', 22);
        $trackUri = 'spotify:track:' . str_repeat('E', 22);
        $newTrackUri = 'spotify:track:' . str_repeat('F', 22);
        $invalidTrackUri = 'spotify:track:' . str_repeat('G', 22);
        $invalidAlbumUri = 'spotify:album:' . str_repeat('H', 22);
        $artist = $service->createArtist(name: 'Catalogue artist');
        $album = $service->createAlbum(
            name: 'Catalogue album',
            albumUri: $existingAlbumUri,
            releaseDate: new DateTimeImmutable('1985-12-04'),
        );
        $original = $service->createTrack(name: 'Catalogue track', artist: $artist, album: $album, durationMs: 0);
        $unlisted = $service->createTrack(name: 'Keep this track', artist: $artist);
        $playlist = $service->createPlaylist(name: 'Import test', year: 2026);
        $service->createPlaylistEntry(playlist: $playlist, track: $unlisted);
        $service->createPlaylistEntry(playlist: $playlist, track: $original);
        $command = new CommandTester(command: $application->find(name: 'app:playlist:import'));
        $input = ['playlist' => $playlist->getSlug(), 'csv' => $path];

        file_put_contents($path, "Track Name\nIncomplete file\n");
        expect($command->execute(input: ['playlist' => (string) $playlist->getId(), 'csv' => $path]))->toBe(2)
            ->and($command->getDisplay())->toContain('Missing CSV headers')
            ->and($playlist->getTracks())->toBe([$unlisted, $original]);

        $numeric = $service->createPlaylist(name: 'Numeric Slug', year: 2026, slug: '900000000');
        expect($command->execute(input: ['playlist' => $numeric->getSlug(), 'csv' => $path, '--slug' => true]))->toBe(2)
            ->and($command->getDisplay())->toContain('Missing CSV headers');

        $csv = fopen($path, 'wb');
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, [
            'Track URI', 'Track Name', 'Artist URI(s)', 'Artist Name(s)', 'Album URI', 'Album Name',
            'Album Release Date', 'Album Image URL', 'Track Number', 'Track Duration (ms)', 'Explicit', 'Added At', 'ISRC',
        ], escape: '');
        fputcsv($csv, [
            $trackUri, 'Catalogue track', $artistUri, 'Catalogue artist', $existingAlbumUri, 'CSV album',
            '2001', 'https://example.com/cover.jpg', '4', '120000', 'true', '2026-12-07T15:00:00Z', 'gb-abc-26-12345',
        ], escape: '');
        fputcsv($csv, [
            $invalidTrackUri, 'Invalid track', '', 'Do not insert', $invalidAlbumUri, 'Incomplete album',
            '', '', '', '', '', '', '',
        ], escape: '');
        fputcsv($csv, [
            $newTrackUri, 'New track', $artistUri . ', ' . $guestUri, 'CSV artist, Guest\\, Jr.',
            $newAlbumUri, 'New album', '1996', '', '', '180000', 'false', '', 'USABC2601234',
        ], escape: '');
        fputcsv($csv, [
            $trackUri, 'CSV track', $artistUri, 'CSV artist', $existingAlbumUri, 'Different album',
            '1999', 'https://example.com/other.jpg', '9', '500', 'true', '2026-12-08T10:00:00Z', 'GBABC2699999',
        ], escape: '');
        fputcsv($csv, [
            'spotify:track:' . str_repeat('I', 22), 'Invalid ISRC track', '', 'Invalid ISRC artist', '', '',
            '', '', '', '', '', '', 'not-a-code',
        ], escape: '');
        fclose($csv);

        $exitCode = $command->execute(input: $input);
        expect($exitCode)->toBe(0, $command->getDisplay())
            ->and($command->getDisplay())->toContain('Record 3:', 'ISRC must be a valid 12-character recording code.', '2 added, 1 already present, 2 skipped');
        $exitCode = $command->execute(input: $input);
        expect($exitCode)->toBe(0, $command->getDisplay())
            ->and($command->getDisplay())->toContain('0 added, 3 already present, 2 skipped');

        $playlistId = $playlist->getId();
        $originalId = $original->getId();
        $manager->clear();
        $loaded = $service->findPlaylist(id: $playlistId)->getTracks();
        expect(array_map(static fn ($track): string => $track->getName(), $loaded))
            ->toBe(['Keep this track', 'Catalogue track', 'New track', 'Catalogue track'])
            ->and($loaded[1]->getId())->toBe($originalId)
            ->and($loaded[3])->toBe($loaded[1])
            ->and($loaded[0]->getIsrc())->toBeNull()
            ->and($loaded[1]->getIsrc())->toBe('GBABC2612345')
            ->and($loaded[2]->getIsrc())->toBe('USABC2601234')
            ->and($loaded[1]->getSpotifyTrackUri())->toBe($trackUri)
            ->and($connection->fetchOne(
                query: "SELECT uri FROM track_source WHERE track_id = ? AND provider = 'spotify'",
                params: [$originalId],
            ))->toBe($trackUri)
            ->and($loaded[1]->getArtist()->getName())->toBe('Catalogue artist')
            ->and($loaded[1]->getArtist()->getSpotifyArtistUri())->toBe($artistUri)
            ->and($loaded[1]->getAlbum()->getName())->toBe('Catalogue album')
            ->and($loaded[1]->getAlbum()->getReleaseDate()->format('Y-m-d'))->toBe('1985-12-04')
            ->and($loaded[1]->getAlbum()->getImageUrl())->toBe('https://example.com/cover.jpg')
            ->and($loaded[1]->getTrackNumber())->toBe(4)
            ->and($loaded[1]->getDurationMs())->toBe(0)
            ->and($loaded[1]->isExplicit())->toBeFalse()
            ->and($loaded[1]->getAddedAt()->getTimestamp())->toBe(strtotime('2026-12-07T15:00:00Z'))
            ->and($loaded[2]->getAlbum()->getReleaseDatePrecision())->toBe(ReleaseDatePrecisionEnum::Year)
            ->and($connection->fetchOne(query: 'SELECT name FROM artist WHERE spotify_artist_uri = ?', params: [$guestUri]))->toBe('Guest, Jr.')
            ->and($connection->fetchOne(query: 'SELECT COUNT(*) FROM artist WHERE name = ?', params: ['Do not insert']))->toBe(0);
    } finally {
        $connection->rollBack();
        unlink($path);
    }
});
