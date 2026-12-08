<?php

declare(strict_types=1);

use App\Services\Playlist\Domain\Dto\PlaylistDto;
use App\Services\Playlist\Service\Interfaces\PlaylistServiceInterface;
use App\Services\User\Domain\UserRoleEnum;
use App\Services\User\Service\Interfaces\UserServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('shows the title, optional plain-text blurb and ordered accordion to a signed-out listener', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $service = $container->get(id: PlaylistServiceInterface::class);
    $name = 'Public Playlist ' . $suffix;
    $blurb = "An annual playlist.\n\n<em>Literal markup</em>";
    $spotifyUrl = 'https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL?si=shared';
    $playlist = $service->createPlaylistFromDto(data: new PlaylistDto(
        name: $name,
        year: 2026,
        blurb: $blurb,
        spotifyPlaylistUrl: $spotifyUrl,
    ));
    $empty = $service->createPlaylist(name: 'Empty Playlist ' . $suffix, year: 2026);
    $artist = $service->createArtist(name: 'Artist ' . $suffix);
    $spotifyId = '0123456789ABCDEFGHIJKL';
    $zebra = $service->createTrack(
        name: 'Zebra ' . $suffix,
        artist: $artist,
        spotifyTrackUri: 'spotify:track:' . $spotifyId,
        explicit: true,
        addedAt: new DateTimeImmutable('2027-01-01T00:59:59+01:00'),
    );
    $alpine = $service->createTrack(name: 'Alpine ' . $suffix, artist: $artist);
    $first = $service->createPlaylistEntry(playlist: $playlist, track: $zebra);
    $second = $service->createPlaylistEntry(playlist: $playlist, track: $alpine);
    $third = $service->createPlaylistEntry(playlist: $playlist, track: $zebra);
    $historic = $service->createPlaylist(name: 'Historic playlist ' . $suffix, year: 2025);
    $historicEntry = $service->createPlaylistEntry(playlist: $historic, track: $zebra);

    try {
        $page = $browser->request('GET', sprintf('/playlists/%s', $playlist->getSlug()));
        self::assertResponseIsSuccessful();

        expect($page->filter('html')->attr('data-bs-theme'))->toBe('dark')
            ->and($page->filter('title')->text())->toBe($name)
            ->and($page->filter('#public-playlist-title.text-start')->text())->toBe($name)
            ->and($page->filter('#public-playlist-blurb')->text())->toContain('<em>Literal markup</em>')
            ->and($page->filter('#public-playlist-blurb em')->count())->toBe(0)
            ->and($page->filter('#public-playlist table')->count())->toBe(0)
            ->and($page->filter('#site-favicon')->attr('href'))->toBe('/images/favicon-32.png')
            ->and($page->filter('#public-playlist-actions #public-playlist-spotify')->attr('href'))->toBe($spotifyUrl)
            ->and($page->filter('#playlist-stylesheet')->attr('href'))->toBe('/build/playlist.css')
            ->and($page->filter('#public-playlist-tracks details')->extract(['id']))
                ->toBe([
                    'public-track-details-' . $first->getId(),
                    'public-track-details-' . $second->getId(),
                    'public-track-details-' . $third->getId(),
                ])
            ->and($page->filter(sprintf('#public-track-toggle-%d', $first->getId()))->text())->toContain('Zebra', 'Artist')
            ->and($page->filter(sprintf('#public-track-toggle-%d em', $first->getId()))->text())->toBe('Explicit')
            ->and($page->filter(sprintf('#public-track-toggle-%d em', $second->getId()))->count())->toBe(0)
            ->and($page->filter(sprintf('#public-track-content-%d', $first->getId()))->text())->not->toContain('Explicit')
            ->and($page->filter(sprintf('#public-track-spotify-%d', $first->getId()))->attr('href'))
                ->toBe('https://open.spotify.com/track/' . $spotifyId)
            ->and($page->filter(sprintf('#public-track-spotify-%d', $second->getId()))->count())->toBe(0)
            ->and($page->filter(sprintf('#public-track-player-%d', $first->getId()))->attr('src'))
                ->toBe('https://open.spotify.com/embed/track/' . $spotifyId)
            ->and($page->filter(sprintf('#public-track-player-%d', $first->getId()))->attr('loading'))->toBe('lazy')
            ->and($page->filter('#public-track-new-' . $first->getId())->text())->toBe('New in 2026')
            ->and($page->filter('#public-track-new-' . $second->getId())->count())->toBe(0)
            ->and($page->filter(sprintf('#public-track-player-%d', $second->getId()))->count())->toBe(0);

        expect($page->filter('#playlist-search-suggestions option')->extract(['value']))
            ->toBe(['Zebra ' . $suffix, 'Artist ' . $suffix, 'Alpine ' . $suffix]);

        $page = $browser->submit($page->filter('#playlist-search-submit')->form(['q' => 'EBR']));
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-track-' . $first->getId())->count())->toBe(1)
            ->and($page->filter('#public-track-' . $second->getId())->count())->toBe(0)
            ->and($page->filter('#public-track-' . $third->getId())->count())->toBe(1);
        $page = $browser->submit($page->filter('#playlist-search-submit')->form(['q' => 'rTis']));
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-playlist-tracks details')->extract(['id']))->toBe([
            'public-track-details-' . $first->getId(),
            'public-track-details-' . $second->getId(),
            'public-track-details-' . $third->getId(),
        ]);
        $page = $browser->submit($page->filter('#playlist-search-submit')->form(['q' => 'no match']));
        expect($page->filter('#playlist-search-empty')->count())->toBe(1);
        $page = $browser->click($page->filter('#playlist-search-clear')->link());
        expect($page->filter('#public-playlist-tracks details')->count())->toBe(3);

        $page = $browser->request('GET', '/playlists/' . $historic->getSlug());
        expect($page->filter('#public-track-new-' . $historicEntry->getId())->count())->toBe(0);

        $page = $browser->request('GET', sprintf('/playlists/%s', $empty->getSlug()));
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-playlist-blurb')->count())->toBe(0)
            ->and($page->filter('#public-playlist-spotify')->count())->toBe(0)
            ->and($page->filter('#public-playlist-empty')->count())->toBe(1);
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $empty->getId()]);
        $connection->delete(table: 'playlist', criteria: ['id' => $historic->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $zebra->getId()]);
        $connection->delete(table: 'track', criteria: ['id' => $alpine->getId()]);
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
    }
});

