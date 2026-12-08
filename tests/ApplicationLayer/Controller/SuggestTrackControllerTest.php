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
    $playlist = $container->get(id: PlaylistServiceInterface::class)
        ->createPlaylist(name: 'Suggestion playlist ' . $suffix, year: 2026);
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $suffix . '@example.com',
        password: bin2hex(random_bytes(24)),
        role: $role,
    );
    $view = '/playlists/' . $playlist->getSlug();
    $suggest = $view . '/suggest';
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

        $page = $browser->click($page->filter('#public-suggest-track')->link());
        self::assertResponseIsSuccessful();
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
            ->and($service->findPlaylistEntries(playlist: $playlist))->toBe([]);
        expect((int) $connection->fetchOne(
            query: 'SELECT submitted_by_id FROM track_suggestion WHERE id = ?',
            params: [$suggestions[0]->getId()],
        ))->toBe($user->getId());
    } finally {
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'site_user', criteria: ['id' => $user->getId()]);
    }
})->with(UserRoleEnum::cases());
