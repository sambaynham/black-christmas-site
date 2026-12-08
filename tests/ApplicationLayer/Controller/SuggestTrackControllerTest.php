<?php

declare(strict_types=1);

use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('only lets contributors and admins submit a track suggestion', function (UserRoleEnum $role): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $playlists = $container->get(id: PlaylistServiceInterface::class);
    $older = $playlists->createPlaylist(name: 'Older suggestion playlist ' . $suffix, year: 9998);
    $playlist = $playlists->createPlaylist(name: 'Latest suggestion playlist ' . $suffix, year: 9999);
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $suffix . '@example.com',
        password: bin2hex(random_bytes(24)),
        role: $role,
    );
    $view = '/playlists/' . $playlist->getSlug();
    $olderView = '/playlists/' . $older->getSlug();
    $suggest = '/suggest-a-track';
    $spotifyId = '0123456789ABCDEFGHIJKL';

    try {
        $page = $browser->request('GET', $view);
        expect($page->filter('#public-suggest-track')->count())->toBe(0);
        $browser->request('GET', $suggest);
        self::assertResponseRedirects('/login');
        $browser->request('POST', $suggest);
        self::assertResponseRedirects('/login');

        $browser->loginUser($user);
        $page = $browser->request('GET', $view);
        if ($role === UserRoleEnum::User) {
            expect($page->filter('#public-suggest-track')->count())->toBe(0);
            $browser->request('GET', $suggest);
            self::assertResponseStatusCodeSame(403);
            $browser->request('POST', $suggest);
            self::assertResponseStatusCodeSame(403);

            return;
        }

        foreach (['/', '/about', '/playlists', $olderView, $view] as $url) {
            $page = $browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            expect($page->filter('#public-playlist-links #public-suggest-track')->attr('href'))->toBe($suggest);
        }

        $page = $browser->request('GET', $olderView . '/suggest');
        self::assertResponseIsSuccessful();
        expect($page->filter('#suggest-playlist-track-form')->attr('action'))->toBe($suggest)
            ->and($page->filter('#suggest-playlist-track')->text())->toContain($playlist->getName());

        $page = $browser->request('GET', $olderView);
        $page = $browser->click($page->filter('#public-suggest-track')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#suggest-playlist-track-title.public-playlist-title.display-4')->text())
            ->toBe('Suggest a track for ' . $playlist->getName())
            ->and($browser->getResponse()->headers->get('Content-Security-Policy'))
            ->toContain("default-src 'none'", "font-src 'self'");
        $browser->submit($page->filter('#suggest-playlist-track-submit')->form([
            'track_suggestion[trackName]' => 'Suggested song',
            'track_suggestion[artistName]' => 'Artist',
            'track_suggestion[spotifyTrack]' => 'https://open.spotify.com/track/' . $spotifyId,
        ]));
        self::assertResponseRedirects($view, 303);
        $page = $browser->followRedirect();
        expect($page->filter('#public-track-suggested-1')->count())->toBe(1);

        $service = self::getContainer()->get(id: PlaylistServiceInterface::class);
        $suggestions = $service->findTrackSuggestions(playlist: $playlist);
        expect($suggestions)->toHaveCount(1)
            ->and($suggestions[0]->getSpotifyTrackUri())->toBe('spotify:track:' . $spotifyId)
            ->and($service->findTrackSuggestions(playlist: $older))->toBe([])
            ->and($service->findPlaylistEntries(playlist: $playlist))->toBe([]);
        expect((int) $connection->fetchOne(
            query: 'SELECT submitted_by_id FROM track_suggestion WHERE id = ?',
            params: [$suggestions[0]->getId()],
        ))->toBe($user->getId());
    } finally {
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $older->getId()]);
        $connection->delete(table: 'site_user', criteria: ['id' => $user->getId()]);
    }
})->with(UserRoleEnum::cases());
