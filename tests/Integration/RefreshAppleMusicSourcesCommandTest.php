<?php

declare(strict_types=1);

use App\Command\RefreshAppleMusicSourcesCommand;
use App\Services\Playlist\Domain\Dto\TrackDto;
use App\Services\Playlist\Domain\Track;
use App\Services\Playlist\Infrastructure\AppleMusic\AppleMusicCatalog;
use App\Services\Playlist\Infrastructure\TrackSourceRepository;
use App\Services\Playlist\Service\AppleMusicSourceService;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

uses(WebTestCase::class);

it('refreshes ISRC matches and shows an Apple Music link alongside the Spotify embed', function (): void {
    $browser = self::createClient();
    $browser->disableReboot();
    $container = self::getContainer();
    $manager = $container->get(id: EntityManagerInterface::class);
    $connection = $manager->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $connection->beginTransaction();

    try {
        $playlists = $container->get(id: PlaylistServiceInterface::class);
        $artist = $playlists->createArtist(name: 'Apple Music fixture artist');
        $track = Track::make(data: new TrackDto(
            name: 'Matched track',
            artist: $artist,
            spotifyTrackUri: 'spotify:track:0123456789ABCDEFGHIJKL',
            durationMs: 120000,
            isrc: 'GBABC2612345',
        ));
        $missing = Track::make(data: new TrackDto(name: 'Missing track', artist: $artist, isrc: 'USABC2600002'));
        $unknown = $playlists->createTrack(name: 'Track without ISRC', artist: $artist);
        $playlists->saveTrack(track: $track);
        $playlists->saveTrack(track: $missing);
        $playlist = $playlists->createPlaylist(name: 'Apple Music fixture playlist', year: 2026);
        $entry = $playlists->createPlaylistEntry(playlist: $playlist, track: $track);
        $missingEntry = $playlists->createPlaylistEntry(playlist: $playlist, track: $missing);
        $playlists->createPlaylistEntry(playlist: $playlist, track: $unknown);

        $matchedUrl = 'https://music.apple.com/gb/album/matched/19?i=20';
        $client = new MockHttpClient(responseFactory: [
            new MockResponse('{"errors":[]}', ['http_code' => 503]),
            new MockResponse(json_encode(['data' => [
                ['id' => '10', 'attributes' => [
                    'isrc' => $track->getIsrc(), 'durationInMillis' => 220000,
                    'url' => 'https://music.apple.com/gb/album/wrong-edition/10?i=10', 'playParams' => ['id' => '10'],
                ]],
                ['id' => '20', 'attributes' => [
                    'isrc' => $track->getIsrc(), 'durationInMillis' => 120000,
                    'url' => $matchedUrl, 'playParams' => ['id' => '20'],
                ]],
            ]], JSON_THROW_ON_ERROR)),
            new MockResponse('{"data":[]}'),
        ]);
        $sources = new AppleMusicSourceService(
            catalog: new AppleMusicCatalog(http: $client, developerToken: 'test-token'),
            sources: new TrackSourceRepository(manager: $manager),
        );
        $command = new CommandTester(command: new RefreshAppleMusicSourcesCommand(sources: $sources));

        expect($command->execute(input: []))->toBe(Command::FAILURE)
            ->and($command->getDisplay())->toContain('HTTP 503')
            ->and($connection->fetchOne(
                query: "SELECT id FROM track_source WHERE track_id = ? AND provider = 'apple_music'",
                params: [$track->getId()],
            ))->toBeFalse();

        expect($command->execute(input: []))->toBe(Command::SUCCESS)
            ->and($command->execute(input: []))->toBe(Command::SUCCESS)
            ->and($client->getRequestsCount())->toBe(2)
            ->and($connection->fetchAssociative(
                query: "SELECT storefront, external_id FROM track_source WHERE track_id = ? AND provider = 'apple_music'",
                params: [$track->getId()],
            ))->toBe(['storefront' => 'gb', 'external_id' => '20'])
            ->and($connection->fetchAssociative(
                query: "SELECT uri FROM track_source WHERE track_id = ? AND provider = 'apple_music'",
                params: [$missing->getId()],
            ))->toBe(['uri' => null])
            ->and($connection->fetchOne(
                query: "SELECT id FROM track_source WHERE track_id = ? AND provider = 'apple_music'",
                params: [$unknown->getId()],
            ))->toBeFalse();

        $page = $browser->request('GET', '/playlists/' . $playlist->getSlug());
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-track-player-' . $entry->getId())->attr('src'))
            ->toBe('https://open.spotify.com/embed/track/0123456789ABCDEFGHIJKL')
            ->and($page->filter('#public-track-apple-music-' . $entry->getId())->attr('href'))->toBe($matchedUrl)
            ->and($page->filter('#public-track-apple-music-' . $missingEntry->getId())->count())->toBe(0);

        $connection->executeStatement(
            sql: "UPDATE track_source SET checked_at = now() - INTERVAL '8 days' WHERE track_id = ? AND provider = 'apple_music'",
            params: [$track->getId()],
        );
        $result = $command->execute(input: []);
        expect($result)->toBe(Command::SUCCESS, $command->getDisplay())
            ->and($client->getRequestsCount())->toBe(3)
            ->and($connection->fetchAssociative(
                query: "SELECT uri FROM track_source WHERE track_id = ? AND provider = 'apple_music'",
                params: [$track->getId()],
            ))->toBe(['uri' => null]);
    } finally {
        $connection->rollBack();
    }
});