it('returns not found for an unknown public playlist slug', function (): void {
    $browser = self::createClient();
    $browser->request('GET', '/playlists/missing-' . bin2hex(random_bytes(8)));

    self::assertResponseStatusCodeSame(404);
});

it('shows the highest-year playlist on the front page and breaks ties by creation order', function (): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $suffix = bin2hex(random_bytes(8));
    $service = $container->get(id: PlaylistServiceInterface::class);
    $first = $service->createPlaylist(name: 'First edition ' . $suffix, year: 9999);
    $latest = $service->createPlaylistFromDto(data: new PlaylistDto(
        name: 'Latest edition ' . $suffix,
        year: 9999,
        blurb: 'The latest playlist blurb.',
        spotifyPlaylistUrl: 'https://open.spotify.com/playlist/0123456789ABCDEFGHIJKL',
    ));
    $older = $service->createPlaylist(name: 'A lower year ' . $suffix, year: 9998);
    $artist = $service->createArtist(name: 'Winter ' . $suffix);
    $track = $service->createTrack(
        name: 'A cold night ' . $suffix,
        artist: $artist,
        addedAt: new DateTimeImmutable('9999-12-01T00:00:00Z'),
    );
    $entry = $service->createPlaylistEntry(playlist: $latest, track: $track);

    try {
        $page = $browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-site-header #public-site-logo')->attr('src'))->toBe('/images/black-christmas-logo.png')
            ->and($page->filter('#public-site-title.text-center')->text())->toBe('The Black Christmas Playlist')
            ->and($page->filter('#public-playlist #public-site-logo')->count())->toBe(0)
            ->and($page->filter('#public-playlist-links.sticky-top #public-about')->attr('href'))->toBe('/about')
            ->and($page->filter('#public-footer-login')->attr('href'))->toBe('/login')
            ->and($page->filter('#public-footer-admin')->count())->toBe(0)
            ->and($page->filter('#public-footer-logout')->count())->toBe(0)
            ->and($page->filter('#public-playlist-title.text-start')->text())->toBe($latest->getName())
            ->and($page->filter('#public-playlist-blurb')->text())->toBe('The latest playlist blurb.')
            ->and($page->filter('#public-playlist-actions #public-playlist-spotify')->attr('href'))->toBe($latest->getSpotifyPlaylistUrl())
            ->and($page->filter('#public-playlist-actions #playlist-share')->attr('href'))->toEndWith('/playlists/' . $latest->getSlug())
            ->and($page->filter('#playlist-share-url')->attr('value'))->toBe($page->filter('#playlist-share')->attr('href'))
            ->and($page->filter('#playlist-download-csv')->attr('href'))->toBe('/playlists/' . $latest->getSlug() . '/download.csv');

        $homepageHeader = $page->filter('#public-playlist-header.text-start')->html();
        $page = $browser->request('GET', '/playlists/' . $latest->getSlug());
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-playlist-header.text-start')->html())->toBe($homepageHeader);
        $page = $browser->request('GET', '/');

        $page = $browser->submit($page->filter('#playlist-search-submit')->form(['q' => 'int']));
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-track-' . $entry->getId())->count())->toBe(1)
            ->and($page->filter('#public-track-new-' . $entry->getId())->text())->toBe('New in 9999');

        $page = $browser->click($page->filter('#public-previous-lists')->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#previous-playlist-' . $latest->getId())->count())->toBe(0)
            ->and($page->filter('#previous-playlist-' . $first->getId())->count())->toBe(1)
            ->and($page->filter('#previous-playlist-' . $older->getId())->count())->toBe(1);

        $page = $browser->click($page->filter('#previous-playlist-link-' . $first->getId())->link());
        self::assertResponseIsSuccessful();
        expect($page->filter('#public-playlist-title.text-start')->text())->toBe($first->getName())
            ->and($page->filter('#public-site-header #public-site-logo')->count())->toBe(1)
            ->and($page->filter('#public-playlist #public-site-logo')->count())->toBe(0);
    } finally {
        $connection = self::getContainer()->get(id: EntityManagerInterface::class)->getConnection();
        foreach ([$first, $latest, $older] as $playlist) {
            $connection->delete(table: 'playlist', criteria: ['id' => $playlist->getId()]);
        }
        $connection->delete(table: 'track', criteria: ['id' => $track->getId()]);
        $connection->delete(table: 'artist', criteria: ['id' => $artist->getId()]);
    }
});

