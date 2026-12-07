<?php

declare(strict_types=1);

use App\Security\RecaptchaVerifier;
use App\Security\RecaptchaVerifierInterface;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

uses(WebTestCase::class);

it('accepts a public suggestion only after reCAPTCHA verification', function (): void {
    $browser = self::createClient(server: ['REMOTE_ADDR' => sprintf('198.18.%d.%d', random_int(0, 255), random_int(1, 254))]);
    $browser->disableReboot();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $playlist = $container->get(id: PlaylistServiceInterface::class)
        ->createPlaylist(name: 'Suggestion playlist ' . $suffix, year: 2026);
    $view = '/playlists/' . $playlist->getSlug();
    $spotifyId = '0123456789ABCDEFGHIJKL';

    $response = new MockResponse('{"success":true}');
    $httpClient = new MockHttpClient(responseFactory: [$response, new MockResponse('{"success":false}')]);

    try {
        $container->set(id: RecaptchaVerifierInterface::class, service: new RecaptchaVerifier(
            httpClient: $httpClient,
            siteKey: 'test-site-key',
            secretKey: 'test-secret',
        ));
        $page = $browser->request('GET', $view);
        $page = $browser->click($page->filter('#public-suggest-track')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#suggestion-recaptcha')->attr('data-sitekey'))->toBe('test-site-key')
            ->and($browser->getResponse()->getContent())->not->toContain('test-secret')
            ->and($browser->getResponse()->headers->get('Content-Security-Policy'))->toContain('https://www.google.com/recaptcha/');

        $submission = $page->filter('#suggest-playlist-track-submit')->form([
            'track_suggestion[trackName]' => 'Suggested song',
            'track_suggestion[artistName]' => 'Artist',
            'track_suggestion[spotifyTrack]' => 'https://open.spotify.com/track/' . $spotifyId . '?si=example',
        ]);
        $page = $browser->submit($submission);
        self::assertResponseStatusCodeSame(422);
        expect($page->filter('#suggest-playlist-track-form')->text())->toContain('Complete reCAPTCHA')
            ->and($httpClient->getRequestsCount())->toBe(0);

        $submission = $page->filter('#suggest-playlist-track-submit')->form();
        $params = $submission->getPhpValues() + ['g-recaptcha-response' => 'test-token'];
        $browser->request('POST', $view . '/suggest', $params);
        self::assertResponseRedirects($view, 303);
        expect($response->getRequestUrl())->toBe('https://www.google.com/recaptcha/api/siteverify')
            ->and($response->getRequestMethod())->toBe('POST');
        $page = $browser->followRedirect();
        expect($page->filter('#public-track-suggested-1')->count())->toBe(1);

        $browser->request('POST', $view . '/suggest', $params);
        self::assertResponseStatusCodeSame(422);
        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $suggestions = $service->findTrackSuggestions(playlist: $playlist);
        expect($suggestions)->toHaveCount(1)
            ->and($suggestions[0]->getSpotifyTrackUri())->toBe('spotify:track:' . $spotifyId)
            ->and($service->findPlaylistEntries(playlist: $playlist))->toBe([]);
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        expect($connection->fetchOne(
            query: 'SELECT submitted_by_id FROM track_suggestion WHERE id = ?',
            params: [$suggestions[0]->getId()],
        ))->toBeNull();
    } finally {
        self::getContainer()->get(id: EntityManagerInterface::class)->getConnection()
            ->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
    }
});