it('lets any signed-in user log out and shows the admin link only to admins', function (UserRoleEnum $role, bool $showAdmin): void {
    $browser = self::createClient();
    $container = self::getContainer();
    $connection = $container->get(id: EntityManagerInterface::class)->getConnection();
    expect($connection->fetchOne(query: 'SELECT current_database()'))->toBe('black_christmas_test');

    $email = sprintf('public-footer-%s@example.com', bin2hex(random_bytes(8)));
    $user = $container->get(id: UserServiceInterface::class)->createUser(
        email: $email,
        password: bin2hex(random_bytes(24)),
        role: $role,
    );

    try {
        $browser->loginUser($user);
        $page = $browser->request('GET', '/');
        self::assertResponseIsSuccessful();

        expect($page->filter('#public-footer-login')->count())->toBe(0)
            ->and($page->filter('#public-footer-admin')->count())->toBe($showAdmin ? 1 : 0);

        if ($showAdmin) {
            expect($page->filter('#public-footer-admin')->attr('href'))->toBe('/manage/playlists');
        }

        $browser->submit($page->filter('#public-footer-logout')->form());
        self::assertResponseRedirects('/login');
        $page = $browser->request('GET', '/');
        expect($page->filter('#public-footer-login')->count())->toBe(1)
            ->and($page->filter('#public-footer-logout')->count())->toBe(0);
    } finally {
        self::getContainer()->get(id: EntityManagerInterface::class)->getConnection()
            ->delete(table: 'site_user', criteria: ['email' => $email]);
    }
})->with([
    'admin' => [UserRoleEnum::Admin, true],
    'contributor' => [UserRoleEnum::Contributor, false],
    'user' => [UserRoleEnum::User, false],
]);
